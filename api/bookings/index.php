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
$serviceIdParam = $_GET['taxi_service_id'] ?? null;

$conditions = [];
$params = [];

// Customers can only view their own bookings.
if ($user['role'] === 'CUSTOMER') {
    $conditions[] = 'b.customer_id = :current_customer_id';
    $params['current_customer_id'] = (int) $user['id'];
}

if ($search !== '') {
    $conditions[] = '(
        b.booking_reference LIKE :search_ref
        OR b.pickup_location LIKE :search_pickup
        OR b.destination LIKE :search_dest
        OR cu.full_name LIKE :search_customer
        OR ts.service_name LIKE :search_service
    )';

    $searchValue = '%' . $search . '%';
    $params['search_ref'] = $searchValue;
    $params['search_pickup'] = $searchValue;
    $params['search_dest'] = $searchValue;
    $params['search_customer'] = $searchValue;
    $params['search_service'] = $searchValue;
}

if ($status !== '') {
    $allowedStatuses = ['PENDING', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED', 'REJECTED'];
    if (!in_array($status, $allowedStatuses, true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid booking status filter.'
        ], 400);
    }

    $conditions[] = 'b.booking_status = :status';
    $params['status'] = $status;
}

if ($serviceIdParam !== null && $serviceIdParam !== '') {
    $serviceId = filter_var($serviceIdParam, FILTER_VALIDATE_INT);
    if (!$serviceId || $serviceId < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid taxi_service_id filter.'
        ], 400);
    }

    $conditions[] = 'b.taxi_service_id = :taxi_service_id';
    $params['taxi_service_id'] = $serviceId;
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

try {
    $countStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM bookings b
         INNER JOIN users cu ON b.customer_id = cu.id
         INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
         $where"
    );
    $countStmt->execute($params);
    $totalBookings = (int) $countStmt->fetchColumn();

    $sql = "
        SELECT
            b.id,
            b.booking_reference,
            b.customer_id,
            cu.full_name AS customer_name,
            cu.phone AS customer_phone,
            b.taxi_service_id,
            ts.service_name,
            b.vehicle_id,
            v.plate_number,
            vt.type_name AS vehicle_type,
            b.driver_id,
            d.full_name AS driver_name,
            d.phone AS driver_phone,
            b.pickup_location,
            b.destination,
            b.pickup_datetime,
            b.passenger_count,
            b.estimated_fare,
            b.booking_status,
            b.created_at,
            b.updated_at
        FROM bookings b
        INNER JOIN users cu ON b.customer_id = cu.id
        INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
        LEFT JOIN vehicles v ON b.vehicle_id = v.id
        LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
        LEFT JOIN drivers d ON b.driver_id = d.id
        $where
        ORDER BY b.created_at DESC, b.id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Bookings retrieved successfully.',
        'data' => [
            'bookings' => $bookings,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_bookings' => $totalBookings,
                'total_pages' => (int) ceil($totalBookings / $limit)
            ]
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve bookings.'
    ], 500);
}
