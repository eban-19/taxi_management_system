<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Database.php';
require_once __DIR__ . '/../../classes/ApiResponse.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request.'
    ], 400);
}

$fullName = trim($input['full_name'] ?? '');
$email = strtolower(trim($input['email'] ?? ''));
$phone = trim($input['phone'] ?? '');
$password = $input['password'] ?? '';
$confirmation = $input['password_confirmation'] ?? '';

if (
    $fullName === '' ||
    strlen($fullName) > 150 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 150 ||
    strlen($phone) > 30 ||
    !is_string($password) ||
    !is_string($confirmation) ||
    strlen($password) < 8 ||
    strlen($password) > 72 ||
    $password !== $confirmation
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Please provide valid registration details. Password must be at least 8 characters and no more than 72 bytes.'
    ], 422);
}

try {
    $db = Database::getConnection();

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $db->prepare(
        'INSERT INTO users (full_name, email, phone, password_hash, role)
         VALUES (:full_name, :email, :phone, :password_hash, :role)'
    );

    $stmt->execute([
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone !== '' ? $phone : null,
        'password_hash' => $passwordHash,
        'role' => 'CUSTOMER',
    ]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Customer account created successfully.',
        'data' => [
            'user_id' => (int) $db->lastInsertId(),
            'full_name' => $fullName,
            'email' => $email,
            'role' => 'CUSTOMER',
        ]
    ], 201);

} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'An account with this email already exists.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Registration failed.'
    ], 500);
}
