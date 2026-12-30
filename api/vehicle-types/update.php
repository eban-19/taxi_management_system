<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT');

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

$typeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$typeId || $typeId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid vehicle type ID is required.'
    ], 400);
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
    $db->beginTransaction();

    $existingStmt = $db->prepare(
        'SELECT id, passenger_capacity FROM vehicle_types WHERE id = :id FOR UPDATE'
    );
    $existingStmt->execute(['id' => $typeId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Vehicle type not found.'
        ], 404);
    }

    // Prevent reducing capacity below any active booking's passenger_count on vehicles of this type.
    if ($capacity < (int) $existing['passenger_capacity']) {
        $conflictStmt = $db->prepare(
            "SELECT MAX(b.passenger_count)
             FROM bookings b
             INNER JOIN vehicles v ON b.vehicle_id = v.id
             WHERE v.vehicle_type_id = :type_id
               AND b.booking_status IN ('PENDING', 'CONFIRMED', 'IN_PROGRESS')"
        );
        $conflictStmt->execute(['type_id' => $typeId]);
        $maxActivePassengers = (int) $conflictStmt->fetchColumn();

        if ($maxActivePassengers > $capacity) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => "Cannot reduce passenger capacity to $capacity because an active booking on a vehicle of this type requires $maxActivePassengers passengers."
            ], 409);
        }
    }

    $updateStmt = $db->prepare(
        'UPDATE vehicle_types
         SET type_name = :type_name,
             passenger_capacity = :passenger_capacity,
             description = :description
         WHERE id = :id'
    );
    $updateStmt->execute([
        'type_name' => $typeName,
        'passenger_capacity' => $capacity,
        'description' => $description !== '' ? $description : null,
        'id' => $typeId,
    ]);

    $db->commit();

    $fetchStmt = $db->prepare(
        'SELECT id, type_name, passenger_capacity, description, created_at
         FROM vehicle_types
         WHERE id = :id
         LIMIT 1'
    );
    $fetchStmt->execute(['id' => $typeId]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle type updated successfully.',
        'data' => [
            'vehicle_type' => $fetchStmt->fetch()
        ]
    ]);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'A vehicle type with this name already exists.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update vehicle type.'
    ], 500);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update vehicle type.'
    ], 500);
}
