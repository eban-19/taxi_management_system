<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';

Auth::requireRole(['ADMIN']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId || $userId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid user ID is required.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT id, full_name, email, phone, role, status, created_at, updated_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );

    $stmt->execute(['id' => $userId]);

    $user = $stmt->fetch();

    if (!$user) {
        ApiResponse::send([
            'success' => false,
            'message' => 'User not found.'
        ], 404);
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'User retrieved successfully.',
        'data' => ['user' => $user]
    ]);

} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve user.'
    ], 500);
}
