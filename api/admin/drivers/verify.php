<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';
require_once __DIR__ . '/../../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    header('Allow: PATCH');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$admin = Auth::requireRole(['ADMIN']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$driverId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$driverId || $driverId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid driver ID is required.'
    ], 400);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$rawDecision = strtoupper(trim((string) ($input['verification_status'] ?? $input['action'] ?? '')));

if ($rawDecision === 'APPROVE' || $rawDecision === 'APPROVED') {
    $newStatus = 'APPROVED';
    $userStatus = 'ACTIVE';
} elseif ($rawDecision === 'REJECT' || $rawDecision === 'REJECTED') {
    $newStatus = 'REJECTED';
    $userStatus = 'INACTIVE';
} else {
    ApiResponse::send([
        'success' => false,
        'message' => 'verification_status must be APPROVED or REJECTED.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $driverStmt = $db->prepare(
        'SELECT id, user_id, verification_status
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
            'message' => 'Driver application not found.'
        ], 404);
    }

    if ($driver['user_id'] !== null && (int) $driver['user_id'] === (int) $admin['id']) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'You cannot approve or reject your own driver record.'
        ], 403);
    }

    if ($newStatus === 'REJECTED') {
        $activeBookingStmt = $db->prepare(
            "SELECT COUNT(*)
             FROM bookings
             WHERE driver_id = :driver_id
               AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $activeBookingStmt->execute(['driver_id' => $driverId]);

        if ((int) $activeBookingStmt->fetchColumn() > 0) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Cannot reject a driver who is currently assigned to an active booking.'
            ], 409);
        }

        $updateDriver = $db->prepare(
            "UPDATE drivers
             SET verification_status = 'REJECTED',
                 vehicle_id = NULL
             WHERE id = :id"
        );
        $updateDriver->execute(['id' => $driverId]);
    } else {
        $updateDriver = $db->prepare(
            "UPDATE drivers
             SET verification_status = 'APPROVED'
             WHERE id = :id"
        );
        $updateDriver->execute(['id' => $driverId]);
    }

    if ($driver['user_id'] !== null) {
        $updateUser = $db->prepare(
            'UPDATE users SET status = :status WHERE id = :user_id'
        );
        $updateUser->execute([
            'status' => $userStatus,
            'user_id' => (int) $driver['user_id'],
        ]);
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => $newStatus === 'APPROVED'
            ? 'Driver application approved and account activated.'
            : 'Driver application rejected and account deactivated.',
        'data' => [
            'driver_id' => $driverId,
            'verification_status' => $newStatus,
            'account_status' => $userStatus,
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to process driver verification.'
    ], 500);
}
