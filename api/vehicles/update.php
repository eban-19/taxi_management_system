<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN', 'MANAGER']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$vehicleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$vehicleId || $vehicleId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid vehicle ID is required.'
    ], 400);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$vehicleTypeId = filter_var($input['vehicle_type_id'] ?? null, FILTER_VALIDATE_INT);
$plateNumber = $input['plate_number'] ?? '';
$brand = $input['brand'] ?? '';
$model = $input['model'] ?? '';
$manufactureYear = $input['manufacture_year'] ?? null;

if (
    !is_string($plateNumber) ||
    (!is_string($brand) && $brand !== null) ||
    (!is_string($model) && $model !== null)
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Plate number, brand, and model must be strings.'
    ], 400);
}

$plateNumber = strtoupper(trim($plateNumber));
$brand = $brand === null ? '' : trim($brand);
$model = $model === null ? '' : trim($model);

if (!$vehicleTypeId || $vehicleTypeId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid vehicle_type_id is required.'
    ], 422);
}

if ($plateNumber === '' || strlen($plateNumber) > 30) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Plate number is required and must not exceed 30 characters.'
    ], 422);
}

if (strlen($brand) > 100 || strlen($model) > 100) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Brand and model must not exceed 100 characters.'
    ], 422);
}

$yearValue = null;
if ($manufactureYear !== null && $manufactureYear !== '') {
    $yearInt = filter_var($manufactureYear, FILTER_VALIDATE_INT);
    $maxYear = (int) date('Y') + 1;
    if (!$yearInt || $yearInt < 1950 || $yearInt > $maxYear) {
        ApiResponse::send([
            'success' => false,
            'message' => "Manufacture year must be between 1950 and $maxYear."
        ], 422);
    }
    $yearValue = $yearInt;
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $existingStmt = $db->prepare(
        'SELECT id, vehicle_type_id FROM vehicles WHERE id = :id FOR UPDATE'
    );
    $existingStmt->execute(['id' => $vehicleId]);
    $existing = $existingStmt->fetch();

    if (!$existing) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Vehicle not found.'
        ], 404);
    }

    $typeStmt = $db->prepare(
        'SELECT id, passenger_capacity FROM vehicle_types WHERE id = :id LIMIT 1'
    );
    $typeStmt->execute(['id' => $vehicleTypeId]);
    $vehicleType = $typeStmt->fetch();

    if (!$vehicleType) {
        $db->rollBack();

        ApiResponse::send([
            'success' => false,
            'message' => 'Selected vehicle_type_id does not exist.'
        ], 422);
    }

    // Prevent changing to a smaller vehicle type if an active booking on this vehicle exceeds its capacity.
    if ((int) $existing['vehicle_type_id'] !== $vehicleTypeId) {
        $bookingCheck = $db->prepare(
            "SELECT MAX(passenger_count)
             FROM bookings
             WHERE vehicle_id = :vehicle_id
               AND booking_status IN ('PENDING', 'CONFIRMED', 'IN_PROGRESS')"
        );
        $bookingCheck->execute(['vehicle_id' => $vehicleId]);
        $maxPassengers = (int) $bookingCheck->fetchColumn();

        if ($maxPassengers > (int) $vehicleType['passenger_capacity']) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => "Cannot change vehicle type because an active booking on this vehicle requires $maxPassengers passengers."
            ], 409);
        }
    }

    $updateStmt = $db->prepare(
        'UPDATE vehicles
         SET vehicle_type_id = :vehicle_type_id,
             plate_number = :plate_number,
             brand = :brand,
             model = :model,
             manufacture_year = :manufacture_year
         WHERE id = :id'
    );
    $updateStmt->execute([
        'vehicle_type_id' => $vehicleTypeId,
        'plate_number' => $plateNumber,
        'brand' => $brand !== '' ? $brand : null,
        'model' => $model !== '' ? $model : null,
        'manufacture_year' => $yearValue,
        'id' => $vehicleId,
    ]);

    $db->commit();

    $fetchStmt = $db->prepare(
        'SELECT
            v.id,
            v.vehicle_type_id,
            vt.type_name,
            vt.passenger_capacity,
            v.plate_number,
            v.brand,
            v.model,
            v.manufacture_year,
            v.availability_status,
            v.created_at,
            v.updated_at
         FROM vehicles v
         INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
         WHERE v.id = :id
         LIMIT 1'
    );
    $fetchStmt->execute(['id' => $vehicleId]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Vehicle updated successfully.',
        'data' => [
            'vehicle' => $fetchStmt->fetch()
        ]
    ]);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'A vehicle with this plate number already exists.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update vehicle.'
    ], 500);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update vehicle.'
    ], 500);
}
