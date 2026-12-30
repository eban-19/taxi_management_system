<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    header('Allow: PATCH');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN', 'MANAGER']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$vehicleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$vehicleId || $vehicleId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid vehicle ID is required.'
    ], 400);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$availabilityStatus = strtoupper(trim((string) ($input['availability_status'] ?? '')));
$allowedStatuses = ['AVAILABLE', 'ASSIGNED', 'MAINTENANCE', 'INACTIVE'];

if (!in_array($availabilityStatus, $allowedStatuses, true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'availability_status must be AVAILABLE, ASSIGNED, MAINTENANCE, or INACTIVE.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $existingStmt = $db->prepare(
        'SELECT id, availability_status FROM vehicles WHERE id = :id FOR UPDATE'
    );
    $existingStmt->execute(['id' => $vehicleId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Vehicle not found.'
        ], 404);
    }

    // Prevent taking a vehicle offline while it is assigned to an active booking.
    if (in_array($availabilityStatus, ['MAINTENANCE', 'INACTIVE'], true)) {
        $activeBookingStmt = $db->prepare(
            "SELECT COUNT(*)
             FROM bookings
             WHERE vehicle_id = :vehicle_id
               AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $activeBookingStmt->execute(['vehicle_id' => $vehicleId]);

        if ((int) $activeBookingStmt->fetchColumn() > 0) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Cannot set vehicle to MAINTENANCE or INACTIVE while it is assigned to an active booking.'
            ], 409);
        }
    }

    $updateStmt = $db->prepare(
        'UPDATE vehicles SET availability_status = :availability_status WHERE id = :id'
    );
    $updateStmt->execute([
        'availability_status' => $availabilityStatus,
        'id' => $vehicleId,
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle availability status updated successfully.',
        'data' => [
            'vehicle_id' => $vehicleId,
            'availability_status' => $availabilityStatus,
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update vehicle availability status.'
    ], 500);
}
