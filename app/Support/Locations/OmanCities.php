<?php

namespace App\Support\Locations;

/**
 * The Omani cities the dashboard groups organizations by, and the nearest one to a point.
 */
final class OmanCities
{
    /** Arabic city name => its centre. */
    private const CENTRES = [
        'مسقط' => ['lat' => 23.5880, 'lng' => 58.3829],
        'صلالة' => ['lat' => 17.0194, 'lng' => 54.0897],
        'صحار' => ['lat' => 24.3500, 'lng' => 56.7090],
        'نزوى' => ['lat' => 22.9333, 'lng' => 57.5333],
        'صور' => ['lat' => 22.5667, 'lng' => 59.5289],
        'عبري' => ['lat' => 23.2250, 'lng' => 56.5156],
        'بركاء' => ['lat' => 23.7074, 'lng' => 57.8920],
        'الرستاق' => ['lat' => 23.3908, 'lng' => 57.4244],
        'خصب' => ['lat' => 26.1900, 'lng' => 56.2436],
        'البريمي' => ['lat' => 24.2500, 'lng' => 55.7990],
        'بدبد' => ['lat' => 23.4050, 'lng' => 58.1270],
        'آدم' => ['lat' => 22.3790, 'lng' => 57.5270],
        'هيما' => ['lat' => 19.9980, 'lng' => 56.2750],
        'مصيرة' => ['lat' => 20.6750, 'lng' => 58.8900],
        'جعلان بني بو علي' => ['lat' => 22.0360, 'lng' => 59.3300],
        'شناص' => ['lat' => 24.7426, 'lng' => 56.4653],
        'لوى' => ['lat' => 24.5600, 'lng' => 56.5600],
        'محضة' => ['lat' => 24.3480, 'lng' => 55.9730],
    ];

    private const EARTH_RADIUS_KM = 6371;

    /**
     * @return list<string> the city names, in the order the chart lists them
     */
    public static function names(): array
    {
        return array_keys(self::CENTRES);
    }

    /**
     * The city nearest to a stored organization location, or null when it has no coordinates.
     *
     * @param  array<string, mixed>|string|null  $location  {"coordinates": {"lat": .., "lng": ..}}, as an array or JSON
     */
    public static function nearestTo(array|string|null $location): ?string
    {
        // Some rows hold the JSON encoded twice, so decode until it stops being a string.
        for ($depth = 0; is_string($location) && $depth < 2; $depth++) {
            $location = json_decode($location, true);
        }

        $lat = $location['coordinates']['lat'] ?? null;
        $lng = $location['coordinates']['lng'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }

        $distances = array_map(fn (array $centre) => self::distanceKm((float) $lat, (float) $lng, $centre['lat'], $centre['lng']), self::CENTRES);

        return array_search(min($distances), $distances, true);
    }

    /**
     * Haversine distance between two points.
     */
    private static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
