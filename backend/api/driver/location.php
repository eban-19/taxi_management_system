<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';
require_once __DIR__ . '/../../classes/GeoHelper.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) {
    header('Allow: POST, PUT');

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
if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$coords = GeoHelper::validatePair($input['latitude'] ?? null, $input['longitude'] ?? null, 'Driver location');
if ($coords['error'] !== null || $coords['lat'] === null || $coords['lng'] === null) {
    ApiResponse::send([
        'success' => false,
        'message' => $coords['error'] ?? 'Valid latitude and longitude are required.'
    ], 422);
}

$accuracy = null;
if (array_key_exists('accuracy', $input) && $input['accuracy'] !== null && $input['accuracy'] !== '') {
    if (!is_numeric($input['accuracy']) || (float) $input['accuracy'] < 0 || (float) $input['accuracy'] > 100000) {
        ApiResponse::send(['success' => false, 'message' => 'Invalid accuracy value.'], 422);
    }
    $accuracy = round((float) $input['accuracy'], 2);
}

$clientTimestamp = null;
if (array_key_exists('timestamp', $input) && $input['timestamp'] !== null && $input['timestamp'] !== '') {
    try {
        $dt = is_numeric($input['timestamp'])
            ? (new DateTimeImmutable())->setTimestamp((int) round((float) $input['timestamp'] / (((float) $input['timestamp'] > 9999999999) ? 1000 : 1)))
            : new DateTimeImmutable((string) $input['timestamp']);

        if ($dt > new DateTimeImmutable('+5 minutes')) {
            ApiResponse::send(['success' => false, 'message' => 'Location timestamp cannot be in the future.'], 422);
        }
        $clientTimestamp = $dt->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        ApiResponse::send(['success' => false, 'message' => 'Invalid timestamp format.'], 422);
    }
}

try {
    $db = Database::getConnection();

    $activeStmt = $db->prepare(
        "SELECT COUNT(*) FROM bookings
         WHERE driver_id = :driver_id
           AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
    );
    $activeStmt->execute(['driver_id' => (int) $driver['id']]);
    $hasActiveBooking = (int) $activeStmt->fetchColumn() > 0;

    if (!$driver['is_online'] && !$hasActiveBooking) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Driver must be Online or have an active booking to share location.'
        ], 409);
    }

    $stmt = $db->prepare(
        'INSERT INTO driver_locations
            (driver_id, latitude, longitude, accuracy, is_sharing, client_timestamp, updated_at)
         VALUES
            (:driver_id, :latitude, :longitude, :accuracy, 1, :client_timestamp, NOW())
         ON DUPLICATE KEY UPDATE
            latitude = VALUES(latitude),
            longitude = VALUES(longitude),
            accuracy = VALUES(accuracy),
            is_sharing = 1,
            client_timestamp = VALUES(client_timestamp),
            updated_at = NOW()'
    );
    $stmt->execute([
        'driver_id' => (int) $driver['id'],
        'latitude' => $coords['lat'],
        'longitude' => $coords['lng'],
        'accuracy' => $accuracy,
        'client_timestamp' => $clientTimestamp,
    ]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Location updated successfully.',
        'data' => [
            'driver_id' => (int) $driver['id'],
            'latitude' => $coords['lat'],
            'longitude' => $coords['lng'],
            'accuracy' => $accuracy,
            'is_sharing' => true,
            'updated_at' => date('Y-m-d H:i:s'),
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update driver location.'
    ], 500);
}
