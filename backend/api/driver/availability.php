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

$auth = Auth::requireDriver();
$driver = $auth['driver'];

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$availabilityStatus = strtoupper(trim((string) ($input['availability_status'] ?? '')));

if (!in_array($availabilityStatus, ['AVAILABLE', 'BUSY'], true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Drivers can set availability_status to AVAILABLE or BUSY.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    if ($availabilityStatus === 'AVAILABLE') {
        $activeTripStmt = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE driver_id = :driver_id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $activeTripStmt->execute(['driver_id' => (int) $driver['id']]);

        if ((int) $activeTripStmt->fetchColumn() > 0) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Cannot set availability to AVAILABLE while you have an active (CONFIRMED or IN_PROGRESS) ride.'
            ], 409);
        }
    }

    $updateStmt = $db->prepare(
        'UPDATE drivers SET availability_status = :status WHERE id = :id'
    );
    $updateStmt->execute([
        'status' => $availabilityStatus,
        'id' => (int) $driver['id'],
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Availability updated successfully.',
        'data' => [
            'driver_id' => (int) $driver['id'],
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
        'message' => 'Unable to update availability.'
    ], 500);
}
