<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';
require_once __DIR__ . '/../../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

// Only Admins may create Manager accounts.
Auth::requireRole(['ADMIN']);

// Validate CSRF token.
if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

// Read JSON request body.
$input = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

// Read and validate fields.
$fullName = trim($input['full_name'] ?? '');
$email = strtolower(trim($input['email'] ?? ''));
$phone = trim($input['phone'] ?? '');
$password = $input['password'] ?? '';

if (
    $fullName === '' ||
    strlen($fullName) > 150 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 150 ||
    strlen($phone) > 30 ||
    !is_string($password) ||
    strlen($password) < 8 ||
    strlen($password) > 72
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid input. Check the name, email, phone, and password.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        "INSERT INTO users
        (full_name, email, phone, password_hash, role, status)
        VALUES
        (:name, :email, :phone, :password, 'MANAGER', 'ACTIVE')"
    );

    $stmt->execute([
        'name' => $fullName,
        'email' => $email,
        'phone' => $phone !== '' ? $phone : null,
        'password' => password_hash($password, PASSWORD_DEFAULT)
    ]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Manager account created successfully.',
        'data' => [
            'user_id' => (int) $db->lastInsertId(),
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone !== '' ? $phone : null,
            'role' => 'MANAGER',
            'status' => 'ACTIVE'
        ]
    ], 201);

} catch (PDOException $e) {
    error_log($e->getMessage());

    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'A user with this email already exists.'
        ], 409);
    }

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to create Manager account.'
    ], 500);
}
