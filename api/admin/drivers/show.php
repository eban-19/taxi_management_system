<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN']);

$driverId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$driverId || $driverId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid driver ID is required.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT
            d.id,
            d.user_id,
            d.full_name,
            u.email,
            d.phone,
            d.license_number,
            d.availability_status,
            d.verification_status,
            u.role AS user_role,
            u.status AS account_status,
            d.vehicle_id,
            v.plate_number,
            vt.type_name AS vehicle_type,
            d.created_at,
            d.updated_at
         FROM drivers d
         LEFT JOIN users u ON d.user_id = u.id
         LEFT JOIN vehicles v ON d.vehicle_id = v.id
         LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
         WHERE d.id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $driverId]);
    $driver = $stmt->fetch();

    if (!$driver) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Driver application not found.'
        ], 404);
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'Driver application retrieved successfully.',
        'data' => [
            'driver' => $driver
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve driver application.'
    ], 500);
}
