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
$driver = $auth['driver'];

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
if ($input !== null && !is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}
$input = $input ?? [];

$coords = GeoHelper::validatePair($input['latitude'] ?? null, $input['longitude'] ?? null, 'Driver GPS');
if ($coords['error'] !== null) {
    ApiResponse::send(['success' => false, 'message' => $coords['error']], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $stmt = $db->prepare(
        'SELECT id, driver_id, booking_status
         FROM bookings
         WHERE id = :id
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

    if ($booking['booking_status'] !== 'CONFIRMED') {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Cannot mark arrival at pickup when booking status is {$booking['booking_status']}."
        ], 409);
    }

    $otpResult = OtpService::issue($db, $bookingId, 'PICKUP');
    if (!$otpResult['ok']) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => $otpResult['message']
        ], $otpResult['status']);
    }

    $db->prepare(
        'UPDATE bookings
         SET pickup_arrived_at = COALESCE(pickup_arrived_at, NOW())
         WHERE id = :id'
    )->execute(['id' => $bookingId]);

    $db->prepare(
        "INSERT INTO booking_trip_events (booking_id, driver_id, event_type, latitude, longitude)
         VALUES (:booking_id, :driver_id, 'ARRIVED_PICKUP', :lat, :lng)"
    )->execute([
        'booking_id' => $bookingId,
        'driver_id' => (int) $driver['id'],
        'lat' => $coords['lat'],
        'lng' => $coords['lng'],
    ]);

    $db->commit();

    // Never expose the OTP code to the driver.
    ApiResponse::send([
        'success' => true,
        'message' => 'Arrival at pickup recorded. A 6-digit pickup OTP has been sent to the customer.',
        'data' => [
            'booking_id' => $bookingId,
            'verification_type' => 'PICKUP',
            'expires_at' => $otpResult['expires_at'],
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to record arrival at pickup.'
    ], 500);
}
