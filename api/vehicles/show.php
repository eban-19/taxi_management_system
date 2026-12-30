<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN', 'MANAGER']);

$vehicleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$vehicleId || $vehicleId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid vehicle ID is required.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT
            v.id,
            v.vehicle_type_id,
            vt.type_name,
            vt.passenger_capacity,
            v.plate_number,
            v.brand,
            v.model,
            v.manufacture_year,
            v.availability_status,
            d.id AS driver_id,
            d.full_name AS driver_name,
            d.phone AS driver_phone,
            v.created_at,
            v.updated_at
         FROM vehicles v
         INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
         LEFT JOIN drivers d ON d.vehicle_id = v.id
         WHERE v.id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $vehicleId]);
    $vehicle = $stmt->fetch();

    if (!$vehicle) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Vehicle not found.'
        ], 404);
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle retrieved successfully.',
        'data' => [
            'vehicle' => $vehicle
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve vehicle.'
    ], 500);
}
