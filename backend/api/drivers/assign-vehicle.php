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

$vehicleId = filter_var($input['vehicle_id'] ?? null, FILTER_VALIDATE_INT);

if (!$vehicleId || $vehicleId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid vehicle_id is required.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $driverStmt = $db->prepare(
        'SELECT id, vehicle_id, availability_status, verification_status FROM drivers WHERE id = :id FOR UPDATE'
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

    if ($driver['verification_status'] !== 'APPROVED') {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Cannot assign a vehicle to a PENDING or REJECTED driver.'
        ], 409);
    }

    if ($driver['availability_status'] === 'INACTIVE') {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Cannot assign a vehicle to an INACTIVE driver.'
        ], 409);
    }

    $vehicleStmt = $db->prepare(
        'SELECT id, plate_number, availability_status FROM vehicles WHERE id = :id FOR UPDATE'
    );
    $vehicleStmt->execute(['id' => $vehicleId]);
    $vehicle = $vehicleStmt->fetch();

    if (!$vehicle) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Vehicle not found.'
        ], 404);
    }

    if (in_array($vehicle['availability_status'], ['MAINTENANCE', 'INACTIVE'], true)) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Cannot assign a vehicle that is in MAINTENANCE or INACTIVE status.'
        ], 409);
    }

    // Ensure the vehicle is not assigned to a different driver.
    $otherDriverStmt = $db->prepare(
        'SELECT id FROM drivers WHERE vehicle_id = :vehicle_id AND id != :driver_id LIMIT 1'
    );
    $otherDriverStmt->execute([
        'vehicle_id' => $vehicleId,
        'driver_id' => $driverId,
    ]);

    if ($otherDriverStmt->fetch()) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'This vehicle is already assigned to another driver.'
        ], 409);
    }

    $updateStmt = $db->prepare(
        'UPDATE drivers SET vehicle_id = :vehicle_id WHERE id = :id'
    );
    $updateStmt->execute([
        'vehicle_id' => $vehicleId,
        'id' => $driverId,
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle assigned to driver successfully.',
        'data' => [
            'driver_id' => $driverId,
            'vehicle_id' => $vehicleId,
            'plate_number' => $vehicle['plate_number'],
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to assign vehicle to driver.'
    ], 500);
}
