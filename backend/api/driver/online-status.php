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
$driver = $auth['driver'];

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !array_key_exists('is_online', $input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'is_online boolean field is required.'
    ], 400);
}

$goOnline = filter_var($input['is_online'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($goOnline === null) {
    ApiResponse::send([
        'success' => false,
        'message' => 'is_online must be a boolean value.'
    ], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    if (!$goOnline) {
        // Prevent going offline during an active assigned booking so customer tracking cannot be interrupted.
        $activeStmt = $db->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE driver_id = :driver_id
               AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
        );
        $activeStmt->execute(['driver_id' => (int) $driver['id']]);

        if ((int) $activeStmt->fetchColumn() > 0) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Cannot go Offline while you have an active (CONFIRMED or IN_PROGRESS) booking.'
            ], 409);
        }

        $db->prepare('UPDATE drivers SET is_online = 0 WHERE id = :id')
           ->execute(['id' => (int) $driver['id']]);

        $db->prepare('UPDATE driver_locations SET is_sharing = 0 WHERE driver_id = :driver_id')
           ->execute(['driver_id' => (int) $driver['id']]);
    } else {
        if ($driver['availability_status'] === 'INACTIVE') {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Inactive drivers cannot go Online.'
            ], 409);
        }

        $db->prepare(
            'UPDATE drivers SET is_online = 1, last_online_at = NOW() WHERE id = :id'
        )->execute(['id' => (int) $driver['id']]);
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => $goOnline ? 'Driver is now Online.' : 'Driver is now Offline.',
        'data' => [
            'driver_id' => (int) $driver['id'],
            'is_online' => $goOnline,
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update online status.'
    ], 500);
}
