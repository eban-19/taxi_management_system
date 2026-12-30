<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN', 'MANAGER']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$typeName = $input['type_name'] ?? '';
$passengerCapacity = $input['passenger_capacity'] ?? null;
$description = $input['description'] ?? '';

if (!is_string($typeName) || (!is_string($description) && $description !== null)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Type name and description must be strings.'
    ], 400);
}

$typeName = trim($typeName);
$description = $description === null ? '' : trim($description);
$capacity = filter_var($passengerCapacity, FILTER_VALIDATE_INT);

if ($typeName === '' || strlen($typeName) > 100) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Type name is required and must not exceed 100 characters.'
    ], 422);
}

if (!$capacity || $capacity < 1 || $capacity > 100) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Passenger capacity must be an integer between 1 and 100.'
    ], 422);
}

if (strlen($description) > 1000) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Description must not exceed 1000 characters.'
    ], 422);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'INSERT INTO vehicle_types (type_name, passenger_capacity, description)
         VALUES (:type_name, :passenger_capacity, :description)'
    );
    $stmt->execute([
        'type_name' => $typeName,
        'passenger_capacity' => $capacity,
        'description' => $description !== '' ? $description : null,
    ]);

    $id = (int) $db->lastInsertId();

    $fetchStmt = $db->prepare(
        'SELECT id, type_name, passenger_capacity, description, created_at
         FROM vehicle_types
         WHERE id = :id
         LIMIT 1'
    );
    $fetchStmt->execute(['id' => $id]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle type created successfully.',
        'data' => [
            'vehicle_type' => $fetchStmt->fetch()
        ]
    ], 201);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'A vehicle type with this name already exists.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to create vehicle type.'
    ], 500);
}
