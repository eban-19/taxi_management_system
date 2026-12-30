<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';

Auth::requireRole(['ADMIN']);

$db = Database::getConnection();

// Pagination
$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = (int) ($_GET['limit'] ?? 10);
$limit = max(1, min($limit, 100));

$offset = ($page - 1) * $limit;

// Search and filters
$search = trim($_GET['search'] ?? '');
$role = strtoupper(trim($_GET['role'] ?? ''));
$status = strtoupper(trim($_GET['status'] ?? ''));

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = '(
        full_name LIKE :search_name
        OR email LIKE :search_email
        OR phone LIKE :search_phone
    )';

    $searchValue = '%' . $search . '%';

    $params['search_name'] = $searchValue;
    $params['search_email'] = $searchValue;
    $params['search_phone'] = $searchValue;
}

if ($role !== '') {
    $allowedRoles = ['ADMIN', 'MANAGER', 'CUSTOMER', 'DRIVER'];

    if (!in_array($role, $allowedRoles, true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid role filter.'
        ], 400);
    }

    $conditions[] = 'role = :role';
    $params['role'] = $role;
}

if ($status !== '') {
    $allowedStatuses = ['ACTIVE', 'INACTIVE'];

    if (!in_array($status, $allowedStatuses, true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid status filter.'
        ], 400);
    }

    $conditions[] = 'status = :status';
    $params['status'] = $status;
}

$where = $conditions
    ? 'WHERE ' . implode(' AND ', $conditions)
    : '';

try {
    // Total matching users
    $countStmt = $db->prepare(
        "SELECT COUNT(*) FROM users $where"
    );

    $countStmt->execute($params);

    $totalUsers = (int) $countStmt->fetchColumn();

    // Fetch users
    $sql = "
        SELECT
            id,
            full_name,
            email,
            phone,
            role,
            status,
            created_at,
            updated_at
        FROM users
        $where
        ORDER BY created_at DESC, id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    $users = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Users retrieved successfully.',
        'data' => [
            'users' => $users,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_users' => $totalUsers,
                'total_pages' => (int) ceil($totalUsers / $limit)
            ]
        ]
    ]);

} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve users.'
    ], 500);
}
