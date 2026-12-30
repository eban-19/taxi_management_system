<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Database.php';
require_once __DIR__ . '/../../classes/ApiResponse.php';
require_once __DIR__ . '/../../classes/Session.php';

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

$email = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !is_string($password) ||
    $password === ''
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Email and password are required.'
    ], 422);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT id, full_name, email, password_hash, role, status
         FROM users
         WHERE email = :email
         LIMIT 1'
    );

    $stmt->execute(['email' => $email]);

    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid email or password.'
        ], 401);
    }

    if ($user['role'] === 'DRIVER') {
        $driverStmt = $db->prepare(
            'SELECT id, verification_status
             FROM drivers
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $driverStmt->execute(['user_id' => (int) $user['id']]);
        $driver = $driverStmt->fetch();

        if (!$driver || $driver['verification_status'] === 'PENDING') {
            ApiResponse::send([
                'success' => false,
                'message' => 'Your driver application is pending Admin approval.',
                'data' => [
                    'verification_status' => 'PENDING'
                ]
            ], 403);
        }

        if ($driver['verification_status'] === 'REJECTED') {
            ApiResponse::send([
                'success' => false,
                'message' => 'Your driver application has been rejected.',
                'data' => [
                    'verification_status' => 'REJECTED'
                ]
            ], 403);
        }

        if ($user['status'] !== 'ACTIVE') {
            ApiResponse::send([
                'success' => false,
                'message' => 'Your driver account is inactive.'
            ], 403);
        }
    } elseif ($user['status'] !== 'ACTIVE') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid email or password.'
        ], 401);
    }

    Session::start();
    Session::regenerate();

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'];

    ApiResponse::send([
        'success' => true,
        'message' => 'Login successful.',
        'data' => [
            'id' => (int) $user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ]
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Login service temporarily unavailable.'
    ], 500);
}
