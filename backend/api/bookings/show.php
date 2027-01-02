<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/OtpService.php';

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
            b.api_consumer_id,
            ac.consumer_code AS external_group_code,
            b.external_customer_id,
            COALESCE(cu.full_name, b.external_customer_name, \'External Tourist\') AS customer_name,
            cu.email AS customer_email,
            COALESCE(cu.phone, b.external_customer_phone) AS customer_phone,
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
            b.pickup_latitude,
            b.pickup_longitude,
            b.destination,
            b.destination_latitude,
            b.destination_longitude,
            b.pickup_datetime,
            b.passenger_count,
            b.estimated_distance_km,
            b.base_fare_snapshot,
            b.price_per_km_snapshot,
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
         LEFT JOIN users cu ON b.customer_id = cu.id
         LEFT JOIN api_consumers ac ON b.api_consumer_id = ac.id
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
            h.changed_role,
            h.action_type,
            h.reason,
            u.full_name AS changed_by_name,
            h.changed_at
         FROM booking_status_history h
         LEFT JOIN users u ON h.changed_by = u.id
         WHERE h.booking_id = :booking_id
         ORDER BY h.changed_at ASC, h.id ASC'
    );
    $historyStmt->execute(['booking_id' => $bookingId]);
    $history = $historyStmt->fetchAll();

    $vtStmt = $db->prepare(
        'SELECT vt.id, vt.type_name, vt.passenger_capacity
         FROM service_vehicle_types svt
         INNER JOIN vehicle_types vt ON svt.vehicle_type_id = vt.id
         WHERE svt.service_id = :service_id
         ORDER BY vt.passenger_capacity ASC'
    );
    $vtStmt->execute(['service_id' => (int) $booking['taxi_service_id']]);
    $eligibleVehicleTypes = $vtStmt->fetchAll();

    $eventsStmt = $db->prepare(
        'SELECT id, event_type, latitude, longitude, recorded_at
         FROM booking_trip_events
         WHERE booking_id = :booking_id
         ORDER BY recorded_at ASC, id ASC'
    );
    $eventsStmt->execute(['booking_id' => $bookingId]);
    $tripEvents = $eventsStmt->fetchAll();

    $data = [
        'booking' => $booking,
        'eligible_vehicle_types' => $eligibleVehicleTypes,
        'status_history' => $history,
        'trip_events' => $tripEvents,
    ];

    // Development-only OTP delivery: expose active OTPs ONLY to the owning Customer.
    if ($user['role'] === 'CUSTOMER' && (int) $booking['customer_id'] === (int) $user['id']) {
        $otpStmt = $db->prepare(
            'SELECT verification_type, otp_encrypted, expires_at, verified_at
             FROM booking_verifications
             WHERE booking_id = :booking_id
               AND invalidated_at IS NULL
             ORDER BY id DESC'
        );
        $otpStmt->execute(['booking_id' => $bookingId]);
        $activeOtps = ['PICKUP' => null, 'COMPLETION' => null];
        foreach ($otpStmt->fetchAll() as $row) {
            $type = $row['verification_type'];
            if ($activeOtps[$type] === null && $row['verified_at'] === null && strtotime((string) $row['expires_at']) >= time()) {
                $activeOtps[$type] = [
                    'code' => OtpService::decryptForDevDelivery($row['otp_encrypted']),
                    'expires_at' => $row['expires_at'],
                    'delivery_mode' => 'DEV_IN_APP',
                ];
            }
        }
        $data['active_otps'] = $activeOtps;
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'Booking retrieved successfully.',
        'data' => $data
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve booking.'
    ], 500);
}
