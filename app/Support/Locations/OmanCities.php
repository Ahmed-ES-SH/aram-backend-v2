<?php

namespace App\Support\Locations;

/**
 * The Omani cities the dashboard groups organizations by, and the nearest one to a point.
 */
final class OmanCities
{
    /** Arabic city name, as saved on organizations => its English name and its centre. */
    private const CENTRES = [
        'مسقط' => ['en' => 'Muscat', 'lat' => 23.5880, 'lng' => 58.3829],
        'صلالة' => ['en' => 'Salalah', 'lat' => 17.0194, 'lng' => 54.0897],
        'صحار' => ['en' => 'Sohar', 'lat' => 24.3500, 'lng' => 56.7090],
        'نزوى' => ['en' => 'Nizwa', 'lat' => 22.9333, 'lng' => 57.5333],
        'صور' => ['en' => 'Sur', 'lat' => 22.5667, 'lng' => 59.5289],
        'عبري' => ['en' => 'Ibri', 'lat' => 23.2250, 'lng' => 56.5156],
        'بركاء' => ['en' => 'Barka', 'lat' => 23.7074, 'lng' => 57.8920],
        'الرستاق' => ['en' => 'Rustaq', 'lat' => 23.3908, 'lng' => 57.4244],
        'خصب' => ['en' => 'Khasab', 'lat' => 26.1900, 'lng' => 56.2436],
        'البريمي' => ['en' => 'Al Buraimi', 'lat' => 24.2500, 'lng' => 55.7990],
        'بدبد' => ['en' => 'Bidbid', 'lat' => 23.4050, 'lng' => 58.1270],
        'آدم' => ['en' => 'Adam', 'lat' => 22.3790, 'lng' => 57.5270],
        'هيما' => ['en' => 'Haima', 'lat' => 19.9980, 'lng' => 56.2750],
        'مصيرة' => ['en' => 'Masirah', 'lat' => 20.6750, 'lng' => 58.8900],
        'جعلان بني بو علي' => ['en' => 'Jalan Bani Bu Ali', 'lat' => 22.0360, 'lng' => 59.3300],
        'شناص' => ['en' => 'Shinas', 'lat' => 24.7426, 'lng' => 56.4653],
        'لوى' => ['en' => 'Liwa', 'lat' => 24.5600, 'lng' => 56.5600],
        'محضة' => ['en' => 'Mahdah', 'lat' => 24.3480, 'lng' => 55.9730],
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
     * The name to show for a city from names(), in the language of the request.
     */
    public static function label(string $city): string
    {
        return app()->getLocale() === 'ar' ? $city : self::CENTRES[$city]['en'];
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
