<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    header('Allow: PATCH');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$user = Auth::requireRole(['MANAGER']);

// Routine manual driver/vehicle assignment is disabled in direct ride-hailing mode.
ApiResponse::send([
    'success' => false,
    'message' => 'Manual driver and vehicle assignment is disabled. Customers select drivers directly when requesting a ride.'
], 403);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid booking ID is required.'
    ], 400);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$vehicleId = filter_var($input['vehicle_id'] ?? null, FILTER_VALIDATE_INT);
$driverId = filter_var($input['driver_id'] ?? null, FILTER_VALIDATE_INT);

if (!$vehicleId || $vehicleId < 1 || !$driverId || $driverId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Valid vehicle_id and driver_id are required.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $bookingStmt = $db->prepare(
        'SELECT id, taxi_service_id, passenger_count, pickup_datetime, booking_status
         FROM bookings
         WHERE id = :id
         FOR UPDATE'
    );
    $bookingStmt->execute(['id' => $bookingId]);
    $booking = $bookingStmt->fetch();

    if (!$booking) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Booking not found.'
        ], 404);
    }

    if (!in_array($booking['booking_status'], ['PENDING', 'CONFIRMED'], true)) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Cannot assign resources to a booking in {$booking['booking_status']} status."
        ], 409);
    }

    $vehicleStmt = $db->prepare(
        'SELECT v.id, v.vehicle_type_id, v.plate_number, v.availability_status,
                vt.type_name, vt.passenger_capacity
         FROM vehicles v
         INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
         WHERE v.id = :id
         FOR UPDATE'
    );
    $vehicleStmt->execute(['id' => $vehicleId]);
    $vehicle = $vehicleStmt->fetch();

    if (!$vehicle) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Selected vehicle not found.'
        ], 404);
    }

    if ($vehicle['availability_status'] !== 'AVAILABLE') {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Selected vehicle must be AVAILABLE (currently {$vehicle['availability_status']})."
        ], 409);
    }

    // Validate service-to-vehicle-type eligibility
    $eligStmt = $db->prepare(
        'SELECT 1 FROM service_vehicle_types
         WHERE service_id = :service_id AND vehicle_type_id = :vehicle_type_id
         LIMIT 1'
    );
    $eligStmt->execute([
        'service_id' => (int) $booking['taxi_service_id'],
        'vehicle_type_id' => (int) $vehicle['vehicle_type_id'],
    ]);

    if (!$eligStmt->fetchColumn()) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Vehicle type '{$vehicle['type_name']}' is not eligible for this taxi service."
        ], 422);
    }

    if ((int) $booking['passenger_count'] > (int) $vehicle['passenger_capacity']) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Passenger count ({$booking['passenger_count']}) exceeds vehicle capacity ({$vehicle['passenger_capacity']})."
        ], 422);
    }

    // If the vehicle has an assigned driver record, ensure that driver is not inactive/unapproved
    $vehDriverStmt = $db->prepare(
        'SELECT id, availability_status, verification_status
         FROM drivers
         WHERE vehicle_id = :vehicle_id
         LIMIT 1'
    );
    $vehDriverStmt->execute(['vehicle_id' => $vehicleId]);
    $vehDriver = $vehDriverStmt->fetch();
    if ($vehDriver && ($vehDriver['availability_status'] === 'INACTIVE' || $vehDriver['verification_status'] !== 'APPROVED')) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Selected vehicle is linked to an inactive or unapproved driver.'
        ], 409);
    }

    $driverStmt = $db->prepare(
        'SELECT id, full_name, availability_status, verification_status
         FROM drivers
         WHERE id = :id
         FOR UPDATE'
    );
    $driverStmt->execute(['id' => $driverId]);
    $driver = $driverStmt->fetch();

    if (!$driver) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Selected driver not found.'
        ], 404);
    }

    if ($driver['verification_status'] !== 'APPROVED') {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Selected driver is not approved.'
        ], 409);
    }

    if ($driver['availability_status'] === 'INACTIVE') {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Selected driver is INACTIVE.'
        ], 409);
    }

    // Prevent conflicting vehicle bookings within a 2-hour window of pickup_datetime.
    $vehConflictStmt = $db->prepare(
        "SELECT id, booking_reference
         FROM bookings
         WHERE vehicle_id = :vehicle_id
           AND id != :booking_id
           AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')
           AND ABS(TIMESTAMPDIFF(MINUTE, pickup_datetime, :pickup_datetime)) < 120
         LIMIT 1"
    );
    $vehConflictStmt->execute([
        'vehicle_id' => $vehicleId,
        'booking_id' => $bookingId,
        'pickup_datetime' => $booking['pickup_datetime'],
    ]);

    if ($conflict = $vehConflictStmt->fetch()) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Selected vehicle has a conflicting active booking ({$conflict['booking_reference']}) near this pickup time."
        ], 409);
    }

    // Prevent conflicting driver bookings within a 2-hour window of pickup_datetime.
    $drvConflictStmt = $db->prepare(
        "SELECT id, booking_reference
         FROM bookings
         WHERE driver_id = :driver_id
           AND id != :booking_id
           AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')
           AND ABS(TIMESTAMPDIFF(MINUTE, pickup_datetime, :pickup_datetime)) < 120
         LIMIT 1"
    );
    $drvConflictStmt->execute([
        'driver_id' => $driverId,
        'booking_id' => $bookingId,
        'pickup_datetime' => $booking['pickup_datetime'],
    ]);

    if ($conflict = $drvConflictStmt->fetch()) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Selected driver has a conflicting active booking ({$conflict['booking_reference']}) near this pickup time."
        ], 409);
    }

    $updateStmt = $db->prepare(
        'UPDATE bookings
         SET vehicle_id = :vehicle_id,
             driver_id = :driver_id
         WHERE id = :id'
    );
    $updateStmt->execute([
        'vehicle_id' => $vehicleId,
        'driver_id' => $driverId,
        'id' => $bookingId,
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle and driver assigned to booking successfully.',
        'data' => [
            'booking_id' => $bookingId,
            'vehicle_id' => $vehicleId,
            'plate_number' => $vehicle['plate_number'],
            'driver_id' => $driverId,
            'driver_name' => $driver['full_name'],
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to assign vehicle and driver to booking.'
    ], 500);
}
