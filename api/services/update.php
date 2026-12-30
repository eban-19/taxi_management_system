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

try {
    $db = Database::getConnection();

    $existingStmt = $db->prepare(
        'SELECT id, provider_id FROM taxi_services WHERE id = :id LIMIT 1'
    );
    $existingStmt->execute(['id' => $serviceId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Taxi service not found.'
        ], 404);
    }

    if ($user['role'] === 'MANAGER' && (int) $existing['provider_id'] !== (int) $user['id']) {
        ApiResponse::send([
            'success' => false,
            'message' => 'You can only update your own taxi services.'
        ], 403);
    }

    $providerId = (int) $existing['provider_id'];

    // Admins may optionally reassign provider_id.
    if ($user['role'] === 'ADMIN' && array_key_exists('provider_id', $input) && $input['provider_id'] !== null && $input['provider_id'] !== '') {
        $requestedProviderId = filter_var($input['provider_id'], FILTER_VALIDATE_INT);

        if (!$requestedProviderId || $requestedProviderId < 1) {
            ApiResponse::send([
                'success' => false,
                'message' => 'Invalid provider_id.'
            ], 422);
        }

        $providerStmt = $db->prepare(
            "SELECT id, role, status FROM users WHERE id = :id LIMIT 1"
        );
        $providerStmt->execute(['id' => $requestedProviderId]);
        $provider = $providerStmt->fetch();

        if (
            !$provider ||
            $provider['status'] !== 'ACTIVE' ||
            !in_array($provider['role'], ['ADMIN', 'MANAGER'], true)
        ) {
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
             price_per_km = :price_per_km
         WHERE id = :id'
    );

    $updateStmt->execute([
        'provider_id' => $providerId,
        'service_name' => $serviceName,
        'description' => $description !== '' ? $description : null,
        'base_fare' => number_format((float) $baseFare, 2, '.', ''),
        'price_per_km' => number_format((float) $pricePerKm, 2, '.', ''),
        'id' => $serviceId,
    ]);

    $fetchStmt = $db->prepare(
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
    $fetchStmt->execute(['id' => $serviceId]);
    $service = $fetchStmt->fetch();

    ApiResponse::send([
        'success' => true,
        'message' => 'Taxi service updated successfully.',
        'data' => [
            'service' => $service
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update taxi service.'
    ], 500);
}
