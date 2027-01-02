<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';
require_once __DIR__ . '/../../classes/GeoHelper.php';
require_once __DIR__ . '/../../classes/OtpService.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PATCH'], true)) {
    header('Allow: POST, PATCH');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$auth = Auth::requireDriver();
$user = $auth['user'];
$driver = $auth['driver'];

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$bookingId || $bookingId < 1) {
    ApiResponse::send(['success' => false, 'message' => 'A valid booking ID is required.'], 400);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    ApiResponse::send(['success' => false, 'message' => 'Invalid JSON request body.'], 400);
}

$otp = trim((string) ($input['otp'] ?? ''));
$coords = GeoHelper::validatePair($input['latitude'] ?? null, $input['longitude'] ?? null, 'Driver GPS');
if ($coords['error'] !== null) {
    ApiResponse::send(['success' => false, 'message' => $coords['error']], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $stmt = $db->prepare(
        'SELECT b.id, b.driver_id, b.vehicle_id, b.booking_status,
                b.pickup_latitude, b.pickup_longitude,
                b.destination_latitude, b.destination_longitude,
                b.estimated_distance_km, b.base_fare_snapshot, b.price_per_km_snapshot,
                b.estimated_fare,
                ts.base_fare AS service_base_fare, ts.price_per_km AS service_price_per_km
         FROM bookings b
         INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
         WHERE b.id = :id
         FOR UPDATE'
    );
    $stmt->execute(['id' => $bookingId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Booking not found.'], 404);
    }

    if ((int) $booking['driver_id'] !== (int) $driver['id']) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'You are not assigned to this booking.'], 403);
    }

    if ($booking['booking_status'] !== 'IN_PROGRESS') {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Cannot complete trip when booking status is {$booking['booking_status']}."
        ], 409);
    }

    $verifyResult = OtpService::verify($db, $bookingId, 'COMPLETION', $otp);
    if (!$verifyResult['ok']) {
        $db->commit();
        ApiResponse::send([
            'success' => false,
            'message' => $verifyResult['message']
        ], $verifyResult['status']);
    }

    // Calculate final distance & final fare without overwriting estimated fare snapshots.
    $startEventStmt = $db->prepare(
        "SELECT latitude, longitude
         FROM booking_trip_events
         WHERE booking_id = :booking_id AND event_type = 'TRIP_STARTED'
         ORDER BY id DESC LIMIT 1"
    );
    $startEventStmt->execute(['booking_id' => $bookingId]);
    $startEvent = $startEventStmt->fetch();

    $finalDistanceKm = null;
    if (
        $startEvent &&
        $startEvent['latitude'] !== null &&
        $startEvent['longitude'] !== null &&
        $coords['lat'] !== null &&
        $coords['lng'] !== null
    ) {
        $finalDistanceKm = GeoHelper::haversineKm(
            (float) $startEvent['latitude'],
            (float) $startEvent['longitude'],
            $coords['lat'],
            $coords['lng']
        );
    } elseif ($booking['estimated_distance_km'] !== null) {
        $finalDistanceKm = round((float) $booking['estimated_distance_km'], 2);
    } elseif (
        $booking['pickup_latitude'] !== null &&
        $booking['pickup_longitude'] !== null &&
        $booking['destination_latitude'] !== null &&
        $booking['destination_longitude'] !== null
    ) {
        $finalDistanceKm = GeoHelper::haversineKm(
            (float) $booking['pickup_latitude'],
            (float) $booking['pickup_longitude'],
            (float) $booking['destination_latitude'],
            (float) $booking['destination_longitude']
        );
    } else {
        $finalDistanceKm = 0.00;
    }

    $baseFareSnapshot = $booking['base_fare_snapshot'] !== null
        ? (float) $booking['base_fare_snapshot']
        : (float) $booking['service_base_fare'];
    $pricePerKmSnapshot = $booking['price_per_km_snapshot'] !== null
        ? (float) $booking['price_per_km_snapshot']
        : (float) $booking['service_price_per_km'];
    $finalFare = round($baseFareSnapshot + ($finalDistanceKm * $pricePerKmSnapshot), 2);

    $db->prepare(
        "UPDATE bookings
         SET booking_status = 'COMPLETED',
             final_distance_km = :final_distance_km,
             final_fare = :final_fare,
             completion_verified_at = NOW(),
             completed_at = NOW()
         WHERE id = :id"
    )->execute([
        'final_distance_km' => number_format($finalDistanceKm, 2, '.', ''),
        'final_fare' => number_format($finalFare, 2, '.', ''),
        'id' => $bookingId,
    ]);

    if ($booking['vehicle_id'] !== null) {
        $otherVeh = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE vehicle_id = :vehicle_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $otherVeh->execute(['vehicle_id' => $booking['vehicle_id'], 'id' => $bookingId]);

        if ((int) $otherVeh->fetchColumn() === 0) {
            $db->prepare(
                "UPDATE vehicles SET availability_status = 'AVAILABLE'
                 WHERE id = :id AND availability_status = 'ASSIGNED'"
            )->execute(['id' => $booking['vehicle_id']]);
        }
    }

    $otherDrv = $db->prepare(
        "SELECT COUNT(*) FROM bookings
         WHERE driver_id = :driver_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
    );
    $otherDrv->execute(['driver_id' => (int) $driver['id'], 'id' => $bookingId]);

    if ((int) $otherDrv->fetchColumn() === 0) {
        $db->prepare(
            "UPDATE drivers SET availability_status = 'AVAILABLE'
             WHERE id = :id AND availability_status = 'BUSY'"
        )->execute(['id' => (int) $driver['id']]);
    }

    $db->prepare(
        "INSERT INTO booking_trip_events (booking_id, driver_id, event_type, latitude, longitude)
         VALUES (:booking_id, :driver_id, 'TRIP_COMPLETED', :lat, :lng)"
    )->execute([
        'booking_id' => $bookingId,
        'driver_id' => (int) $driver['id'],
        'lat' => $coords['lat'],
        'lng' => $coords['lng'],
    ]);

    $db->prepare(
        "INSERT INTO booking_status_history
            (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
         VALUES
            (:booking_id, 'IN_PROGRESS', 'COMPLETED', :changed_by, 'DRIVER', 'NORMAL', 'Completion OTP verified')"
    )->execute([
        'booking_id' => $bookingId,
        'changed_by' => (int) $user['id'],
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Destination OTP verified. Trip completed successfully.',
        'data' => [
            'booking_id' => $bookingId,
            'previous_status' => 'IN_PROGRESS',
            'new_status' => 'COMPLETED',
            'final_distance_km' => number_format($finalDistanceKm, 2, '.', ''),
            'final_fare' => number_format($finalFare, 2, '.', ''),
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to complete trip.'
    ], 500);
}
