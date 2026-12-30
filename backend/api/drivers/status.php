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

$driverId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$driverId || $driverId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid driver ID is required.'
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

if (!in_array($availabilityStatus, ['AVAILABLE', 'BUSY', 'INACTIVE'], true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'availability_status must be AVAILABLE, BUSY, or INACTIVE.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $driverStmt = $db->prepare(
        'SELECT id, availability_status FROM drivers WHERE id = :id FOR UPDATE'
    );
    $driverStmt->execute(['id' => $driverId]);
    $driver = $driverStmt->fetch();

    if (!$driver) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Driver not found.'
        ], 404);
    }

    if ($availabilityStatus === 'INACTIVE') {
        $activeBookingStmt = $db->prepare(
            "SELECT COUNT(*)
             FROM bookings
             WHERE driver_id = :driver_id
               AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $activeBookingStmt->execute(['driver_id' => $driverId]);

        if ((int) $activeBookingStmt->fetchColumn() > 0) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Cannot set driver to INACTIVE while assigned to an active booking.'
            ], 409);
        }
    }

    $updateStmt = $db->prepare(
        'UPDATE drivers SET availability_status = :availability_status WHERE id = :id'
    );
    $updateStmt->execute([
        'availability_status' => $availabilityStatus,
        'id' => $driverId,
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Driver availability status updated successfully.',
        'data' => [
            'driver_id' => $driverId,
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
        'message' => 'Unable to update driver availability status.'
    ], 500);
}
