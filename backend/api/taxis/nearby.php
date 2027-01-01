<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/GeoHelper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['CUSTOMER', 'ADMIN', 'MANAGER']);

$trackingConfig = require __DIR__ . '/../../config/tracking.php';
$defaultRadius = (float) ($trackingConfig['default_search_radius_km'] ?? 5.0);
$maxRadius = (float) ($trackingConfig['max_search_radius_km'] ?? 50.0);
$staleSeconds = (int) ($trackingConfig['stale_location_seconds'] ?? 120);

$coords = GeoHelper::validatePair($_GET['latitude'] ?? null, $_GET['longitude'] ?? null, 'Search location');
if ($coords['error'] !== null || $coords['lat'] === null || $coords['lng'] === null) {
    ApiResponse::send([
        'success' => false,
        'message' => $coords['error'] ?? 'Valid latitude and longitude query parameters are required.'
    ], 422);
}

$destCoords = GeoHelper::validatePair($_GET['dest_latitude'] ?? null, $_GET['dest_longitude'] ?? null, 'Destination');
if ($destCoords['error'] !== null) {
    ApiResponse::send([
        'success' => false,
        'message' => $destCoords['error']
    ], 422);
}

$serviceIdParam = $_GET['taxi_service_id'] ?? ($_GET['service_id'] ?? null);
$serviceId = null;
if ($serviceIdParam !== null && $serviceIdParam !== '') {
    $serviceId = filter_var($serviceIdParam, FILTER_VALIDATE_INT);
    if (!$serviceId || $serviceId < 1) {
        ApiResponse::send(['success' => false, 'message' => 'Invalid taxi_service_id.'], 422);
    }
}

$radiusKm = $defaultRadius;
if (isset($_GET['radius_km']) && $_GET['radius_km'] !== '') {
    if (!is_numeric($_GET['radius_km']) || (float) $_GET['radius_km'] <= 0) {
        ApiResponse::send(['success' => false, 'message' => 'radius_km must be a positive number.'], 422);
    }
    $radiusKm = min((float) $_GET['radius_km'], $maxRadius);
}

try {
    $db = Database::getConnection();

    $selectedServiceName = null;
    $selectedService = null;
    if ($serviceId !== null) {
        $svcStmt = $db->prepare(
            "SELECT id, service_name, base_fare, price_per_km, status FROM taxi_services WHERE id = :id LIMIT 1"
        );
        $svcStmt->execute(['id' => $serviceId]);
        $svc = $svcStmt->fetch();
        if (!$svc || $svc['status'] !== 'ACTIVE') {
            ApiResponse::send(['success' => false, 'message' => 'Selected taxi service is unavailable or inactive.'], 422);
        }
        $selectedServiceName = $svc['service_name'];
        $selectedService = $svc;
    }

    // Fetch all eligible online, available, unreserved drivers with fresh, sharing GPS coordinates.
    // Unrelated future CONFIRMED bookings (> 120 min away) do not hide an available online driver.
    $sql = "
        SELECT
            d.id AS driver_id,
            d.full_name AS driver_name,
            d.availability_status AS driver_availability,
            v.id AS vehicle_id,
            v.vehicle_type_id,
            v.plate_number,
            v.brand,
            v.model,
            v.manufacture_year,
            v.availability_status AS vehicle_availability,
            vt.type_name AS vehicle_type,
            vt.passenger_capacity,
            dl.latitude,
            dl.longitude,
            dl.accuracy,
            dl.updated_at AS location_updated_at
        FROM drivers d
        INNER JOIN users u ON d.user_id = u.id
        INNER JOIN vehicles v ON d.vehicle_id = v.id
        INNER JOIN vehicle_types vt ON v.vehicle_type_id = vt.id
        INNER JOIN driver_locations dl ON dl.driver_id = d.id
        WHERE u.role = 'DRIVER'
          AND u.status = 'ACTIVE'
          AND d.verification_status = 'APPROVED'
          AND d.is_online = 1
          AND d.availability_status = 'AVAILABLE'
          AND v.availability_status = 'AVAILABLE'
          AND dl.is_sharing = 1
          AND dl.updated_at >= DATE_SUB(NOW(), INTERVAL :stale_seconds SECOND)
          AND NOT EXISTS (
              SELECT 1 FROM bookings b
              WHERE b.driver_id = d.id
                AND (
                    b.booking_status = 'IN_PROGRESS'
                    OR (
                        b.booking_status = 'CONFIRMED'
                        AND ABS(TIMESTAMPDIFF(MINUTE, b.pickup_datetime, NOW())) < 120
                    )
                )
          )
    ";

    $params = ['stale_seconds' => $staleSeconds];

    if ($serviceId !== null) {
        $sql .= "
          AND EXISTS (
              SELECT 1 FROM service_vehicle_types svt
              WHERE svt.service_id = :service_id
                AND svt.vehicle_type_id = v.vehicle_type_id
          )
        ";
        $params['service_id'] = $serviceId;
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $candidates = $stmt->fetchAll();

    // Map vehicle_type_id -> active service details for display and fare estimation
    $svcMapStmt = $db->query(
        "SELECT svt.vehicle_type_id, ts.id AS service_id, ts.service_name, ts.base_fare, ts.price_per_km
         FROM service_vehicle_types svt
         INNER JOIN taxi_services ts ON svt.service_id = ts.id
         WHERE ts.status = 'ACTIVE'
         ORDER BY ts.service_name ASC"
    );
    $servicesByType = [];
    foreach ($svcMapStmt->fetchAll() as $row) {
        $vtId = (int) $row['vehicle_type_id'];
        $servicesByType[$vtId][] = [
            'id' => (int) $row['service_id'],
            'service_name' => $row['service_name'],
            'base_fare' => number_format((float) $row['base_fare'], 2, '.', ''),
            'price_per_km' => number_format((float) $row['price_per_km'], 2, '.', ''),
        ];
    }

    $tripDistanceKm = null;
    if ($destCoords['lat'] !== null && $destCoords['lng'] !== null) {
        $tripDistanceKm = GeoHelper::haversineKm(
            $coords['lat'],
            $coords['lng'],
            $destCoords['lat'],
            $destCoords['lng']
        );
    }

    $nearbyTaxis = [];
    foreach ($candidates as $row) {
        $vtId = (int) $row['vehicle_type_id'];
        $eligibleServices = $servicesByType[$vtId] ?? [];
        if ($serviceId === null && count($eligibleServices) === 0) {
            continue;
        }

        $lat = (float) $row['latitude'];
        $lng = (float) $row['longitude'];
        $distanceKm = GeoHelper::haversineKm($coords['lat'], $coords['lng'], $lat, $lng);

        if ($distanceKm <= $radiusKm) {
            $fareService = $selectedService ?? ($eligibleServices[0] ?? null);
            $estimatedFare = null;
            if ($fareService !== null) {
                $base = (float) $fareService['base_fare'];
                $perKm = (float) $fareService['price_per_km'];
                $estimatedFare = number_format($base + (($tripDistanceKm ?? 0.0) * $perKm), 2, '.', '');
            }

            $nearbyTaxis[] = [
                'driver_id' => (int) $row['driver_id'],
                'driver_name' => $row['driver_name'],
                'availability_status' => $row['driver_availability'],
                'vehicle_id' => (int) $row['vehicle_id'],
                'vehicle_type_id' => $vtId,
                'vehicle_type' => $row['vehicle_type'],
                'passenger_capacity' => (int) $row['passenger_capacity'],
                'plate_number' => $row['plate_number'],
                'brand' => $row['brand'],
                'model' => $row['model'],
                'manufacture_year' => $row['manufacture_year'],
                'latitude' => $lat,
                'longitude' => $lng,
                'accuracy' => $row['accuracy'] !== null ? (float) $row['accuracy'] : null,
                'location_updated_at' => $row['location_updated_at'],
                'distance_km' => $distanceKm,
                'estimated_trip_distance_km' => $tripDistanceKm,
                'estimated_fare' => $estimatedFare,
                'service_category' => $selectedServiceName ?? implode(', ', array_column($eligibleServices, 'service_name')),
                'eligible_services' => $eligibleServices,
            ];
        }
    }

    usort($nearbyTaxis, static fn(array $a, array $b): int => $a['distance_km'] <=> $b['distance_km']);

    ApiResponse::send([
        'success' => true,
        'message' => 'Nearby taxis retrieved successfully.',
        'data' => [
            'search' => [
                'latitude' => $coords['lat'],
                'longitude' => $coords['lng'],
                'radius_km' => $radiusKm,
                'taxi_service_id' => $serviceId,
                'stale_threshold_seconds' => $staleSeconds,
            ],
            'taxis' => $nearbyTaxis,
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to search nearby taxis.'
    ], 500);
}
