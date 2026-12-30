<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    header('Allow: DELETE');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN']);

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

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $existingStmt = $db->prepare(
        'SELECT id FROM vehicle_types WHERE id = :id FOR UPDATE'
    );
    $existingStmt->execute(['id' => $typeId]);

    if (!$existingStmt->fetch()) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Vehicle type not found.'
        ], 404);
    }

    $depStmt = $db->prepare(
        'SELECT COUNT(*) FROM vehicles WHERE vehicle_type_id = :id'
    );
    $depStmt->execute(['id' => $typeId]);

    if ((int) $depStmt->fetchColumn() > 0) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Cannot delete vehicle type because vehicles depend on it.'
        ], 409);
    }

    $deleteStmt = $db->prepare('DELETE FROM vehicle_types WHERE id = :id');
    $deleteStmt->execute(['id' => $typeId]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle type deleted successfully.'
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to delete vehicle type.'
    ], 500);
}
