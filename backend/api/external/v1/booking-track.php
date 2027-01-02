<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/ExternalAuth.php';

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

$trackingConfig = require __DIR__ . '/../../../config/tracking.php';
$staleSeconds = (int) ($trackingConfig['stale_location_seconds'] ?? 120);

try {
    $db = Database::getConnection();

    $whereClause = ($bookingId && $bookingId >= 1) ? 'b.id = :lookup' : 'b.booking_reference = :lookup';
    $lookupVal = ($bookingId && $bookingId >= 1) ? $bookingId : $bookingRef;

    $stmt = $db->prepare(
        "SELECT
            b.id,
            b.booking_reference,
            b.external_customer_id,
            ts.service_name,
            b.driver_id,
            d.full_name AS driver_name,
            d.phone AS driver_phone,
            b.vehicle_id,
            v.plate_number,
            v.brand,
            v.model,
            vt.type_name AS vehicle_type,
            b.pickup_location,
            b.pickup_latitude,
            b.pickup_longitude,
            b.destination,
            b.destination_latitude,
            b.destination_longitude,
            b.pickup_datetime,
            b.booking_status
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

    $trackingActive = in_array($booking['booking_status'], ['CONFIRMED', 'IN_PROGRESS'], true)
        && $booking['driver_id'] !== null;

    $driverLocation = null;
    $locationStatus = 'UNAVAILABLE';
    $statusMessage = 'Live tracking is available once the driver accepts the ride.';

    if ($trackingActive) {
        $locStmt = $db->prepare(
            'SELECT latitude, longitude, accuracy, is_sharing, updated_at,
                    TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age_seconds
             FROM driver_locations
             WHERE driver_id = :driver_id
             LIMIT 1'
        );
        $locStmt->execute(['driver_id' => (int) $booking['driver_id']]);
        $loc = $locStmt->fetch();

        if (!$loc || !(bool) $loc['is_sharing']) {
            $locationStatus = 'NOT_SHARING';
            $statusMessage = 'Driver location is temporarily unavailable.';
        } elseif ((int) $loc['age_seconds'] > $staleSeconds) {
            $locationStatus = 'STALE';
            $statusMessage = 'Driver location update is stale.';
        } else {
            $locationStatus = 'LIVE';
            $statusMessage = 'Live driver location is active.';
            $driverLocation = [
                'latitude' => (float) $loc['latitude'],
                'longitude' => (float) $loc['longitude'],
                'accuracy' => $loc['accuracy'] !== null ? (float) $loc['accuracy'] : null,
                'updated_at' => $loc['updated_at'],
                'age_seconds' => max(0, (int) $loc['age_seconds']),
            ];
        }
    } elseif (in_array($booking['booking_status'], ['COMPLETED', 'CANCELLED', 'REJECTED'], true)) {
        $locationStatus = 'ENDED';
        $statusMessage = "Tracking ended because booking is {$booking['booking_status']}.";
    }

    ApiResponse::send([
        'success' => true,
        'message' => 'Tracking data retrieved successfully.',
        'data' => [
            'booking' => [
                'id' => (int) $booking['id'],
                'booking_reference' => $booking['booking_reference'],
                'service_name' => $booking['service_name'],
                'booking_status' => $booking['booking_status'],
                'pickup_location' => $booking['pickup_location'],
                'pickup_latitude' => $booking['pickup_latitude'] !== null ? (float) $booking['pickup_latitude'] : null,
                'pickup_longitude' => $booking['pickup_longitude'] !== null ? (float) $booking['pickup_longitude'] : null,
                'destination' => $booking['destination'],
                'destination_latitude' => $booking['destination_latitude'] !== null ? (float) $booking['destination_latitude'] : null,
                'destination_longitude' => $booking['destination_longitude'] !== null ? (float) $booking['destination_longitude'] : null,
                'pickup_datetime' => $booking['pickup_datetime'],
            ],
            'driver' => $booking['driver_id'] !== null ? [
                'id' => (int) $booking['driver_id'],
                'full_name' => $booking['driver_name'],
                'phone' => $booking['driver_phone'],
            ] : null,
            'vehicle' => $booking['vehicle_id'] !== null ? [
                'id' => (int) $booking['vehicle_id'],
                'plate_number' => $booking['plate_number'],
                'brand' => $booking['brand'],
                'model' => $booking['model'],
                'vehicle_type' => $booking['vehicle_type'],
            ] : null,
            'tracking' => [
                'active' => $trackingActive,
                'status' => $locationStatus,
                'message' => $statusMessage,
                'stale_threshold_seconds' => $staleSeconds,
                'driver_location' => $driverLocation,
            ],
        ],
    ]);
} catch (Throwable $e) {
    error_log('External tracking error: ' . $e->getMessage());
    ApiResponse::send(['success' => false, 'message' => 'Unable to retrieve tracking information.'], 500);
}
