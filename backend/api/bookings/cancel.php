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

$user = Auth::requireRole(['CUSTOMER', 'ADMIN', 'MANAGER']);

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

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $stmt = $db->prepare(
        'SELECT id, customer_id, vehicle_id, driver_id, booking_status
         FROM bookings
         WHERE id = :id
         FOR UPDATE'
    );
    $stmt->execute(['id' => $bookingId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Booking not found.'
        ], 404);
    }

    if ($user['role'] === 'CUSTOMER' && (int) $booking['customer_id'] !== (int) $user['id']) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'You can only cancel your own bookings.'
        ], 403);
    }

    if (!in_array($booking['booking_status'], ['PENDING', 'CONFIRMED', 'IN_PROGRESS'], true)) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Booking in {$booking['booking_status']} status cannot be cancelled."
        ], 409);
    }

    $previousStatus = $booking['booking_status'];

    $updateStmt = $db->prepare(
        "UPDATE bookings
         SET booking_status = 'CANCELLED',
             cancelled_at = NOW()
         WHERE id = :id"
    );
    $updateStmt->execute(['id' => $bookingId]);

    // Invalidate any active OTP verification records for this booking.
    $db->prepare(
        'UPDATE booking_verifications
         SET invalidated_at = NOW(), otp_encrypted = NULL
         WHERE booking_id = :booking_id
           AND verified_at IS NULL
           AND invalidated_at IS NULL'
    )->execute(['booking_id' => $bookingId]);

    $historyStmt = $db->prepare(
        "INSERT INTO booking_status_history
            (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
         VALUES
            (:booking_id, :previous_status, 'CANCELLED', :changed_by, :changed_role, 'NORMAL', 'Cancelled by user')"
    );
    $historyStmt->execute([
        'booking_id' => $bookingId,
        'previous_status' => $previousStatus,
        'changed_by' => (int) $user['id'],
        'changed_role' => $user['role'],
    ]);

    // Release vehicle if no other active (CONFIRMED or IN_PROGRESS) booking holds it.
    if ($booking['vehicle_id'] !== null) {
        $otherVehStmt = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE vehicle_id = :vehicle_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $otherVehStmt->execute([
            'vehicle_id' => $booking['vehicle_id'],
            'id' => $bookingId,
        ]);

        if ((int) $otherVehStmt->fetchColumn() === 0) {
            $releaseVeh = $db->prepare(
                "UPDATE vehicles SET availability_status = 'AVAILABLE'
                 WHERE id = :id AND availability_status = 'ASSIGNED'"
            );
            $releaseVeh->execute(['id' => $booking['vehicle_id']]);
        }
    }

    // Release driver reservation if no other active booking holds them (preserves is_online state).
    if ($booking['driver_id'] !== null) {
        $otherDrvStmt = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE driver_id = :driver_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $otherDrvStmt->execute([
            'driver_id' => $booking['driver_id'],
            'id' => $bookingId,
        ]);

        if ((int) $otherDrvStmt->fetchColumn() === 0) {
            $releaseDrv = $db->prepare(
                "UPDATE drivers SET availability_status = 'AVAILABLE'
                 WHERE id = :id AND availability_status = 'BUSY'"
            );
            $releaseDrv->execute(['id' => $booking['driver_id']]);
        }
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Booking cancelled successfully.',
        'data' => [
            'booking_id' => $bookingId,
            'previous_status' => $previousStatus,
            'new_status' => 'CANCELLED',
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to cancel booking.'
    ], 500);
}
