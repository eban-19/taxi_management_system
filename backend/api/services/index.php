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

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = (int) ($_GET['limit'] ?? 10);
$limit = max(1, min($limit, 100));
$offset = ($page - 1) * $limit;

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

if ($user['role'] === 'CUSTOMER') {
    if ($status === '') {
        $conditions[] = "ts.status = 'ACTIVE'";
    }
    // Customers should only see services that have at least one eligible vehicle type configured.
    $conditions[] = 'EXISTS (SELECT 1 FROM service_vehicle_types svt WHERE svt.service_id = ts.id)';
} elseif ($user['role'] === 'MANAGER') {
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

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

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

    if ($services) {
        $serviceIds = array_map(static fn(array $s): int => (int) $s['id'], $services);
        $placeholders = implode(',', array_fill(0, count($serviceIds), '?'));
        $vtStmt = $db->prepare(
            "SELECT svt.service_id, vt.id, vt.type_name, vt.passenger_capacity
             FROM service_vehicle_types svt
             INNER JOIN vehicle_types vt ON svt.vehicle_type_id = vt.id
             WHERE svt.service_id IN ($placeholders)
             ORDER BY vt.passenger_capacity ASC, vt.id ASC"
        );
        $vtStmt->execute($serviceIds);
        $vtByService = [];
        foreach ($vtStmt->fetchAll() as $row) {
            $sid = (int) $row['service_id'];
            $vtByService[$sid][] = [
                'id' => (int) $row['id'],
                'type_name' => $row['type_name'],
                'passenger_capacity' => (int) $row['passenger_capacity'],
            ];
        }
        foreach ($services as &$service) {
            $sid = (int) $service['id'];
            $service['eligible_vehicle_types'] = $vtByService[$sid] ?? [];
        }
        unset($service);
    }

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
