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

    $locStmt = $db->prepare(
        'SELECT latitude, longitude, accuracy, is_sharing, updated_at
         FROM driver_locations
         WHERE driver_id = :driver_id
         LIMIT 1'
    );
    $locStmt->execute(['driver_id' => (int) $driver['id']]);
    $location = $locStmt->fetch() ?: null;

    $activeStmt = $db->prepare(
        "SELECT COUNT(*) FROM bookings
         WHERE driver_id = :driver_id
           AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
    );
    $activeStmt->execute(['driver_id' => (int) $driver['id']]);
    $hasActiveBooking = (int) $activeStmt->fetchColumn() > 0;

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
                'is_online' => (bool) $driver['is_online'],
                'last_online_at' => $driver['last_online_at'],
                'has_active_booking' => $hasActiveBooking,
                'account_status' => $user['status'],
                'created_at' => $driver['created_at'],
            ],
            'vehicle' => $vehicle,
            'location' => $location ? [
                'latitude' => (float) $location['latitude'],
                'longitude' => (float) $location['longitude'],
                'accuracy' => $location['accuracy'] !== null ? (float) $location['accuracy'] : null,
                'is_sharing' => (bool) $location['is_sharing'],
                'updated_at' => $location['updated_at'],
            ] : null,
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve driver profile.'
    ], 500);
}
