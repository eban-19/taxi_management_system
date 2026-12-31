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
        'SELECT id, driver_id, vehicle_id, booking_status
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
            'message' => "Cannot start trip when booking status is {$booking['booking_status']}."
        ], 409);
    }

    $verifyResult = OtpService::verify($db, $bookingId, 'PICKUP', $otp);
    if (!$verifyResult['ok']) {
        // Commit attempt_count / invalidation updates before returning error.
        $db->commit();
        ApiResponse::send([
            'success' => false,
            'message' => $verifyResult['message']
        ], $verifyResult['status']);
    }

    $db->prepare(
        "UPDATE bookings
         SET booking_status = 'IN_PROGRESS',
             pickup_verified_at = NOW(),
             started_at = NOW()
         WHERE id = :id"
    )->execute(['id' => $bookingId]);

    if ($booking['vehicle_id'] !== null) {
        $db->prepare(
            "UPDATE vehicles SET availability_status = 'ASSIGNED'
             WHERE id = :id AND availability_status = 'AVAILABLE'"
        )->execute(['id' => $booking['vehicle_id']]);
    }

    $db->prepare(
        "UPDATE drivers SET availability_status = 'BUSY'
         WHERE id = :id AND availability_status = 'AVAILABLE'"
    )->execute(['id' => (int) $driver['id']]);

    $db->prepare(
        "INSERT INTO booking_trip_events (booking_id, driver_id, event_type, latitude, longitude)
         VALUES (:booking_id, :driver_id, 'TRIP_STARTED', :lat, :lng)"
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
            (:booking_id, 'CONFIRMED', 'IN_PROGRESS', :changed_by, 'DRIVER', 'NORMAL', 'Pickup OTP verified')"
    )->execute([
        'booking_id' => $bookingId,
        'changed_by' => (int) $user['id'],
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Pickup OTP verified. Trip is now IN_PROGRESS.',
        'data' => [
            'booking_id' => $bookingId,
            'previous_status' => 'CONFIRMED',
            'new_status' => 'IN_PROGRESS',
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to verify pickup OTP.'
    ], 500);
}
