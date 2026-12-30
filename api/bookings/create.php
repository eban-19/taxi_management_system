<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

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
$distanceKm = $input['distance_km'] ?? 0;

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

if (!is_numeric($distanceKm) || (float) $distanceKm < 0 || (float) $distanceKm > 10000) {
    ApiResponse::send([
        'success' => false,
        'message' => 'distance_km must be a valid non-negative number.'
    ], 422);
}

// Validate pickup_datetime and ensure it is not in the past (with a 5-minute grace window).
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

    // Verify customer exists and is active when specified by Admin/Manager.
    if ($customerId !== (int) $user['id']) {
        $custStmt = $db->prepare(
            "SELECT id, role, status FROM users WHERE id = :id LIMIT 1"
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

    // Only active taxi services can be booked.
    $serviceStmt = $db->prepare(
        "SELECT id, service_name, base_fare, price_per_km, status
         FROM taxi_services
         WHERE id = :id
         LIMIT 1"
    );
    $serviceStmt->execute(['id' => $taxiServiceId]);
    $service = $serviceStmt->fetch();

    if (!$service || $service['status'] !== 'ACTIVE') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Selected taxi service is unavailable or inactive.'
        ], 422);
    }

    // Ensure passenger count does not exceed the largest vehicle type capacity.
    $maxCapStmt = $db->query('SELECT MAX(passenger_capacity) FROM vehicle_types');
    $maxCapacity = (int) $maxCapStmt->fetchColumn();

    if ($maxCapacity > 0 && $passengerCount > $maxCapacity) {
        ApiResponse::send([
            'success' => false,
            'message' => "Passenger count ($passengerCount) exceeds maximum vehicle capacity ($maxCapacity)."
        ], 422);
    }

    // Calculate estimated fare from the taxi service's configured pricing.
    $estimatedFare = (float) $service['base_fare'] + ((float) $service['price_per_km'] * (float) $distanceKm);
    $estimatedFareFormatted = number_format($estimatedFare, 2, '.', '');

    $bookingReference = 'TX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $db->beginTransaction();

    $insertStmt = $db->prepare(
        "INSERT INTO bookings
            (booking_reference, customer_id, taxi_service_id, pickup_location, destination,
             pickup_datetime, passenger_count, estimated_fare, booking_status)
         VALUES
            (:booking_reference, :customer_id, :taxi_service_id, :pickup_location, :destination,
             :pickup_datetime, :passenger_count, :estimated_fare, 'PENDING')"
    );

    $insertStmt->execute([
        'booking_reference' => $bookingReference,
        'customer_id' => $customerId,
        'taxi_service_id' => $taxiServiceId,
        'pickup_location' => $pickupLocation,
        'destination' => $destination,
        'pickup_datetime' => $pickupDt->format('Y-m-d H:i:s'),
        'passenger_count' => $passengerCount,
        'estimated_fare' => $estimatedFareFormatted,
    ]);

    $bookingId = (int) $db->lastInsertId();

    $historyStmt = $db->prepare(
        "INSERT INTO booking_status_history (booking_id, previous_status, new_status, changed_by)
         VALUES (:booking_id, NULL, 'PENDING', :changed_by)"
    );
    $historyStmt->execute([
        'booking_id' => $bookingId,
        'changed_by' => (int) $user['id'],
    ]);

    $db->commit();

    $fetchStmt = $db->prepare(
        'SELECT
            b.id,
            b.booking_reference,
            b.customer_id,
            b.taxi_service_id,
            ts.service_name,
            b.pickup_location,
            b.destination,
            b.pickup_datetime,
            b.passenger_count,
            b.estimated_fare,
            b.booking_status,
            b.created_at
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
