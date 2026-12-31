<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$user = Auth::requireRole(['ADMIN', 'MANAGER']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$serviceId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$serviceId || $serviceId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid taxi service ID is required.'
    ], 400);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$serviceName = $input['service_name'] ?? '';
$description = $input['description'] ?? '';
$baseFare = $input['base_fare'] ?? null;
$pricePerKm = $input['price_per_km'] ?? null;
$status = array_key_exists('status', $input) ? strtoupper(trim((string) $input['status'])) : null;
$vehicleTypeIdsRaw = $input['vehicle_type_ids'] ?? null;

if (!is_string($serviceName) || (!is_string($description) && $description !== null)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Service name and description must be strings.'
    ], 400);
}

$serviceName = trim($serviceName);
$description = $description === null ? '' : trim($description);

if ($serviceName === '' || strlen($serviceName) > 150) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Service name is required and must not exceed 150 characters.'
    ], 422);
}

if (strlen($description) > 2000) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Description must not exceed 2000 characters.'
    ], 422);
}

if (
    !is_numeric($baseFare) ||
    !is_numeric($pricePerKm) ||
    (float) $baseFare < 0 ||
    (float) $pricePerKm < 0 ||
    (float) $baseFare > 99999999.99 ||
    (float) $pricePerKm > 99999999.99
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Base fare and price per km must be valid non-negative numbers.'
    ], 422);
}

if ($status !== null && !in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Status must be ACTIVE or INACTIVE.'
    ], 422);
}

if (!is_array($vehicleTypeIdsRaw) || count($vehicleTypeIdsRaw) === 0) {
    ApiResponse::send([
        'success' => false,
        'message' => 'At least one eligible vehicle_type_id must be selected.'
    ], 422);
}

$vehicleTypeIds = [];
foreach ($vehicleTypeIdsRaw as $rawId) {
    $vtId = filter_var($rawId, FILTER_VALIDATE_INT);
    if (!$vtId || $vtId < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'All vehicle_type_ids must be valid positive integers.'
        ], 422);
    }
    if (in_array($vtId, $vehicleTypeIds, true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Duplicate vehicle_type_ids are not allowed.'
        ], 422);
    }
    $vehicleTypeIds[] = $vtId;
}

try {
    $db = Database::getConnection();

    $placeholders = implode(',', array_fill(0, count($vehicleTypeIds), '?'));
    $vtCheck = $db->prepare("SELECT id FROM vehicle_types WHERE id IN ($placeholders)");
    $vtCheck->execute($vehicleTypeIds);
    $foundIds = array_map('intval', $vtCheck->fetchAll(PDO::FETCH_COLUMN));

    if (count($foundIds) !== count($vehicleTypeIds)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'One or more selected vehicle types do not exist.'
        ], 422);
    }

    $db->beginTransaction();

    $existingStmt = $db->prepare(
        'SELECT id, provider_id, status FROM taxi_services WHERE id = :id FOR UPDATE'
    );
    $existingStmt->execute(['id' => $serviceId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Taxi service not found.'
        ], 404);
    }

    if ($user['role'] === 'MANAGER' && (int) $existing['provider_id'] !== (int) $user['id']) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'You can only update your own taxi services.'
        ], 403);
    }

    $providerId = (int) $existing['provider_id'];
    $finalStatus = $status ?? $existing['status'];

    if ($user['role'] === 'ADMIN' && array_key_exists('provider_id', $input) && $input['provider_id'] !== null && $input['provider_id'] !== '') {
        $requestedProviderId = filter_var($input['provider_id'], FILTER_VALIDATE_INT);

        if (!$requestedProviderId || $requestedProviderId < 1) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Invalid provider_id.'
            ], 422);
        }

        $providerStmt = $db->prepare(
            'SELECT id, role, status FROM users WHERE id = :id LIMIT 1'
        );
        $providerStmt->execute(['id' => $requestedProviderId]);
        $provider = $providerStmt->fetch();

        if (
            !$provider ||
            $provider['status'] !== 'ACTIVE' ||
            !in_array($provider['role'], ['ADMIN', 'MANAGER'], true)
        ) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Selected provider must be an active Admin or Manager account.'
            ], 422);
        }

        $providerId = $requestedProviderId;
    }

    $updateStmt = $db->prepare(
        'UPDATE taxi_services
         SET provider_id = :provider_id,
             service_name = :service_name,
             description = :description,
             base_fare = :base_fare,
             price_per_km = :price_per_km,
             status = :status
         WHERE id = :id'
    );

    $updateStmt->execute([
        'provider_id' => $providerId,
        'service_name' => $serviceName,
        'description' => $description !== '' ? $description : null,
        'base_fare' => number_format((float) $baseFare, 2, '.', ''),
        'price_per_km' => number_format((float) $pricePerKm, 2, '.', ''),
        'status' => $finalStatus,
        'id' => $serviceId,
    ]);

    // Replace eligible vehicle types transactionally
    $db->prepare('DELETE FROM service_vehicle_types WHERE service_id = :service_id')
       ->execute(['service_id' => $serviceId]);

    $svtStmt = $db->prepare(
        'INSERT INTO service_vehicle_types (service_id, vehicle_type_id)
         VALUES (:service_id, :vehicle_type_id)'
    );
    foreach ($vehicleTypeIds as $vtId) {
        $svtStmt->execute([
            'service_id' => $serviceId,
            'vehicle_type_id' => $vtId,
        ]);
    }

    $db->commit();

    $fetchStmt = $db->prepare(
        'SELECT
            ts.id, ts.provider_id, u.full_name AS provider_name,
            ts.service_name, ts.description, ts.base_fare, ts.price_per_km,
            ts.status, ts.created_at, ts.updated_at
         FROM taxi_services ts
         INNER JOIN users u ON ts.provider_id = u.id
         WHERE ts.id = :id
         LIMIT 1'
    );
    $fetchStmt->execute(['id' => $serviceId]);
    $service = $fetchStmt->fetch();

    $vtFetch = $db->prepare(
        'SELECT vt.id, vt.type_name, vt.passenger_capacity
         FROM service_vehicle_types svt
         INNER JOIN vehicle_types vt ON svt.vehicle_type_id = vt.id
         WHERE svt.service_id = :service_id
         ORDER BY vt.passenger_capacity ASC'
    );
    $vtFetch->execute(['service_id' => $serviceId]);
    $service['eligible_vehicle_types'] = $vtFetch->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Taxi service updated successfully.',
        'data' => [
            'service' => $service
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update taxi service.'
    ], 500);
}
