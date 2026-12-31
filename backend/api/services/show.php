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

$user = Auth::requireRole(['ADMIN', 'MANAGER', 'CUSTOMER']);

$serviceId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$serviceId || $serviceId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid taxi service ID is required.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT
            ts.id,
            ts.provider_id,
            u.full_name AS provider_name,
            ts.service_name,
            ts.description,
            ts.base_fare,
            ts.price_per_km,
            ts.status,
            ts.created_at,
            ts.updated_at
         FROM taxi_services ts
         INNER JOIN users u ON ts.provider_id = u.id
         WHERE ts.id = :id
         LIMIT 1'
    );

    $stmt->execute(['id' => $serviceId]);
    $service = $stmt->fetch();

    if (!$service) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Taxi service not found.'
        ], 404);
    }

    if ($user['role'] === 'CUSTOMER' && $service['status'] !== 'ACTIVE') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Taxi service not found.'
        ], 404);
    }

    if (
        $user['role'] === 'MANAGER' &&
        $service['status'] !== 'ACTIVE' &&
        (int) $service['provider_id'] !== (int) $user['id']
    ) {
        ApiResponse::send([
            'success' => false,
            'message' => 'You do not have permission to view this inactive taxi service.'
        ], 403);
    }

    $vtStmt = $db->prepare(
        'SELECT vt.id, vt.type_name, vt.passenger_capacity
         FROM service_vehicle_types svt
         INNER JOIN vehicle_types vt ON svt.vehicle_type_id = vt.id
         WHERE svt.service_id = :service_id
         ORDER BY vt.passenger_capacity ASC, vt.id ASC'
    );
    $vtStmt->execute(['service_id' => $serviceId]);
    $service['eligible_vehicle_types'] = $vtStmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Taxi service retrieved successfully.',
        'data' => [
            'service' => $service
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve taxi service.'
    ], 500);
}
