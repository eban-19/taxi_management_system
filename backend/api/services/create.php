<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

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
$status = strtoupper(trim((string) ($input['status'] ?? 'ACTIVE')));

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

if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Status must be ACTIVE or INACTIVE.'
    ], 422);
}

$providerId = (int) $user['id'];

if (array_key_exists('provider_id', $input) && $input['provider_id'] !== null && $input['provider_id'] !== '') {
    $requestedProviderId = filter_var($input['provider_id'], FILTER_VALIDATE_INT);

    if (!$requestedProviderId || $requestedProviderId < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid provider_id.'
        ], 422);
    }

    if ($user['role'] === 'MANAGER' && $requestedProviderId !== (int) $user['id']) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Managers can only create taxi services for their own account.'
        ], 403);
    }

    $providerId = $requestedProviderId;
}

try {
    $db = Database::getConnection();

    // Verify provider exists, is active, and is an Admin or Manager.
    if ($providerId !== (int) $user['id']) {
        $providerStmt = $db->prepare(
            "SELECT id, role, status
             FROM users
             WHERE id = :id
             LIMIT 1"
        );
        $providerStmt->execute(['id' => $providerId]);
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
    }

    $stmt = $db->prepare(
        'INSERT INTO taxi_services
            (provider_id, service_name, description, base_fare, price_per_km, status)
         VALUES
            (:provider_id, :service_name, :description, :base_fare, :price_per_km, :status)'
    );

    $stmt->execute([
        'provider_id' => $providerId,
        'service_name' => $serviceName,
        'description' => $description !== '' ? $description : null,
        'base_fare' => number_format((float) $baseFare, 2, '.', ''),
        'price_per_km' => number_format((float) $pricePerKm, 2, '.', ''),
        'status' => $status,
    ]);

    $serviceId = (int) $db->lastInsertId();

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
        'message' => 'Taxi service created successfully.',
        'data' => [
            'service' => $service
        ]
    ], 201);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to create taxi service.'
    ], 500);
}
