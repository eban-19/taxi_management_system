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

Auth::requireRole(['ADMIN', 'MANAGER']);
$db = Database::getConnection();

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = (int) ($_GET['limit'] ?? 10);
$limit = max(1, min($limit, 100));
$offset = ($page - 1) * $limit;

$search = trim($_GET['search'] ?? '');
$vehicleTypeIdParam = $_GET['vehicle_type_id'] ?? null;
$availabilityStatus = strtoupper(trim($_GET['availability_status'] ?? ''));

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = '(
        v.plate_number LIKE :search_plate
        OR v.brand LIKE :search_brand
        OR v.model LIKE :search_model
        OR vt.type_name LIKE :search_type
    )';

    $searchValue = '%' . $search . '%';
    $params['search_plate'] = $searchValue;
    $params['search_brand'] = $searchValue;
    $params['search_model'] = $searchValue;
    $params['search_type'] = $searchValue;
}

if ($vehicleTypeIdParam !== null && $vehicleTypeIdParam !== '') {
    $vehicleTypeId = filter_var($vehicleTypeIdParam, FILTER_VALIDATE_INT);
    if (!$vehicleTypeId || $vehicleTypeId < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid vehicle_type_id filter.'
        ], 400);
    }

    $conditions[] = 'v.vehicle_type_id = :vehicle_type_id';
    $params['vehicle_type_id'] = $vehicleTypeId;
}

if ($availabilityStatus !== '') {
    $allowedStatuses = ['AVAILABLE', 'ASSIGNED', 'MAINTENANCE', 'INACTIVE'];
    if (!in_array($availabilityStatus, $allowedStatuses, true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid availability_status filter.'
        ], 400);
    }

    $conditions[] = 'v.availability_status = :availability_status';
    $params['availability_status'] = $availabilityStatus;
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

try {
    $countStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM vehicles v
         INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
         $where"
    );
    $countStmt->execute($params);
    $totalVehicles = (int) $countStmt->fetchColumn();

    $sql = "
        SELECT
            v.id,
            v.vehicle_type_id,
            vt.type_name,
            vt.passenger_capacity,
            v.plate_number,
            v.brand,
            v.model,
            v.manufacture_year,
            v.availability_status,
            d.id AS driver_id,
            d.full_name AS driver_name,
            v.created_at,
            v.updated_at
        FROM vehicles v
        INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
        LEFT JOIN drivers d ON d.vehicle_id = v.id
        $where
        ORDER BY v.created_at DESC, v.id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $vehicles = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicles retrieved successfully.',
        'data' => [
            'vehicles' => $vehicles,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_vehicles' => $totalVehicles,
                'total_pages' => (int) ceil($totalVehicles / $limit)
            ]
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve vehicles.'
    ], 500);
}
