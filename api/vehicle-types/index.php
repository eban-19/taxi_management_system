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

Auth::requireRole(['ADMIN', 'MANAGER', 'CUSTOMER']);
$db = Database::getConnection();

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = (int) ($_GET['limit'] ?? 20);
$limit = max(1, min($limit, 100));
$offset = ($page - 1) * $limit;

$search = trim($_GET['search'] ?? '');
$minCapacityParam = $_GET['min_capacity'] ?? null;

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = '(vt.type_name LIKE :search_name OR vt.description LIKE :search_desc)';
    $searchValue = '%' . $search . '%';
    $params['search_name'] = $searchValue;
    $params['search_desc'] = $searchValue;
}

if ($minCapacityParam !== null && $minCapacityParam !== '') {
    $minCapacity = filter_var($minCapacityParam, FILTER_VALIDATE_INT);
    if (!$minCapacity || $minCapacity < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid min_capacity filter.'
        ], 400);
    }

    $conditions[] = 'vt.passenger_capacity >= :min_capacity';
    $params['min_capacity'] = $minCapacity;
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

try {
    $countStmt = $db->prepare("SELECT COUNT(*) FROM vehicle_types vt $where");
    $countStmt->execute($params);
    $totalTypes = (int) $countStmt->fetchColumn();

    $sql = "
        SELECT
            vt.id,
            vt.type_name,
            vt.passenger_capacity,
            vt.description,
            vt.created_at,
            COUNT(v.id) AS vehicle_count
        FROM vehicle_types vt
        LEFT JOIN vehicles v ON v.vehicle_type_id = vt.id
        $where
        GROUP BY vt.id
        ORDER BY vt.passenger_capacity ASC, vt.id ASC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $vehicleTypes = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle types retrieved successfully.',
        'data' => [
            'vehicle_types' => $vehicleTypes,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_vehicle_types' => $totalTypes,
                'total_pages' => (int) ceil($totalTypes / $limit)
            ]
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve vehicle types.'
    ], 500);
}
