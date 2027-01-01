<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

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

$action = strtoupper(trim((string) ($input['action'] ?? '')));
$reason = isset($input['reason']) && is_string($input['reason']) ? trim($input['reason']) : null;

if (!in_array($action, ['ACCEPT', 'REJECT'], true)) {
    ApiResponse::send(['success' => false, 'message' => 'action must be ACCEPT or REJECT.'], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $stmt = $db->prepare(
        'SELECT id, driver_id, vehicle_id, pickup_datetime, booking_status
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
        ApiResponse::send(['success' => false, 'message' => 'You are not assigned to this ride request.'], 403);
    }

    if ($booking['booking_status'] !== 'PENDING') {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Cannot respond to a booking in {$booking['booking_status']} status."
        ], 409);
    }

    if ($action === 'REJECT') {
        $db->prepare(
            "UPDATE bookings
             SET booking_status = 'REJECTED',
                 rejected_at = NOW()
             WHERE id = :id"
        )->execute(['id' => $bookingId]);

        $db->prepare(
            "INSERT INTO booking_status_history
                (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
             VALUES
                (:booking_id, 'PENDING', 'REJECTED', :changed_by, 'DRIVER', 'NORMAL', :reason)"
        )->execute([
            'booking_id' => $bookingId,
            'changed_by' => (int) $user['id'],
            'reason' => ($reason !== null && $reason !== '') ? $reason : 'Rejected by driver',
        ]);

        $db->commit();

        ApiResponse::send([
            'success' => true,
            'message' => 'Ride request rejected.',
            'data' => [
                'booking_id' => $bookingId,
                'previous_status' => 'PENDING',
                'new_status' => 'REJECTED',
            ]
        ]);
    }

    // ACCEPT: Atomically lock driver and vehicle rows to enforce single active ride reservation.
    $drvLock = $db->prepare(
        'SELECT id, vehicle_id, availability_status, verification_status, is_online
         FROM drivers
         WHERE id = :id
         FOR UPDATE'
    );
    $drvLock->execute(['id' => (int) $driver['id']]);
    $lockedDriver = $drvLock->fetch();

    if (!$lockedDriver || $lockedDriver['verification_status'] !== 'APPROVED' || !(bool) $lockedDriver['is_online']) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'You must be Online and Approved to accept a ride.'], 409);
    }

    if ($lockedDriver['availability_status'] !== 'AVAILABLE') {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'You already have an active ride or are marked BUSY.'], 409);
    }

    $activeCheck = $db->prepare(
        "SELECT id, booking_reference
         FROM bookings
         WHERE driver_id = :driver_id
           AND id != :booking_id
           AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')
         LIMIT 1
         FOR UPDATE"
    );
    $activeCheck->execute([
        'driver_id' => (int) $driver['id'],
        'booking_id' => $bookingId,
    ]);
    if ($existingActive = $activeCheck->fetch()) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Cannot accept ride while you have another active ride ({$existingActive['booking_reference']})."
        ], 409);
    }

    $vehicleId = $booking['vehicle_id'] !== null ? (int) $booking['vehicle_id'] : ($lockedDriver['vehicle_id'] !== null ? (int) $lockedDriver['vehicle_id'] : null);
    if ($vehicleId !== null) {
        $vehLock = $db->prepare(
            'SELECT id, availability_status FROM vehicles WHERE id = :id FOR UPDATE'
        );
        $vehLock->execute(['id' => $vehicleId]);
        $lockedVehicle = $vehLock->fetch();

        if (!$lockedVehicle || $lockedVehicle['availability_status'] !== 'AVAILABLE') {
            $db->rollBack();
            ApiResponse::send(['success' => false, 'message' => 'Your assigned vehicle is not AVAILABLE.'], 409);
        }

        $db->prepare(
            "UPDATE vehicles SET availability_status = 'ASSIGNED' WHERE id = :id"
        )->execute(['id' => $vehicleId]);
    }

    $db->prepare(
        "UPDATE bookings
         SET booking_status = 'CONFIRMED',
             vehicle_id = :vehicle_id,
             accepted_at = NOW()
         WHERE id = :id"
    )->execute([
        'vehicle_id' => $vehicleId,
        'id' => $bookingId,
    ]);

    $db->prepare(
        "UPDATE drivers SET availability_status = 'BUSY' WHERE id = :id"
    )->execute(['id' => (int) $driver['id']]);

    $db->prepare(
        "INSERT INTO booking_status_history
            (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
         VALUES
            (:booking_id, 'PENDING', 'CONFIRMED', :changed_by, 'DRIVER', 'NORMAL', 'Accepted by driver')"
    )->execute([
        'booking_id' => $bookingId,
        'changed_by' => (int) $user['id'],
    ]);

    // Auto-reject any other competing PENDING requests for this driver.
    $otherPendingStmt = $db->prepare(
        "SELECT id FROM bookings
         WHERE driver_id = :driver_id
           AND id != :booking_id
           AND booking_status = 'PENDING'
         FOR UPDATE"
    );
    $otherPendingStmt->execute([
        'driver_id' => (int) $driver['id'],
        'booking_id' => $bookingId,
    ]);
    $otherPendingIds = $otherPendingStmt->fetchAll(PDO::FETCH_COLUMN);

    if ($otherPendingIds) {
        $rejectStmt = $db->prepare(
            "UPDATE bookings SET booking_status = 'REJECTED', rejected_at = NOW() WHERE id = :id"
        );
        $histStmt = $db->prepare(
            "INSERT INTO booking_status_history
                (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
             VALUES
                (:booking_id, 'PENDING', 'REJECTED', :changed_by, 'DRIVER', 'NORMAL', 'Driver accepted another ride request')"
        );
        foreach ($otherPendingIds as $otherId) {
            $rejectStmt->execute(['id' => (int) $otherId]);
            $histStmt->execute([
                'booking_id' => (int) $otherId,
                'changed_by' => (int) $user['id'],
            ]);
        }
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Ride request accepted. You are now reserved for this trip.',
        'data' => [
            'booking_id' => $bookingId,
            'previous_status' => 'PENDING',
            'new_status' => 'CONFIRMED',
        ]
    ]);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Driver already has an active ride reservation.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to process ride response.'
    ], 500);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to process ride response.'
    ], 500);
}
