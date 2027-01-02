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

$newStatus = strtoupper(trim((string) ($input['status'] ?? '')));
$reason = isset($input['reason']) && is_string($input['reason']) ? trim($input['reason']) : null;

// Managers can only perform exceptional REJECTED or CANCELLED transitions.
// CONFIRMED is controlled by Driver acceptance; IN_PROGRESS and COMPLETED by Driver OTP verification (or Admin override).
$allowedStatuses = ['REJECTED', 'CANCELLED'];

if (!in_array($newStatus, $allowedStatuses, true)) {
    if ($newStatus === 'CONFIRMED') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Manual booking confirmation is disabled. Only the customer-selected driver can accept a ride request.'
        ], 403);
    }

    if (in_array($newStatus, ['IN_PROGRESS', 'COMPLETED'], true)) {
        ApiResponse::send([
            'success' => false,
            'message' => "Managers cannot directly mark a booking as $newStatus. Drivers must verify OTPs, or use the controlled override request workflow."
        ], 403);
    }

    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid booking status.'
    ], 422);
}

$validTransitions = [
    'PENDING' => ['REJECTED', 'CANCELLED'],
    'CONFIRMED' => ['CANCELLED', 'REJECTED'],
    'IN_PROGRESS' => ['CANCELLED'],
    'COMPLETED' => [],
    'CANCELLED' => [],
    'REJECTED' => [],
];

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $bookingStmt = $db->prepare(
        'SELECT id, taxi_service_id, vehicle_id, driver_id, passenger_count, pickup_datetime, booking_status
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

    $currentStatus = $booking['booking_status'];

    if (!in_array($newStatus, $validTransitions[$currentStatus] ?? [], true)) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Invalid status transition from $currentStatus to $newStatus."
        ], 409);
    }

    if ($newStatus === 'CONFIRMED') {
        if ($booking['vehicle_id'] === null || $booking['driver_id'] === null) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'A vehicle and driver must be assigned before confirming a booking.'
            ], 409);
        }

        // Re-validate vehicle eligibility and availability at confirmation time
        $vehStmt = $db->prepare(
            'SELECT v.vehicle_type_id, v.availability_status, vt.type_name
             FROM vehicles v
             INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
             WHERE v.id = :id'
        );
        $vehStmt->execute(['id' => $booking['vehicle_id']]);
        $veh = $vehStmt->fetch();

        if (!$veh || $veh['availability_status'] !== 'AVAILABLE') {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Assigned vehicle is no longer AVAILABLE.'
            ], 409);
        }

        $eligStmt = $db->prepare(
            'SELECT 1 FROM service_vehicle_types
             WHERE service_id = :service_id AND vehicle_type_id = :vehicle_type_id LIMIT 1'
        );
        $eligStmt->execute([
            'service_id' => $booking['taxi_service_id'],
            'vehicle_type_id' => $veh['vehicle_type_id'],
        ]);
        if (!$eligStmt->fetchColumn()) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => "Assigned vehicle type '{$veh['type_name']}' is not eligible for this service."
            ], 422);
        }

        $vehConflict = $db->prepare(
            "SELECT booking_reference FROM bookings
             WHERE vehicle_id = :vehicle_id
               AND id != :booking_id
               AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')
               AND ABS(TIMESTAMPDIFF(MINUTE, pickup_datetime, :pickup_datetime)) < 120
             LIMIT 1"
        );
        $vehConflict->execute([
            'vehicle_id' => $booking['vehicle_id'],
            'booking_id' => $bookingId,
            'pickup_datetime' => $booking['pickup_datetime'],
        ]);

        if ($c = $vehConflict->fetch()) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => "Vehicle conflict with active booking {$c['booking_reference']}."
            ], 409);
        }

        $drvConflict = $db->prepare(
            "SELECT booking_reference FROM bookings
             WHERE driver_id = :driver_id
               AND id != :booking_id
               AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')
               AND ABS(TIMESTAMPDIFF(MINUTE, pickup_datetime, :pickup_datetime)) < 120
             LIMIT 1"
        );
        $drvConflict->execute([
            'driver_id' => $booking['driver_id'],
            'booking_id' => $bookingId,
            'pickup_datetime' => $booking['pickup_datetime'],
        ]);

        if ($c = $drvConflict->fetch()) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => "Driver conflict with active booking {$c['booking_reference']}."
            ], 409);
        }
    }

    if (in_array($newStatus, ['CANCELLED', 'REJECTED'], true)) {
        $db->prepare(
            'UPDATE booking_verifications
             SET invalidated_at = NOW(), otp_encrypted = NULL
             WHERE booking_id = :booking_id
               AND verified_at IS NULL
               AND invalidated_at IS NULL'
        )->execute(['booking_id' => $bookingId]);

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

        if ($booking['driver_id'] !== null) {
            $otherDrv = $db->prepare(
                "SELECT COUNT(*) FROM bookings
                 WHERE driver_id = :driver_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
            );
            $otherDrv->execute(['driver_id' => $booking['driver_id'], 'id' => $bookingId]);

            if ((int) $otherDrv->fetchColumn() === 0) {
                $db->prepare(
                    "UPDATE drivers SET availability_status = 'AVAILABLE'
                     WHERE id = :id AND availability_status = 'BUSY'"
                )->execute(['id' => $booking['driver_id']]);
            }
        }
    }

    if ($newStatus === 'CANCELLED') {
        $updateStmt = $db->prepare(
            "UPDATE bookings SET booking_status = 'CANCELLED', cancelled_at = NOW() WHERE id = :id"
        );
        $updateStmt->execute(['id' => $bookingId]);
    } elseif ($newStatus === 'REJECTED') {
        $updateStmt = $db->prepare(
            "UPDATE bookings SET booking_status = 'REJECTED', rejected_at = NOW() WHERE id = :id"
        );
        $updateStmt->execute(['id' => $bookingId]);
    } else {
        $updateStmt = $db->prepare(
            'UPDATE bookings SET booking_status = :status, accepted_at = COALESCE(accepted_at, NOW()) WHERE id = :id'
        );
        $updateStmt->execute([
            'status' => $newStatus,
            'id' => $bookingId,
        ]);
    }

    $historyStmt = $db->prepare(
        "INSERT INTO booking_status_history
            (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
         VALUES
            (:booking_id, :previous_status, :new_status, :changed_by, :changed_role, 'NORMAL', :reason)"
    );
    $historyStmt->execute([
        'booking_id' => $bookingId,
        'previous_status' => $currentStatus,
        'new_status' => $newStatus,
        'changed_by' => (int) $user['id'],
        'changed_role' => $user['role'],
        'reason' => $reason !== '' ? $reason : null,
    ]);

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Booking status updated successfully.',
        'data' => [
            'booking_id' => $bookingId,
            'previous_status' => $currentStatus,
            'new_status' => $newStatus,
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update booking status.'
    ], 500);
}
