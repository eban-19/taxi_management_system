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

$auth = Auth::requireDriver();
$driver = $auth['driver'];
$db = Database::getConnection();

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = (int) ($_GET['limit'] ?? 10);
$limit = max(1, min($limit, 100));
$offset = ($page - 1) * $limit;

$status = strtoupper(trim($_GET['status'] ?? ''));
$conditions = ['b.driver_id = :driver_id'];
$params = ['driver_id' => (int) $driver['id']];

if ($status !== '') {
    $allowed = ['PENDING', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED', 'REJECTED'];
    if (!in_array($status, $allowed, true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid booking status filter.'
        ], 400);
    }

    $conditions[] = 'b.booking_status = :status';
    $params['status'] = $status;
}

$where = 'WHERE ' . implode(' AND ', $conditions);

try {
    $countStmt = $db->prepare("SELECT COUNT(*) FROM bookings b $where");
    $countStmt->execute($params);
    $totalBookings = (int) $countStmt->fetchColumn();

    $sql = "
        SELECT
            b.id,
            b.booking_reference,
            b.taxi_service_id,
            ts.service_name,
            b.vehicle_id,
            v.plate_number,
            vt.type_name AS vehicle_type,
            COALESCE(cu.full_name, b.external_customer_name, 'External Tourist') AS customer_name,
            COALESCE(cu.phone, b.external_customer_phone) AS customer_phone,
            b.pickup_location,
            b.pickup_latitude,
            b.pickup_longitude,
            b.destination,
            b.destination_latitude,
            b.destination_longitude,
            b.pickup_datetime,
            b.passenger_count,
            b.estimated_distance_km,
            b.estimated_fare,
            b.final_distance_km,
            b.final_fare,
            b.booking_status,
            b.accepted_at,
            b.rejected_at,
            b.pickup_arrived_at,
            b.pickup_verified_at,
            b.started_at,
            b.destination_arrived_at,
            b.completion_verified_at,
            b.completed_at,
            b.cancelled_at,
            b.created_at,
            b.updated_at
        FROM bookings b
        INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
        LEFT JOIN users cu ON b.customer_id = cu.id
        LEFT JOIN vehicles v ON b.vehicle_id = v.id
        LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
        $where
        ORDER BY b.pickup_datetime ASC, b.id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Assigned bookings retrieved successfully.',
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
        'message' => 'Unable to retrieve assigned bookings.'
    ], 500);
}
