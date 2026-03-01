<?php

namespace DeliveryTracker\Services;

/**
 * Calculate distances and ETA using Haversine formula
 */
class DistanceCalculator
{
    private const EARTH_RADIUS_KM = 6371;

    /**
     * Calculate distance between two GPS coordinates (in kilometers)
     */
    public function calculateDistance(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2
    ): float {
        $lat1Rad = deg2rad($lat1);
        $lng1Rad = deg2rad($lng1);
        $lat2Rad = deg2rad($lat2);
        $lng2Rad = deg2rad($lng2);

        $latDiff = $lat2Rad - $lat1Rad;
        $lngDiff = $lng2Rad - $lng1Rad;

        $a = sin($latDiff / 2) * sin($latDiff / 2) +
             cos($lat1Rad) * cos($lat2Rad) *
             sin($lngDiff / 2) * sin($lngDiff / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return self::EARTH_RADIUS_KM * $c;
    }

    /**
     * Calculate bearing between two points (in degrees)
     */
    public function calculateBearing(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2
    ): float {
        $lat1Rad = deg2rad($lat1);
        $lat2Rad = deg2rad($lat2);
        $lngDiff = deg2rad($lng2 - $lng1);

        $y = sin($lngDiff) * cos($lat2Rad);
        $x = cos($lat1Rad) * sin($lat2Rad) -
             sin($lat1Rad) * cos($lat2Rad) * cos($lngDiff);

        $bearing = atan2($y, $x);
        $bearing = rad2deg($bearing);
        $bearing = ($bearing + 360) % 360;

        return $bearing;
    }
}
