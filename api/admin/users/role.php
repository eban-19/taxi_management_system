<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';
require_once __DIR__ . '/../../../classes/Csrf.php';

$admin = Auth::requireRole(['ADMIN']);

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    header('Allow: PATCH');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId || $userId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid user ID is required.'
    ], 400);
}

if ((int) $admin['id'] === $userId) {
    ApiResponse::send([
        'success' => false,
        'message' => 'You cannot change your own role.'
    ], 403);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input) || !isset($input['role']) || !is_string($input['role'])) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid role is required.'
    ], 400);
}

$newRole = strtoupper(trim($input['role']));

$allowedRoles = ['ADMIN', 'MANAGER', 'CUSTOMER'];

if (!in_array($newRole, $allowedRoles, true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid role. Allowed roles: ADMIN, MANAGER, CUSTOMER.'
    ], 400);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    // Lock active Admin accounts before changing roles.
    $adminLock = $db->query(
        "SELECT id
         FROM users
         WHERE role = 'ADMIN' AND status = 'ACTIVE'
         FOR UPDATE"
    );

    $activeAdminIds = $adminLock->fetchAll(PDO::FETCH_COLUMN);

    // Lock the target user.
    $stmt = $db->prepare(
        'SELECT id, role, status
         FROM users
         WHERE id = :id
         FOR UPDATE'
    );

    $stmt->execute(['id' => $userId]);
    $target = $stmt->fetch();

    if (!$target) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'User not found.'
        ], 404);
    }

    if (
        $target['role'] === 'ADMIN' &&
        $target['status'] === 'ACTIVE' &&
        $newRole !== 'ADMIN' &&
        count($activeAdminIds) <= 1
    ) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'The last active Admin cannot be demoted.'
        ], 409);
    }

    $update = $db->prepare(
        'UPDATE users SET role = :role WHERE id = :id'
    );

    $update->execute([
        'role' => $newRole,
        'id' => $userId
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'User role updated successfully.',
        'data' => [
            'user_id' => $userId,
            'previous_role' => $target['role'],
            'new_role' => $newRole
        ]
    ]);

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update user role.'
    ], 500);
}
