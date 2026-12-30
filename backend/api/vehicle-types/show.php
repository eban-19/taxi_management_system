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

Auth::requireRole(['ADMIN', 'MANAGER', 'CUSTOMER']);

$typeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$typeId || $typeId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid vehicle type ID is required.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT
            vt.id,
            vt.type_name,
            vt.passenger_capacity,
            vt.description,
            vt.created_at,
            COUNT(v.id) AS vehicle_count
         FROM vehicle_types vt
         LEFT JOIN vehicles v ON v.vehicle_type_id = vt.id
         WHERE vt.id = :id
         GROUP BY vt.id
         LIMIT 1'
    );
    $stmt->execute(['id' => $typeId]);
    $vehicleType = $stmt->fetch();

    if (!$vehicleType) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Vehicle type not found.'
        ], 404);
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle type retrieved successfully.',
        'data' => [
            'vehicle_type' => $vehicleType
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve vehicle type.'
    ], 500);
}
