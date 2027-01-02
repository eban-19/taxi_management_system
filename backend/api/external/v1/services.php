<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/ExternalAuth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    ApiResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
}

ExternalAuth::requireConsumer();

try {
    $db = Database::getConnection();

    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = (int) ($_GET['limit'] ?? 20);
    $limit = max(1, min($limit, 100));
    $offset = ($page - 1) * $limit;

    $search = trim((string) ($_GET['search'] ?? ''));
    $conditions = [
        "ts.status = 'ACTIVE'",
        'EXISTS (SELECT 1 FROM service_vehicle_types svt WHERE svt.service_id = ts.id)'
    ];
    $params = [];

    if ($search !== '') {
        $conditions[] = '(ts.service_name LIKE :search_name OR ts.description LIKE :search_desc)';
        $val = '%' . $search . '%';
        $params['search_name'] = $val;
        $params['search_desc'] = $val;
    }

    $where = 'WHERE ' . implode(' AND ', $conditions);

    $countStmt = $db->prepare("SELECT COUNT(*) FROM taxi_services ts $where");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $stmt = $db->prepare(
        "SELECT
            ts.id,
            ts.service_name,
            ts.description,
            ts.base_fare,
            ts.price_per_km,
            ts.status,
            ts.created_at
         FROM taxi_services ts
         $where
         ORDER BY ts.id ASC
         LIMIT $limit OFFSET $offset"
    );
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
            $vtByService[(int) $row['service_id']][] = [
                'id' => (int) $row['id'],
                'type_name' => $row['type_name'],
                'passenger_capacity' => (int) $row['passenger_capacity'],
            ];
        }
        foreach ($services as &$service) {
            $service['eligible_vehicle_types'] = $vtByService[(int) $service['id']] ?? [];
        }
        unset($service);
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'Active taxi services retrieved successfully.',
        'data' => [
            'services' => $services,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_services' => $total,
                'total_pages' => (int) ceil($total / $limit),
            ],
        ],
    ]);
} catch (Throwable $e) {
    error_log('External services error: ' . $e->getMessage());
    ApiResponse::send(['success' => false, 'message' => 'Unable to retrieve taxi services.'], 500);
}
