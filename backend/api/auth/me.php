<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Database.php';
require_once __DIR__ . '/../../classes/ApiResponse.php';
require_once __DIR__ . '/../../classes/Session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Session::start();

if (!isset($_SESSION['user_id'])) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Authentication required.'
    ], 401);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT id, full_name, email, phone, role, status, created_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );

    $stmt->execute([
        'id' => $_SESSION['user_id']
    ]);

    $user = $stmt->fetch();

    if (!$user || $user['status'] !== 'ACTIVE') {
        Session::destroy();

        ApiResponse::send([
            'success' => false,
            'message' => 'Account is unavailable.'
        ], 401);
    }

    ApiResponse::send([
        'success' => true,
        'data' => $user
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve user information.'
    ], 500);
}
