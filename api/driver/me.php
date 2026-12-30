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

$auth = Auth::requireDriver();
$user = $auth['user'];
$driver = $auth['driver'];

try {
    $db = Database::getConnection();

    $vehicle = null;
    if ($driver['vehicle_id'] !== null) {
        $vehStmt = $db->prepare(
            'SELECT
                v.id,
                v.plate_number,
                v.brand,
                v.model,
                v.manufacture_year,
                v.availability_status,
                vt.type_name,
                vt.passenger_capacity
             FROM vehicles v
             INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
             WHERE v.id = :id
             LIMIT 1'
        );
        $vehStmt->execute(['id' => (int) $driver['vehicle_id']]);
        $vehicle = $vehStmt->fetch() ?: null;
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'Driver profile retrieved successfully.',
        'data' => [
            'profile' => [
                'driver_id' => (int) $driver['id'],
                'user_id' => (int) $user['id'],
                'full_name' => $driver['full_name'],
                'email' => $user['email'],
                'phone' => $driver['phone'],
                'license_number' => $driver['license_number'],
                'availability_status' => $driver['availability_status'],
                'verification_status' => $driver['verification_status'],
                'account_status' => $user['status'],
                'created_at' => $driver['created_at'],
            ],
            'vehicle' => $vehicle,
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve driver profile.'
    ], 500);
}
