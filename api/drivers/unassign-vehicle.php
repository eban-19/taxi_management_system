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

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $driverStmt = $db->prepare(
        'SELECT id, vehicle_id FROM drivers WHERE id = :id FOR UPDATE'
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

    if ($driver['vehicle_id'] === null) {
        $db->rollBack();

        ApiResponse::send([
            'success' => true,
            'message' => 'Driver already has no assigned vehicle.',
            'data' => [
                'driver_id' => $driverId,
                'vehicle_id' => null,
            ]
        ]);
    }

    $activeBookingStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM bookings
         WHERE driver_id = :driver_id
           AND vehicle_id = :vehicle_id
           AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
    );
    $activeBookingStmt->execute([
        'driver_id' => $driverId,
        'vehicle_id' => $driver['vehicle_id'],
    ]);

    if ((int) $activeBookingStmt->fetchColumn() > 0) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Cannot unassign vehicle while driver has an active booking with it.'
        ], 409);
    }

    $updateStmt = $db->prepare(
        'UPDATE drivers SET vehicle_id = NULL WHERE id = :id'
    );
    $updateStmt->execute(['id' => $driverId]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle unassigned from driver successfully.',
        'data' => [
            'driver_id' => $driverId,
            'vehicle_id' => null,
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to unassign vehicle from driver.'
    ], 500);
}
