<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireAuth();

ApiResponse::send([
    'success' => true,
    'message' => 'CSRF token generated.',
    'data' => [
        'csrf_token' => Csrf::token()
    ]
]);
