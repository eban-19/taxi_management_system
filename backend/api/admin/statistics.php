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

try {
    $db = Database::getConnection();

    // Visitor statistics
    $visitorSummary = $db->query(
        "SELECT
            COUNT(*) AS total_visits,
            COUNT(DISTINCT session_id) AS unique_sessions,
            SUM(CASE WHEN DATE(visited_at) = CURDATE() THEN 1 ELSE 0 END) AS visits_today,
            SUM(CASE WHEN visited_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS visits_last_7_days
         FROM visitor_logs"
    )->fetch();

    $topPages = $db->query(
        "SELECT
            page_path,
            COUNT(*) AS visit_count,
            COUNT(DISTINCT session_id) AS unique_visitors
         FROM visitor_logs
         GROUP BY page_path
         ORDER BY visit_count DESC
         LIMIT 10"
    )->fetchAll();

    $dailyVisits = $db->query(
        "SELECT
            DATE(visited_at) AS visit_date,
            COUNT(*) AS visit_count,
            COUNT(DISTINCT session_id) AS unique_visitors
         FROM visitor_logs
         WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
         GROUP BY DATE(visited_at)
         ORDER BY visit_date ASC"
    )->fetchAll();

    // Booking statistics
    $bookingStatusRows = $db->query(
        "SELECT booking_status, COUNT(*) AS total
         FROM bookings
         GROUP BY booking_status"
    )->fetchAll();

    $bookingsByStatus = [
        'PENDING' => 0,
        'CONFIRMED' => 0,
        'IN_PROGRESS' => 0,
        'COMPLETED' => 0,
        'CANCELLED' => 0,
        'REJECTED' => 0,
    ];
    $totalBookings = 0;

    foreach ($bookingStatusRows as $row) {
        $status = $row['booking_status'];
        $count = (int) $row['total'];
        if (array_key_exists($status, $bookingsByStatus)) {
            $bookingsByStatus[$status] = $count;
        }
        $totalBookings += $count;
    }

    $completedRevenue = (float) $db->query(
        "SELECT COALESCE(SUM(COALESCE(final_fare, estimated_fare)), 0.00)
         FROM bookings
         WHERE booking_status = 'COMPLETED'"
    )->fetchColumn();

    // Fleet, driver, and verification summary
    $fleetSummary = $db->query(
        "SELECT
            (SELECT COUNT(*) FROM taxi_services) AS total_services,
            (SELECT COUNT(*) FROM taxi_services WHERE status = 'ACTIVE') AS active_services,
            (SELECT COUNT(*) FROM vehicles) AS total_vehicles,
            (SELECT COUNT(*) FROM vehicles WHERE availability_status = 'AVAILABLE') AS available_vehicles,
            (SELECT COUNT(*) FROM vehicles WHERE availability_status = 'MAINTENANCE') AS maintenance_vehicles,
            (SELECT COUNT(*) FROM drivers) AS total_drivers,
            (SELECT COUNT(*) FROM drivers WHERE is_online = 1 AND verification_status = 'APPROVED') AS online_drivers,
            (SELECT COUNT(*) FROM drivers WHERE availability_status = 'AVAILABLE' AND verification_status = 'APPROVED') AS available_drivers,
            (SELECT COUNT(*) FROM drivers WHERE availability_status = 'BUSY') AS busy_drivers,
            (SELECT COUNT(*) FROM drivers WHERE verification_status = 'PENDING') AS pending_driver_applications,
            (SELECT COUNT(*) FROM booking_override_requests WHERE status = 'PENDING') AS pending_override_requests"
    )->fetch();

    ApiResponse::send([
        'success' => true,
        'message' => 'Dashboard statistics retrieved successfully.',
        'data' => [
            'visitors' => [
                'total_visits' => (int) ($visitorSummary['total_visits'] ?? 0),
                'unique_sessions' => (int) ($visitorSummary['unique_sessions'] ?? 0),
                'visits_today' => (int) ($visitorSummary['visits_today'] ?? 0),
                'visits_last_7_days' => (int) ($visitorSummary['visits_last_7_days'] ?? 0),
                'top_pages' => $topPages,
                'daily_visits' => $dailyVisits,
            ],
            'bookings' => [
                'total_bookings' => $totalBookings,
                'by_status' => $bookingsByStatus,
                'completed_revenue' => number_format($completedRevenue, 2, '.', ''),
            ],
            'fleet' => [
                'total_services' => (int) $fleetSummary['total_services'],
                'active_services' => (int) $fleetSummary['active_services'],
                'total_vehicles' => (int) $fleetSummary['total_vehicles'],
                'available_vehicles' => (int) $fleetSummary['available_vehicles'],
                'maintenance_vehicles' => (int) $fleetSummary['maintenance_vehicles'],
                'total_drivers' => (int) $fleetSummary['total_drivers'],
                'online_drivers' => (int) $fleetSummary['online_drivers'],
                'available_drivers' => (int) $fleetSummary['available_drivers'],
                'busy_drivers' => (int) $fleetSummary['busy_drivers'],
                'pending_driver_applications' => (int) $fleetSummary['pending_driver_applications'],
                'pending_override_requests' => (int) $fleetSummary['pending_override_requests'],
            ],
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve statistics.'
    ], 500);
}
