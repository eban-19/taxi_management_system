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

// Drivers may only transition CONFIRMED -> IN_PROGRESS or IN_PROGRESS -> COMPLETED.
$driverTransitions = [
    'CONFIRMED' => ['IN_PROGRESS'],
    'IN_PROGRESS' => ['COMPLETED'],
];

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

        ApiResponse::send([
            'success' => false,
            'message' => 'Booking not found.'
        ], 404);
    }

    if ((int) $booking['driver_id'] !== (int) $driver['id']) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'You do not have permission to update this booking.'
        ], 403);
    }

    $currentStatus = $booking['booking_status'];

    if (!in_array($newStatus, $driverTransitions[$currentStatus] ?? [], true)) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => "Invalid trip status transition from $currentStatus to $newStatus."
        ], 409);
    }

    $updateStmt = $db->prepare(
        'UPDATE bookings SET booking_status = :status WHERE id = :id'
    );
    $updateStmt->execute([
        'status' => $newStatus,
        'id' => $bookingId,
    ]);

    $historyStmt = $db->prepare(
        'INSERT INTO booking_status_history (booking_id, previous_status, new_status, changed_by)
         VALUES (:booking_id, :previous_status, :new_status, :changed_by)'
    );
    $historyStmt->execute([
        'booking_id' => $bookingId,
        'previous_status' => $currentStatus,
        'new_status' => $newStatus,
        'changed_by' => (int) $user['id'],
    ]);

    if ($newStatus === 'IN_PROGRESS') {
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
    } elseif ($newStatus === 'COMPLETED') {
        if ($booking['vehicle_id'] !== null) {
            $otherVeh = $db->prepare(
                "SELECT COUNT(*) FROM bookings
                 WHERE vehicle_id = :vehicle_id AND id != :id AND booking_status = 'IN_PROGRESS'"
            );
            $otherVeh->execute(['vehicle_id' => $booking['vehicle_id'], 'id' => $bookingId]);

            if ((int) $otherVeh->fetchColumn() === 0) {
                $db->prepare(
                    "UPDATE vehicles SET availability_status = 'AVAILABLE'
                     WHERE id = :id AND availability_status = 'ASSIGNED'"
                )->execute(['id' => $booking['vehicle_id']]);
            }
        }

        $otherDrv = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE driver_id = :driver_id AND id != :id AND booking_status = 'IN_PROGRESS'"
        );
        $otherDrv->execute(['driver_id' => (int) $driver['id'], 'id' => $bookingId]);

        if ((int) $otherDrv->fetchColumn() === 0) {
            $db->prepare(
                "UPDATE drivers SET availability_status = 'AVAILABLE'
                 WHERE id = :id AND availability_status = 'BUSY'"
            )->execute(['id' => (int) $driver['id']]);
        }
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Trip status updated successfully.',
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
        'message' => 'Unable to update trip status.'
    ], 500);
}
