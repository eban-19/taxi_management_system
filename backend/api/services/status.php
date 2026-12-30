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

$status = strtoupper(trim((string) ($input['status'] ?? '')));

if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Status must be ACTIVE or INACTIVE.'
    ], 422);
}

try {
    $db = Database::getConnection();

    $existingStmt = $db->prepare(
        'SELECT id, provider_id, status FROM taxi_services WHERE id = :id LIMIT 1'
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
            'message' => 'You can only change the status of your own taxi services.'
        ], 403);
    }

    $updateStmt = $db->prepare(
        'UPDATE taxi_services SET status = :status WHERE id = :id'
    );
    $updateStmt->execute([
        'status' => $status,
        'id' => $serviceId,
    ]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Taxi service status updated successfully.',
        'data' => [
            'service_id' => $serviceId,
            'status' => $status,
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update taxi service status.'
    ], 500);
}
