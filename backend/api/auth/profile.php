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

$user = Auth::requireAuth();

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

$fullName = $input['full_name'] ?? '';
$phone = $input['phone'] ?? '';

if (!is_string($fullName) || !is_string($phone)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Full name and phone must be strings.'
    ], 400);
}

$fullName = trim($fullName);
$phone = trim($phone);

if ($fullName === '' || strlen($fullName) > 150) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Full name is required and must not exceed 150 characters.'
    ], 422);
}

if (strlen($phone) > 30) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Phone number must not exceed 30 characters.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $stmt = $db->prepare(
        'UPDATE users SET full_name = :full_name, phone = :phone WHERE id = :id'
    );
    $stmt->execute([
        'full_name' => $fullName,
        'phone' => $phone !== '' ? $phone : null,
        'id' => (int) $user['id'],
    ]);

    if ($user['role'] === 'DRIVER' && $phone !== '') {
        $db->prepare('UPDATE drivers SET full_name = :full_name, phone = :phone WHERE user_id = :user_id')
           ->execute([
               'full_name' => $fullName,
               'phone' => $phone,
               'user_id' => (int) $user['id'],
           ]);
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Profile settings updated successfully.',
        'data' => [
            'id' => (int) $user['id'],
            'full_name' => $fullName,
            'email' => $user['email'],
            'phone' => $phone !== '' ? $phone : null,
            'role' => $user['role'],
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update profile settings.'
    ], 500);
}
