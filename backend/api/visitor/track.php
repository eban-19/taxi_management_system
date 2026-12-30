<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/VisitorTracker.php';
require_once __DIR__ . '/../../classes/ApiResponse.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
$pagePath = is_array($input) && is_string($input['page_path'] ?? null)
    ? trim($input['page_path'])
    : '';

if ($pagePath === '' || !str_starts_with($pagePath, '/')) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid page_path is required.'
    ], 400);
}

VisitorTracker::logPageView($pagePath);

ApiResponse::send([
    'success' => true,
    'message' => 'Page view logged.'
]);
