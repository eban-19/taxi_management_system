<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$user = Auth::requireRole(['ADMIN', 'MANAGER', 'CUSTOMER']);
$db = Database::getConnection();

// Pagination
$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = (int) ($_GET['limit'] ?? 10);
$limit = max(1, min($limit, 100));
$offset = ($page - 1) * $limit;

// Search and filters
$search = trim($_GET['search'] ?? '');
$status = strtoupper(trim($_GET['status'] ?? ''));
$providerIdParam = $_GET['provider_id'] ?? null;

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = '(
        ts.service_name LIKE :search_name
        OR ts.description LIKE :search_desc
        OR u.full_name LIKE :search_provider
    )';

    $searchValue = '%' . $search . '%';
    $params['search_name'] = $searchValue;
    $params['search_desc'] = $searchValue;
    $params['search_provider'] = $searchValue;
}

if ($status !== '') {
    if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid status filter. Allowed values: ACTIVE, INACTIVE.'
        ], 400);
    }

    if ($user['role'] === 'CUSTOMER' && $status !== 'ACTIVE') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Customers can only browse active taxi services.'
        ], 403);
    }

    $conditions[] = 'ts.status = :status';
    $params['status'] = $status;
}

// Role-based visibility rules
if ($user['role'] === 'CUSTOMER') {
    if ($status === '') {
        $conditions[] = "ts.status = 'ACTIVE'";
    }
} elseif ($user['role'] === 'MANAGER') {
    // Managers see their own services (any status) and other providers' active services.
    $conditions[] = "(ts.status = 'ACTIVE' OR ts.provider_id = :current_manager_id)";
    $params['current_manager_id'] = (int) $user['id'];
}

if ($providerIdParam !== null && $providerIdParam !== '') {
    $providerId = filter_var($providerIdParam, FILTER_VALIDATE_INT);
    if (!$providerId || $providerId < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid provider_id filter.'
        ], 400);
    }

    $conditions[] = 'ts.provider_id = :provider_id';
    $params['provider_id'] = $providerId;
}

$where = $conditions
    ? 'WHERE ' . implode(' AND ', $conditions)
    : '';

try {
    $countStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM taxi_services ts
         INNER JOIN users u ON ts.provider_id = u.id
         $where"
    );
    $countStmt->execute($params);
    $totalServices = (int) $countStmt->fetchColumn();

    $sql = "
        SELECT
            ts.id,
            ts.provider_id,
            u.full_name AS provider_name,
            ts.service_name,
            ts.description,
            ts.base_fare,
            ts.price_per_km,
            ts.status,
            ts.created_at,
            ts.updated_at
        FROM taxi_services ts
        INNER JOIN users u ON ts.provider_id = u.id
        $where
        ORDER BY ts.created_at DESC, ts.id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $services = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Taxi services retrieved successfully.',
        'data' => [
            'services' => $services,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_services' => $totalServices,
                'total_pages' => (int) ceil($totalServices / $limit)
            ]
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve taxi services.'
    ], 500);
}
