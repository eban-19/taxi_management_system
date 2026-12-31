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
$availabilityStatus = strtoupper(trim($_GET['availability_status'] ?? ''));
$hasVehicle = strtolower(trim($_GET['has_vehicle'] ?? ''));

$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = '(
        d.full_name LIKE :search_name
        OR d.phone LIKE :search_phone
        OR d.license_number LIKE :search_license
        OR v.plate_number LIKE :search_plate
    )';

    $searchValue = '%' . $search . '%';
    $params['search_name'] = $searchValue;
    $params['search_phone'] = $searchValue;
    $params['search_license'] = $searchValue;
    $params['search_plate'] = $searchValue;
}

if ($availabilityStatus !== '') {
    $allowedStatuses = ['AVAILABLE', 'BUSY', 'INACTIVE'];
    if (!in_array($availabilityStatus, $allowedStatuses, true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid availability_status filter.'
        ], 400);
    }

    $conditions[] = 'd.availability_status = :availability_status';
    $params['availability_status'] = $availabilityStatus;
}

if ($hasVehicle === 'true' || $hasVehicle === '1') {
    $conditions[] = 'd.vehicle_id IS NOT NULL';
} elseif ($hasVehicle === 'false' || $hasVehicle === '0') {
    $conditions[] = 'd.vehicle_id IS NULL';
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

try {
    $countStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM drivers d
         LEFT JOIN vehicles v ON d.vehicle_id = v.id
         $where"
    );
    $countStmt->execute($params);
    $totalDrivers = (int) $countStmt->fetchColumn();

    $sql = "
        SELECT
            d.id,
            d.user_id,
            u.email,
            d.vehicle_id,
            v.plate_number,
            v.brand,
            v.model,
            vt.type_name AS vehicle_type,
            vt.passenger_capacity,
            d.full_name,
            d.phone,
            d.license_number,
            d.availability_status,
            d.verification_status,
            d.is_online,
            d.last_online_at,
            (SELECT COUNT(*) FROM bookings b WHERE b.driver_id = d.id AND b.booking_status IN ('CONFIRMED', 'IN_PROGRESS')) AS active_booking_count,
            d.created_at,
            d.updated_at
        FROM drivers d
        LEFT JOIN users u ON d.user_id = u.id
        LEFT JOIN vehicles v ON d.vehicle_id = v.id
        LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
        $where
        ORDER BY d.created_at DESC, d.id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $drivers = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Drivers retrieved successfully.',
        'data' => [
            'drivers' => $drivers,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_drivers' => $totalDrivers,
                'total_pages' => (int) ceil($totalDrivers / $limit)
            ]
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve drivers.'
    ], 500);
}
