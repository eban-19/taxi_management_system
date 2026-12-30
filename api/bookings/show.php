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

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid booking ID is required.'
    ], 400);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare(
        'SELECT
            b.id,
            b.booking_reference,
            b.customer_id,
            cu.full_name AS customer_name,
            cu.email AS customer_email,
            cu.phone AS customer_phone,
            b.taxi_service_id,
            ts.service_name,
            ts.base_fare,
            ts.price_per_km,
            b.vehicle_id,
            v.plate_number,
            v.brand,
            v.model,
            vt.type_name AS vehicle_type,
            vt.passenger_capacity,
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
         WHERE b.id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $bookingId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Booking not found.'
        ], 404);
    }

    if ($user['role'] === 'CUSTOMER' && (int) $booking['customer_id'] !== (int) $user['id']) {
        ApiResponse::send([
            'success' => false,
            'message' => 'You do not have permission to view this booking.'
        ], 403);
    }

    $historyStmt = $db->prepare(
        'SELECT
            h.id,
            h.previous_status,
            h.new_status,
            h.changed_by,
            u.full_name AS changed_by_name,
            h.changed_at
         FROM booking_status_history h
         LEFT JOIN users u ON h.changed_by = u.id
         WHERE h.booking_id = :booking_id
         ORDER BY h.changed_at ASC, h.id ASC'
    );
    $historyStmt->execute(['booking_id' => $bookingId]);
    $history = $historyStmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Booking retrieved successfully.',
        'data' => [
            'booking' => $booking,
            'status_history' => $history,
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve booking.'
    ], 500);
}
