<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/ExternalAuth.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['PATCH', 'POST'], true)) {
    header('Allow: PATCH, POST');
    ApiResponse::send(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$consumer = ExternalAuth::requireConsumer();

$input = json_decode(file_get_contents('php://input'), true);
if ($input !== null && !is_array($input)) {
    ApiResponse::send(['success' => false, 'message' => 'Invalid JSON request body.'], 400);
}
$input = $input ?? [];

$externalCustomerId = ExternalAuth::requireExternalCustomerId($input);

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$bookingId && isset($input['booking_id'])) {
    $bookingId = filter_var($input['booking_id'], FILTER_VALIDATE_INT);
}
$bookingRef = trim((string) ($_GET['booking_reference'] ?? ($input['booking_reference'] ?? '')));

if ((!$bookingId || $bookingId < 1) && $bookingRef === '') {
    ApiResponse::send(['success' => false, 'message' => 'A valid id or booking_reference is required.'], 400);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $whereClause = ($bookingId && $bookingId >= 1) ? 'id = :lookup' : 'booking_reference = :lookup';
    $lookupVal = ($bookingId && $bookingId >= 1) ? $bookingId : $bookingRef;

    $stmt = $db->prepare(
        "SELECT id, booking_reference, vehicle_id, driver_id, booking_status
         FROM bookings
         WHERE $whereClause
           AND api_consumer_id = :api_consumer_id
           AND external_customer_id = :external_customer_id
         FOR UPDATE"
    );
    $stmt->execute([
        'lookup' => $lookupVal,
        'api_consumer_id' => $consumer['id'],
        'external_customer_id' => $externalCustomerId,
    ]);
    $booking = $stmt->fetch();

    if (!$booking) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Booking not found.'], 404);
    }

    if (!in_array($booking['booking_status'], ['PENDING', 'CONFIRMED', 'IN_PROGRESS'], true)) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Booking in {$booking['booking_status']} status cannot be cancelled."
        ], 409);
    }

    $id = (int) $booking['id'];
    $previousStatus = $booking['booking_status'];

    $db->prepare(
        "UPDATE bookings
         SET booking_status = 'CANCELLED',
             cancelled_at = NOW()
         WHERE id = :id"
    )->execute(['id' => $id]);

    $db->prepare(
        'UPDATE booking_verifications
         SET invalidated_at = NOW(), otp_encrypted = NULL
         WHERE booking_id = :booking_id
           AND verified_at IS NULL
           AND invalidated_at IS NULL'
    )->execute(['booking_id' => $id]);

    $db->prepare(
        "INSERT INTO booking_status_history
            (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
         VALUES
            (:booking_id, :previous_status, 'CANCELLED', NULL, :changed_role, 'NORMAL', :reason)"
    )->execute([
        'booking_id' => $id,
        'previous_status' => $previousStatus,
        'changed_role' => $consumer['consumer_code'],
        'reason' => 'Cancelled by external customer via ' . $consumer['consumer_code'],
    ]);

    if ($booking['vehicle_id'] !== null) {
        $otherVeh = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE vehicle_id = :vehicle_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $otherVeh->execute(['vehicle_id' => $booking['vehicle_id'], 'id' => $id]);
        if ((int) $otherVeh->fetchColumn() === 0) {
            $db->prepare(
                "UPDATE vehicles SET availability_status = 'AVAILABLE'
                 WHERE id = :id AND availability_status = 'ASSIGNED'"
            )->execute(['id' => $booking['vehicle_id']]);
        }
    }

    if ($booking['driver_id'] !== null) {
        $otherDrv = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE driver_id = :driver_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $otherDrv->execute(['driver_id' => $booking['driver_id'], 'id' => $id]);
        if ((int) $otherDrv->fetchColumn() === 0) {
            $db->prepare(
                "UPDATE drivers SET availability_status = 'AVAILABLE'
                 WHERE id = :id AND availability_status = 'BUSY'"
            )->execute(['id' => $booking['driver_id']]);
        }
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Booking cancelled successfully.',
        'data' => [
            'booking_id' => $id,
            'booking_reference' => $booking['booking_reference'],
            'previous_status' => $previousStatus,
            'new_status' => 'CANCELLED',
        ],
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('External booking cancel error: ' . $e->getMessage());
    ApiResponse::send(['success' => false, 'message' => 'Unable to cancel booking.'], 500);
}
