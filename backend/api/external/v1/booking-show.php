<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/ExternalAuth.php';
require_once __DIR__ . '/../../../classes/OtpService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    ApiResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$consumer = ExternalAuth::requireConsumer();
$externalCustomerId = ExternalAuth::requireExternalCustomerId();

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$bookingRef = trim((string) ($_GET['booking_reference'] ?? ''));

if ((!$bookingId || $bookingId < 1) && $bookingRef === '') {
    ApiResponse::send(['success' => false, 'message' => 'A valid id or booking_reference is required.'], 400);
}

try {
    $db = Database::getConnection();

    $whereClause = ($bookingId && $bookingId >= 1) ? 'b.id = :lookup' : 'b.booking_reference = :lookup';
    $lookupVal = ($bookingId && $bookingId >= 1) ? $bookingId : $bookingRef;

    $stmt = $db->prepare(
        "SELECT
            b.id,
            b.booking_reference,
            b.api_consumer_id,
            b.external_customer_id,
            b.external_customer_name,
            b.external_customer_phone,
            b.taxi_service_id,
            ts.service_name,
            b.driver_id,
            d.full_name AS driver_name,
            d.phone AS driver_phone,
            b.vehicle_id,
            v.plate_number,
            v.brand,
            v.model,
            vt.type_name AS vehicle_type,
            vt.passenger_capacity,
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
         INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
         LEFT JOIN drivers d ON b.driver_id = d.id
         LEFT JOIN vehicles v ON b.vehicle_id = v.id
         LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
         WHERE $whereClause
           AND b.api_consumer_id = :api_consumer_id
           AND b.external_customer_id = :external_customer_id
         LIMIT 1"
    );
    $stmt->execute([
        'lookup' => $lookupVal,
        'api_consumer_id' => $consumer['id'],
        'external_customer_id' => $externalCustomerId,
    ]);
    $booking = $stmt->fetch();

    if (!$booking) {
        ApiResponse::send(['success' => false, 'message' => 'Booking not found.'], 404);
    }

    $id = (int) $booking['id'];

    $historyStmt = $db->prepare(
        'SELECT previous_status, new_status, changed_role, action_type, reason, changed_at
         FROM booking_status_history
         WHERE booking_id = :booking_id
         ORDER BY changed_at ASC, id ASC'
    );
    $historyStmt->execute(['booking_id' => $id]);

    $eventsStmt = $db->prepare(
        'SELECT event_type, latitude, longitude, recorded_at
         FROM booking_trip_events
         WHERE booking_id = :booking_id
         ORDER BY recorded_at ASC, id ASC'
    );
    $eventsStmt->execute(['booking_id' => $id]);

    $otpStmt = $db->prepare(
        'SELECT verification_type, otp_encrypted, expires_at, verified_at
         FROM booking_verifications
         WHERE booking_id = :booking_id
           AND invalidated_at IS NULL
         ORDER BY id DESC'
    );
    $otpStmt->execute(['booking_id' => $id]);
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

    ApiResponse::send([
        'success' => true,
        'message' => 'Booking retrieved successfully.',
        'data' => [
            'booking' => $booking,
            'status_history' => $historyStmt->fetchAll(),
            'trip_events' => $eventsStmt->fetchAll(),
            'active_otps' => $activeOtps,
        ],
    ]);
} catch (Throwable $e) {
    error_log('External booking show error: ' . $e->getMessage());
    ApiResponse::send(['success' => false, 'message' => 'Unable to retrieve booking.'], 500);
}
