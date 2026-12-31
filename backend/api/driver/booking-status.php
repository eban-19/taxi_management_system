<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    header('Allow: PATCH');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireDriver();

// Direct status manipulation without OTP verification is disabled.
ApiResponse::send([
    'success' => false,
    'message' => 'Direct trip status updates are disabled. Please use the pickup and destination OTP verification endpoints.'
], 403);
