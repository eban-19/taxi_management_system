<?php

declare(strict_types=1);

ini_set('display_errors', '0');

/**
 * Public front controller for the Taxi Management System REST API.
 * Dispatches /api/... requests to backend/api/... while keeping classes/, config/,
 * and database/ outside the web-accessible directory.
 */

$route = '';

if (isset($_GET['route']) && is_string($_GET['route'])) {
    $route = $_GET['route'];
    unset($_GET['route']);
} else {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (preg_match('#/(?:backend/public/)?(api/.*)$#', $uriPath, $matches)) {
        $route = $matches[1];
    }
}

$route = ltrim($route, '/');

// Strip optional leading "api/" prefix if present.
if (str_starts_with($route, 'api/')) {
    $route = substr($route, 4);
} elseif ($route === 'api' || $route === '') {
    $route = 'health.php';
}

// Prevent directory traversal and allow only valid .php API endpoint paths.
$route = str_replace('\\', '/', $route);
if (str_contains($route, '..') || !preg_match('#^[a-zA-Z0-9/_-]+\.php$#', $route)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'API endpoint not found.'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$apiRoot = realpath(__DIR__ . '/../api');
$targetFile = $apiRoot ? realpath($apiRoot . '/' . $route) : false;

if (!$apiRoot || !$targetFile || !str_starts_with($targetFile, $apiRoot) || !is_file($targetFile)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'API endpoint not found.'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

require $targetFile;
