<?php

declare(strict_types=1);

require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/ApiResponse.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

try {
    $db = Database::getConnection();

    $db->query('SELECT 1');

    ApiResponse::send([
        'success' => true,
        'message' => 'Taxi Management API is running.',
        'data' => [
            'service' => 'Taxi Management System',
            'database' => 'connected',
            'timestamp' => date('c')
        ]
    ]);

} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Service temporarily unavailable.',
        'data' => [
            'database' => 'disconnected'
        ]
    ], 503);
}
