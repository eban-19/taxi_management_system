<?php

declare(strict_types=1);

class GeoHelper
{
    private const EARTH_RADIUS_KM = 6371.0;

    /**
     * Validates a latitude/longitude pair.
     * Returns ['lat' => float|null, 'lng' => float|null, 'error' => string|null].
     */
    public static function validatePair($lat, $lng, string $label): array
    {
        $hasLat = $lat !== null && $lat !== '';
        $hasLng = $lng !== null && $lng !== '';

        if (!$hasLat && !$hasLng) {
            return ['lat' => null, 'lng' => null, 'error' => null];
        }

        if ($hasLat !== $hasLng) {
            return ['lat' => null, 'lng' => null, 'error' => "$label requires both latitude and longitude."];
        }

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return ['lat' => null, 'lng' => null, 'error' => "$label coordinates must be numeric."];
        }

        $latF = (float) $lat;
        $lngF = (float) $lng;

        if (!is_finite($latF) || !is_finite($lngF) || $latF < -90.0 || $latF > 90.0 || $lngF < -180.0 || $lngF > 180.0) {
            return ['lat' => null, 'lng' => null, 'error' => "$label coordinates are out of range (lat -90..90, lng -180..180)."];
        }

        return [
            'lat' => round($latF, 7),
            'lng' => round($lngF, 7),
            'error' => null,
        ];
    }

    /**
     * Computes straight-line (Haversine) distance in km between two coordinate pairs.
     */
    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round(self::EARTH_RADIUS_KM * $c, 2);
    }
}
