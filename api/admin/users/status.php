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

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$status = strtoupper(trim($input['status'] ?? ''));

if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Status must be ACTIVE or INACTIVE.'
    ], 400);
}

if (
    (int) $admin['id'] === $userId &&
    $status === 'INACTIVE'
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'You cannot deactivate your own account.'
    ], 403);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    // Lock active Admin rows to protect the last active Admin.
    $adminLock = $db->query(
        "SELECT id
         FROM users
         WHERE role = 'ADMIN' AND status = 'ACTIVE'
         FOR UPDATE"
    );

    $activeAdminIds = $adminLock->fetchAll(PDO::FETCH_COLUMN);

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
        $status === 'INACTIVE' &&
        count($activeAdminIds) <= 1
    ) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'The last active Admin cannot be deactivated.'
        ], 409);
    }

    $update = $db->prepare(
        'UPDATE users SET status = :status WHERE id = :id'
    );

    $update->execute([
        'status' => $status,
        'id' => $userId
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'User account status updated successfully.',
        'data' => [
            'user_id' => $userId,
            'status' => $status
        ]
    ]);

} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update user account status.'
    ], 500);
}
