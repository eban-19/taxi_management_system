<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';
require_once __DIR__ . '/../../classes/GeoHelper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$user = Auth::requireRole(['CUSTOMER', 'ADMIN', 'MANAGER']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$taxiServiceId = filter_var($input['taxi_service_id'] ?? null, FILTER_VALIDATE_INT);
$pickupLocation = $input['pickup_location'] ?? '';
$destination = $input['destination'] ?? '';
$pickupDatetimeRaw = $input['pickup_datetime'] ?? '';
$passengerCount = filter_var($input['passenger_count'] ?? 1, FILTER_VALIDATE_INT);

$pickupCoords = GeoHelper::validatePair(
    $input['pickup_latitude'] ?? null,
    $input['pickup_longitude'] ?? null,
    'Pickup location'
);
if ($pickupCoords['error'] !== null) {
    ApiResponse::send(['success' => false, 'message' => $pickupCoords['error']], 422);
}

$destCoords = GeoHelper::validatePair(
    $input['destination_latitude'] ?? null,
    $input['destination_longitude'] ?? null,
    'Destination'
);
if ($destCoords['error'] !== null) {
    ApiResponse::send(['success' => false, 'message' => $destCoords['error']], 422);
}

if (
    !is_string($pickupLocation) ||
    !is_string($destination) ||
    !is_string($pickupDatetimeRaw)
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Pickup location, destination, and pickup datetime must be strings.'
    ], 400);
}

$pickupLocation = trim($pickupLocation);
$destination = trim($destination);
$pickupDatetimeRaw = trim($pickupDatetimeRaw);

if (!$taxiServiceId || $taxiServiceId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid taxi_service_id is required.'
    ], 422);
}

if ($pickupLocation === '' || strlen($pickupLocation) > 255) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Pickup location is required and must not exceed 255 characters.'
    ], 422);
}

if ($destination === '' || strlen($destination) > 255) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Destination is required and must not exceed 255 characters.'
    ], 422);
}

if (!$passengerCount || $passengerCount < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Passenger count must be at least 1.'
    ], 422);
}

// Compute distance from coordinates when both pairs are provided; otherwise validate optional distance_km.
$distanceKm = null;
if (
    $pickupCoords['lat'] !== null &&
    $pickupCoords['lng'] !== null &&
    $destCoords['lat'] !== null &&
    $destCoords['lng'] !== null
) {
    $distanceKm = GeoHelper::haversineKm(
        $pickupCoords['lat'],
        $pickupCoords['lng'],
        $destCoords['lat'],
        $destCoords['lng']
    );
} elseif (array_key_exists('distance_km', $input) && $input['distance_km'] !== null && $input['distance_km'] !== '') {
    if (!is_numeric($input['distance_km']) || (float) $input['distance_km'] < 0 || (float) $input['distance_km'] > 10000) {
        ApiResponse::send([
            'success' => false,
            'message' => 'distance_km must be a valid non-negative number.'
        ], 422);
    }
    $distanceKm = round((float) $input['distance_km'], 2);
}

try {
    $pickupDt = new DateTimeImmutable($pickupDatetimeRaw);
} catch (Throwable $e) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid pickup_datetime format. Use YYYY-MM-DD HH:MM:SS or ISO-8601.'
    ], 422);
}

$earliestAllowed = new DateTimeImmutable('-5 minutes');
if ($pickupDt < $earliestAllowed) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Pickup date and time cannot be in the past.'
    ], 422);
}

$customerId = (int) $user['id'];
if (
    in_array($user['role'], ['ADMIN', 'MANAGER'], true) &&
    array_key_exists('customer_id', $input) &&
    $input['customer_id'] !== null &&
    $input['customer_id'] !== ''
) {
    $requestedCustomerId = filter_var($input['customer_id'], FILTER_VALIDATE_INT);
    if (!$requestedCustomerId || $requestedCustomerId < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid customer_id.'
        ], 422);
    }
    $customerId = $requestedCustomerId;
}

try {
    $db = Database::getConnection();

    if ($customerId !== (int) $user['id']) {
        $custStmt = $db->prepare(
            'SELECT id, role, status FROM users WHERE id = :id LIMIT 1'
        );
        $custStmt->execute(['id' => $customerId]);
        $cust = $custStmt->fetch();

        if (!$cust || $cust['status'] !== 'ACTIVE' || $cust['role'] !== 'CUSTOMER') {
            ApiResponse::send([
                'success' => false,
                'message' => 'Selected customer must be an active CUSTOMER account.'
            ], 422);
        }
    }

    // Only active taxi services with at least one eligible vehicle type can be booked.
    $serviceStmt = $db->prepare(
        'SELECT id, service_name, base_fare, price_per_km, status
         FROM taxi_services
         WHERE id = :id
         LIMIT 1'
    );
    $serviceStmt->execute(['id' => $taxiServiceId]);
    $service = $serviceStmt->fetch();

    if (!$service || $service['status'] !== 'ACTIVE') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Selected taxi service is unavailable or inactive.'
        ], 422);
    }

    $capStmt = $db->prepare(
        'SELECT MAX(vt.passenger_capacity)
         FROM service_vehicle_types svt
         INNER JOIN vehicle_types vt ON svt.vehicle_type_id = vt.id
         WHERE svt.service_id = :service_id'
    );
    $capStmt->execute(['service_id' => $taxiServiceId]);
    $maxEligibleCapacity = $capStmt->fetchColumn();

    if ($maxEligibleCapacity === null || $maxEligibleCapacity === false) {
        ApiResponse::send([
            'success' => false,
            'message' => 'This taxi service has no eligible vehicle types configured and cannot accept bookings yet.'
        ], 422);
    }

    if ($passengerCount > (int) $maxEligibleCapacity) {
        ApiResponse::send([
            'success' => false,
            'message' => "Passenger count ($passengerCount) exceeds maximum eligible vehicle capacity ($maxEligibleCapacity) for this service."
        ], 422);
    }

    // Calculate estimated fare on the backend from service pricing snapshot.
    $baseFareSnapshot = (float) $service['base_fare'];
    $pricePerKmSnapshot = (float) $service['price_per_km'];
    $effectiveDistance = $distanceKm ?? 0.0;
    $estimatedFare = $baseFareSnapshot + ($effectiveDistance * $pricePerKmSnapshot);

    $bookingReference = 'TX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $db->beginTransaction();

    $insertStmt = $db->prepare(
        "INSERT INTO bookings
            (booking_reference, customer_id, taxi_service_id,
             pickup_location, pickup_latitude, pickup_longitude,
             destination, destination_latitude, destination_longitude,
             pickup_datetime, passenger_count,
             estimated_distance_km, base_fare_snapshot, price_per_km_snapshot,
             estimated_fare, booking_status)
         VALUES
            (:booking_reference, :customer_id, :taxi_service_id,
             :pickup_location, :pickup_latitude, :pickup_longitude,
             :destination, :destination_latitude, :destination_longitude,
             :pickup_datetime, :passenger_count,
             :estimated_distance_km, :base_fare_snapshot, :price_per_km_snapshot,
             :estimated_fare, 'PENDING')"
    );

    $insertStmt->execute([
        'booking_reference' => $bookingReference,
        'customer_id' => $customerId,
        'taxi_service_id' => $taxiServiceId,
        'pickup_location' => $pickupLocation,
        'pickup_latitude' => $pickupCoords['lat'],
        'pickup_longitude' => $pickupCoords['lng'],
        'destination' => $destination,
        'destination_latitude' => $destCoords['lat'],
        'destination_longitude' => $destCoords['lng'],
        'pickup_datetime' => $pickupDt->format('Y-m-d H:i:s'),
        'passenger_count' => $passengerCount,
        'estimated_distance_km' => $distanceKm !== null ? number_format($distanceKm, 2, '.', '') : null,
        'base_fare_snapshot' => number_format($baseFareSnapshot, 2, '.', ''),
        'price_per_km_snapshot' => number_format($pricePerKmSnapshot, 2, '.', ''),
        'estimated_fare' => number_format($estimatedFare, 2, '.', ''),
    ]);

    $bookingId = (int) $db->lastInsertId();

    $historyStmt = $db->prepare(
        "INSERT INTO booking_status_history
            (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
         VALUES
            (:booking_id, NULL, 'PENDING', :changed_by, :changed_role, 'NORMAL', 'Booking created')"
    );
    $historyStmt->execute([
        'booking_id' => $bookingId,
        'changed_by' => (int) $user['id'],
        'changed_role' => $user['role'],
    ]);

    $db->commit();

    $fetchStmt = $db->prepare(
        'SELECT
            b.id, b.booking_reference, b.customer_id, b.taxi_service_id, ts.service_name,
            b.pickup_location, b.pickup_latitude, b.pickup_longitude,
            b.destination, b.destination_latitude, b.destination_longitude,
            b.pickup_datetime, b.passenger_count,
            b.estimated_distance_km, b.base_fare_snapshot, b.price_per_km_snapshot,
            b.estimated_fare, b.booking_status, b.created_at
         FROM bookings b
         INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
         WHERE b.id = :id
         LIMIT 1'
    );
    $fetchStmt->execute(['id' => $bookingId]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Booking created successfully.',
        'data' => [
            'booking' => $fetchStmt->fetch()
        ]
    ], 201);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to create booking.'
    ], 500);
}
