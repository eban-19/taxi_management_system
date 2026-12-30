<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/ApiResponse.php';
require_once __DIR__ . '/../../classes/Session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Session::start();

if (!isset($_SESSION['user_id'])) {
    ApiResponse::send([
        'success' => false,
        'message' => 'No active session.'
    ], 401);
}

Session::destroy();

ApiResponse::send([
    'success' => true,
    'message' => 'Logout successful.'
]);
