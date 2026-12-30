<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';
require_once __DIR__ . '/../../../classes/Csrf.php';

Auth::requireRole(['ADMIN']);

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId || $userId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid user ID is required.'
    ], 400);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$fullName = $input['full_name'] ?? null;
$email = $input['email'] ?? null;
$phone = $input['phone'] ?? null;

if (
    !is_string($fullName) ||
    !is_string($email) ||
    !is_string($phone)
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Name, email, and phone must be strings.'
    ], 400);
}

$fullName = trim($fullName);
$email = strtolower(trim($email));
$phone = trim($phone);

if (
    $fullName === '' ||
    strlen($fullName) > 150 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 150 ||
    strlen($phone) > 30
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid name, email, or phone number.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'UPDATE users
         SET full_name = :name,
             email = :email,
             phone = :phone
         WHERE id = :id'
    );

    $stmt->execute([
        'name' => $fullName,
        'email' => $email,
        'phone' => $phone !== '' ? $phone : null,
        'id' => $userId
    ]);

    if ($stmt->rowCount() === 0) {
        $check = $db->prepare('SELECT id FROM users WHERE id = :id');
        $check->execute(['id' => $userId]);

        if (!$check->fetch()) {
            ApiResponse::send([
                'success' => false,
                'message' => 'User not found.'
            ], 404);
        }
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'User information updated successfully.'
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());

    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'This email address is already in use.'
        ], 409);
    }

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update user information.'
    ], 500);
}
