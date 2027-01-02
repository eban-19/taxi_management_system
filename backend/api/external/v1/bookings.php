<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/ExternalAuth.php';
require_once __DIR__ . '/../../../classes/GeoHelper.php';

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    ApiResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$consumer = ExternalAuth::requireConsumer();
$db = Database::getConnection();

if ($method === 'GET') {
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $limit = (int) ($_GET['limit'] ?? 10);
    $limit = max(1, min($limit, 100));
    $offset = ($page - 1) * $limit;

    $conditions = ['b.api_consumer_id = :api_consumer_id'];
    $params = ['api_consumer_id' => $consumer['id']];

    $extCustomer = trim((string) ($_GET['external_customer_id'] ?? ($_SERVER['HTTP_X_EXTERNAL_CUSTOMER_ID'] ?? '')));
    if ($extCustomer !== '') {
        if (strlen($extCustomer) > 120) {
            ApiResponse::send(['success' => false, 'message' => 'Invalid external_customer_id.'], 422);
        }
        $conditions[] = 'b.external_customer_id = :external_customer_id';
        $params['external_customer_id'] = $extCustomer;
    }

    $status = strtoupper(trim((string) ($_GET['status'] ?? '')));
    if ($status !== '') {
        $allowed = ['PENDING', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED', 'REJECTED'];
        if (!in_array($status, $allowed, true)) {
            ApiResponse::send(['success' => false, 'message' => 'Invalid status filter.'], 400);
        }
        $conditions[] = 'b.booking_status = :status';
        $params['status'] = $status;
    }

    $where = 'WHERE ' . implode(' AND ', $conditions);

    try {
        $countStmt = $db->prepare("SELECT COUNT(*) FROM bookings b $where");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $db->prepare(
            "SELECT
                b.id,
                b.booking_reference,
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
                vt.type_name AS vehicle_type,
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
                b.completed_at,
                b.cancelled_at,
                b.created_at
             FROM bookings b
             INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
             LEFT JOIN drivers d ON b.driver_id = d.id
             LEFT JOIN vehicles v ON b.vehicle_id = v.id
             LEFT JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
             $where
             ORDER BY b.created_at DESC, b.id DESC
             LIMIT $limit OFFSET $offset"
        );
        $stmt->execute($params);

        ApiResponse::send([
            'success' => true,
            'message' => 'External bookings retrieved successfully.',
            'data' => [
                'consumer_code' => $consumer['consumer_code'],
                'bookings' => $stmt->fetchAll(),
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total_bookings' => $total,
                    'total_pages' => (int) ceil($total / $limit),
                ],
            ],
        ]);
    } catch (Throwable $e) {
        error_log('External bookings list error: ' . $e->getMessage());
        ApiResponse::send(['success' => false, 'message' => 'Unable to retrieve bookings.'], 500);
    }
}

// POST: Create a direct ride request for an external tourist
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    ApiResponse::send(['success' => false, 'message' => 'Invalid JSON request body.'], 400);
}

$externalCustomerId = ExternalAuth::requireExternalCustomerId($input);
$externalCustomerName = isset($input['external_customer_name']) && is_string($input['external_customer_name'])
    ? trim($input['external_customer_name'])
    : null;
$externalCustomerPhone = isset($input['external_customer_phone']) && is_string($input['external_customer_phone'])
    ? trim($input['external_customer_phone'])
    : null;

if ($externalCustomerName !== null && strlen($externalCustomerName) > 150) {
    ApiResponse::send(['success' => false, 'message' => 'external_customer_name must not exceed 150 characters.'], 422);
}
if ($externalCustomerPhone !== null && strlen($externalCustomerPhone) > 30) {
    ApiResponse::send(['success' => false, 'message' => 'external_customer_phone must not exceed 30 characters.'], 422);
}

$idempotencyKey = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ($input['idempotency_key'] ?? '')));
if ($idempotencyKey !== '' && strlen($idempotencyKey) > 100) {
    ApiResponse::send(['success' => false, 'message' => 'Idempotency-Key must not exceed 100 characters.'], 422);
}
$idempotencyKeyValue = $idempotencyKey !== '' ? $idempotencyKey : null;

$taxiServiceId = filter_var($input['taxi_service_id'] ?? null, FILTER_VALIDATE_INT);
$driverId = filter_var($input['driver_id'] ?? null, FILTER_VALIDATE_INT);
$pickupLocation = $input['pickup_location'] ?? '';
$destination = $input['destination'] ?? '';
$pickupDatetimeRaw = $input['pickup_datetime'] ?? '';
$passengerCount = filter_var($input['passenger_count'] ?? 1, FILTER_VALIDATE_INT);

if (!$taxiServiceId || $taxiServiceId < 1 || !$driverId || $driverId < 1) {
    ApiResponse::send(['success' => false, 'message' => 'Valid taxi_service_id and driver_id are required.'], 422);
}

$pickupCoords = GeoHelper::validatePair($input['pickup_latitude'] ?? null, $input['pickup_longitude'] ?? null, 'Pickup location');
if ($pickupCoords['error'] !== null) {
    ApiResponse::send(['success' => false, 'message' => $pickupCoords['error']], 422);
}

$destCoords = GeoHelper::validatePair($input['destination_latitude'] ?? null, $input['destination_longitude'] ?? null, 'Destination');
if ($destCoords['error'] !== null) {
    ApiResponse::send(['success' => false, 'message' => $destCoords['error']], 422);
}

if (!is_string($pickupLocation) || !is_string($destination) || !is_string($pickupDatetimeRaw)) {
    ApiResponse::send(['success' => false, 'message' => 'pickup_location, destination, and pickup_datetime must be strings.'], 400);
}

$pickupLocation = trim($pickupLocation);
$destination = trim($destination);
$pickupDatetimeRaw = trim($pickupDatetimeRaw);

if ($pickupLocation === '' || strlen($pickupLocation) > 255 || $destination === '' || strlen($destination) > 255) {
    ApiResponse::send(['success' => false, 'message' => 'pickup_location and destination are required (1-255 characters).'], 422);
}

if (!$passengerCount || $passengerCount < 1) {
    ApiResponse::send(['success' => false, 'message' => 'passenger_count must be at least 1.'], 422);
}

$distanceKm = null;
if ($pickupCoords['lat'] !== null && $pickupCoords['lng'] !== null && $destCoords['lat'] !== null && $destCoords['lng'] !== null) {
    $distanceKm = GeoHelper::haversineKm($pickupCoords['lat'], $pickupCoords['lng'], $destCoords['lat'], $destCoords['lng']);
} elseif (array_key_exists('distance_km', $input) && $input['distance_km'] !== null && $input['distance_km'] !== '') {
    if (!is_numeric($input['distance_km']) || (float) $input['distance_km'] < 0 || (float) $input['distance_km'] > 10000) {
        ApiResponse::send(['success' => false, 'message' => 'distance_km must be a valid non-negative number.'], 422);
    }
    $distanceKm = round((float) $input['distance_km'], 2);
}

try {
    $pickupDt = new DateTimeImmutable($pickupDatetimeRaw);
} catch (Throwable $e) {
    ApiResponse::send(['success' => false, 'message' => 'Invalid pickup_datetime format. Use YYYY-MM-DD HH:MM:SS or ISO-8601.'], 422);
}

if ($pickupDt < new DateTimeImmutable('-5 minutes')) {
    ApiResponse::send(['success' => false, 'message' => 'pickup_datetime cannot be in the past.'], 422);
}

try {
    // Idempotency check: return existing booking if this consumer already submitted this key.
    if ($idempotencyKeyValue !== null) {
        $idemStmt = $db->prepare(
            'SELECT id, booking_reference, external_customer_id, taxi_service_id, vehicle_id, driver_id,
                    pickup_location, destination, pickup_datetime, passenger_count,
                    estimated_distance_km, estimated_fare, booking_status, created_at
             FROM bookings
             WHERE api_consumer_id = :api_consumer_id AND idempotency_key = :idempotency_key
             LIMIT 1'
        );
        $idemStmt->execute([
            'api_consumer_id' => $consumer['id'],
            'idempotency_key' => $idempotencyKeyValue,
        ]);
        if ($existingBooking = $idemStmt->fetch()) {
            ApiResponse::send([
                'success' => true,
                'message' => 'Existing booking returned for idempotency key.',
                'data' => [
                    'idempotent_replay' => true,
                    'booking' => $existingBooking,
                ],
            ], 200);
        }
    }

    $serviceStmt = $db->prepare(
        'SELECT id, service_name, base_fare, price_per_km, status FROM taxi_services WHERE id = :id LIMIT 1'
    );
    $serviceStmt->execute(['id' => $taxiServiceId]);
    $service = $serviceStmt->fetch();

    if (!$service || $service['status'] !== 'ACTIVE') {
        ApiResponse::send(['success' => false, 'message' => 'Selected taxi service is unavailable or inactive.'], 422);
    }

    $baseFareSnapshot = (float) $service['base_fare'];
    $pricePerKmSnapshot = (float) $service['price_per_km'];
    $estimatedFare = $baseFareSnapshot + (($distanceKm ?? 0.0) * $pricePerKmSnapshot);
    $bookingReference = 'TX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

    $db->beginTransaction();

    $drvStmt = $db->prepare(
        'SELECT d.id, d.vehicle_id, d.full_name, d.availability_status,
                d.verification_status, d.is_online, u.status AS user_status
         FROM drivers d
         INNER JOIN users u ON d.user_id = u.id
         WHERE d.id = :id
         FOR UPDATE'
    );
    $drvStmt->execute(['id' => $driverId]);
    $selectedDriver = $drvStmt->fetch();

    if (!$selectedDriver) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Selected driver not found.'], 404);
    }
    if ($selectedDriver['user_status'] !== 'ACTIVE' || $selectedDriver['verification_status'] !== 'APPROVED') {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Selected driver is not verified or active.'], 409);
    }
    if (!(bool) $selectedDriver['is_online'] || $selectedDriver['availability_status'] !== 'AVAILABLE') {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Selected driver is currently offline or busy.'], 409);
    }
    if ($selectedDriver['vehicle_id'] === null) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Selected driver does not have an assigned vehicle.'], 409);
    }

    $vehStmt = $db->prepare(
        'SELECT v.id, v.vehicle_type_id, v.availability_status, vt.type_name, vt.passenger_capacity
         FROM vehicles v
         INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
         WHERE v.id = :id
         FOR UPDATE'
    );
    $vehStmt->execute(['id' => (int) $selectedDriver['vehicle_id']]);
    $selectedVehicle = $vehStmt->fetch();

    if (!$selectedVehicle || $selectedVehicle['availability_status'] !== 'AVAILABLE') {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Selected driver\'s vehicle is not available.'], 409);
    }

    $eligStmt = $db->prepare(
        'SELECT 1 FROM service_vehicle_types
         WHERE service_id = :service_id AND vehicle_type_id = :vehicle_type_id LIMIT 1'
    );
    $eligStmt->execute([
        'service_id' => $taxiServiceId,
        'vehicle_type_id' => (int) $selectedVehicle['vehicle_type_id'],
    ]);
    if (!$eligStmt->fetchColumn()) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Selected driver's vehicle type ('{$selectedVehicle['type_name']}') is not eligible for this taxi service."
        ], 422);
    }

    if ($passengerCount > (int) $selectedVehicle['passenger_capacity']) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Passenger count ($passengerCount) exceeds selected vehicle's capacity ({$selectedVehicle['passenger_capacity']})."
        ], 422);
    }

    $conflictStmt = $db->prepare(
        "SELECT booking_reference FROM bookings
         WHERE driver_id = :driver_id
           AND (
               booking_status = 'IN_PROGRESS'
               OR (
                   booking_status = 'CONFIRMED'
                   AND ABS(TIMESTAMPDIFF(MINUTE, pickup_datetime, :pickup_datetime)) < 120
               )
           )
         LIMIT 1"
    );
    $conflictStmt->execute([
        'driver_id' => $driverId,
        'pickup_datetime' => $pickupDt->format('Y-m-d H:i:s'),
    ]);
    if ($conflict = $conflictStmt->fetch()) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Selected driver already has an active or conflicting ride ({$conflict['booking_reference']})."
        ], 409);
    }

    $insertStmt = $db->prepare(
        "INSERT INTO bookings
            (booking_reference, idempotency_key, customer_id, api_consumer_id,
             external_customer_id, external_customer_name, external_customer_phone,
             taxi_service_id, vehicle_id, driver_id,
             pickup_location, pickup_latitude, pickup_longitude,
             destination, destination_latitude, destination_longitude,
             pickup_datetime, passenger_count,
             estimated_distance_km, base_fare_snapshot, price_per_km_snapshot,
             estimated_fare, booking_status)
         VALUES
            (:booking_reference, :idempotency_key, NULL, :api_consumer_id,
             :external_customer_id, :external_customer_name, :external_customer_phone,
             :taxi_service_id, :vehicle_id, :driver_id,
             :pickup_location, :pickup_latitude, :pickup_longitude,
             :destination, :destination_latitude, :destination_longitude,
             :pickup_datetime, :passenger_count,
             :estimated_distance_km, :base_fare_snapshot, :price_per_km_snapshot,
             :estimated_fare, 'PENDING')"
    );
    $insertStmt->execute([
        'booking_reference' => $bookingReference,
        'idempotency_key' => $idempotencyKeyValue,
        'api_consumer_id' => $consumer['id'],
        'external_customer_id' => $externalCustomerId,
        'external_customer_name' => ($externalCustomerName !== null && $externalCustomerName !== '') ? $externalCustomerName : null,
        'external_customer_phone' => ($externalCustomerPhone !== null && $externalCustomerPhone !== '') ? $externalCustomerPhone : null,
        'taxi_service_id' => $taxiServiceId,
        'vehicle_id' => (int) $selectedVehicle['id'],
        'driver_id' => $driverId,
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

    $db->prepare(
        "INSERT INTO booking_status_history
            (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
         VALUES
            (:booking_id, NULL, 'PENDING', NULL, :changed_role, 'NORMAL', :reason)"
    )->execute([
        'booking_id' => $bookingId,
        'changed_role' => $consumer['consumer_code'],
        'reason' => 'Direct ride request sent via ' . $consumer['consumer_code'],
    ]);

    $db->commit();

    $fetchStmt = $db->prepare(
        'SELECT
            b.id, b.booking_reference, b.external_customer_id, b.external_customer_name,
            b.taxi_service_id, ts.service_name,
            b.vehicle_id, v.plate_number, b.driver_id, d.full_name AS driver_name,
            b.pickup_location, b.pickup_latitude, b.pickup_longitude,
            b.destination, b.destination_latitude, b.destination_longitude,
            b.pickup_datetime, b.passenger_count,
            b.estimated_distance_km, b.estimated_fare, b.booking_status, b.created_at
         FROM bookings b
         INNER JOIN taxi_services ts ON b.taxi_service_id = ts.id
         LEFT JOIN vehicles v ON b.vehicle_id = v.id
         LEFT JOIN drivers d ON b.driver_id = d.id
         WHERE b.id = :id
         LIMIT 1'
    );
    $fetchStmt->execute(['id' => $bookingId]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Ride request sent to driver. Waiting for driver acceptance.',
        'data' => [
            'booking' => $fetchStmt->fetch(),
        ],
    ], 201);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('External booking create error: ' . $e->getMessage());
    ApiResponse::send(['success' => false, 'message' => 'Unable to create booking.'], 500);
}
