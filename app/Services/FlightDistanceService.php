<?php

namespace App\Services;

/**
 * Kalkulator jarak terbang antar-bandara berdasarkan lintasan lingkaran besar (great-circle).
 * Data bandara diambil dari Fuseki (RDF), dengan dataset JSON lokal sebagai cadangan.
 */
class FlightDistanceService
{
    public const EARTH_RADIUS_KM = 6371.0;

    public const KM_PER_NAUTICAL_MILE = 1.852;

    public const KM_PER_STATUTE_MILE = 1.609344;

    /** Rata-rata kecepatan jelajah pesawat jet komersial (km/jam). */
    public const CRUISE_SPEED_KMH = 800.0;

    /** Tambahan waktu untuk taksi, lepas landas, menanjak, dan pendekatan (menit). */
    public const OVERHEAD_MINUTES = 30;

    private const COMPASS_POINTS = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];

    /** @var list<array<string, mixed>>|null */
    private ?array $airportsCache = null;

    public function __construct(
        private FusekiService $fuseki,
        private AirportLocalTimeService $localTime,
    ) {}

    /**
     * Daftar ringkas bandara yang memiliki koordinat, diurutkan menurut nama.
     * Zona waktu disertakan untuk perencana waktu tiba (ASEAN tanpa DST, jadi selisih UTC tetap).
     *
     * @return list<array{id: string, name: string, iata: ?string, icao: ?string, municipality: ?string, country: ?string, lat: float, lng: float, elevation_ft: int|float|null, type: ?string, region: ?string, timezone: ?string, tz_abbr: ?string, utc_offset_minutes: ?int}>
     */
    public function airports(): array
    {
        if ($this->airportsCache !== null) {
            return $this->airportsCache;
        }

        $source = $this->fuseki->airports() ?: $this->airportsFromJson();

        $airports = [];
        foreach ($source as $airport) {
            if (empty($airport['airport_id'])
                || ! is_numeric($airport['latitude_deg'] ?? null)
                || ! is_numeric($airport['longitude_deg'] ?? null)) {
                continue;
            }

            $zone = $this->localTime->zoneInfo($airport);

            $airports[] = [
                'id' => (string) $airport['airport_id'],
                'name' => (string) ($airport['name'] ?? $airport['airport_id']),
                'iata' => $airport['iata_code'] ?? null,
                'icao' => $airport['icao_code'] ?? null,
                'municipality' => $airport['municipality'] ?? null,
                'country' => $airport['iso_country'] ?? null,
                'lat' => (float) $airport['latitude_deg'],
                'lng' => (float) $airport['longitude_deg'],
                'elevation_ft' => $airport['elevation_ft'] ?? null,
                'type' => $airport['type'] ?? null,
                'region' => $airport['iso_region'] ?? null,
                'timezone' => $zone['timezone'] ?? null,
                'tz_abbr' => $zone['abbreviation'] ?? null,
                'utc_offset_minutes' => $zone['utc_offset_minutes'] ?? null,
            ];
        }

        usort($airports, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $this->airportsCache = $airports;
    }

    /**
     * @return array{id: string, name: string, iata: ?string, icao: ?string, municipality: ?string, country: ?string, lat: float, lng: float, elevation_ft: int|float|null}|null
     */
    public function find(string $airportId): ?array
    {
        foreach ($this->airports() as $airport) {
            if (strcasecmp($airport['id'], $airportId) === 0) {
                return $airport;
            }
        }

        return null;
    }

    /**
     * Menghitung jarak, arah, perkiraan waktu terbang, dan lintasan antara dua bandara.
     *
     * @param  array{lat: float, lng: float}  $from
     * @param  array{lat: float, lng: float}  $to
     * @return array{distance_km: float, distance_nm: float, distance_mi: float, bearing_deg: float, compass: string, estimated_minutes: int, path: list<array{0: float, 1: float}>}
     */
    public static function calculate(array $from, array $to): array
    {
        $distanceKm = self::distanceKm($from['lat'], $from['lng'], $to['lat'], $to['lng']);
        $bearing = self::initialBearing($from['lat'], $from['lng'], $to['lat'], $to['lng']);

        return [
            'distance_km' => round($distanceKm, 1),
            'distance_nm' => round($distanceKm / self::KM_PER_NAUTICAL_MILE, 1),
            'distance_mi' => round($distanceKm / self::KM_PER_STATUTE_MILE, 1),
            'bearing_deg' => round($bearing, 1),
            'compass' => self::compassPoint($bearing),
            'estimated_minutes' => self::estimatedFlightMinutes($distanceKm),
            'path' => self::greatCirclePath($from['lat'], $from['lng'], $to['lat'], $to['lng']),
        ];
    }

    /**
     * Jarak lingkaran besar dengan rumus Haversine (km).
     */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * asin(min(1.0, sqrt($a)));
    }

    /**
     * Arah awal (true bearing) dari titik asal ke tujuan, 0–360 derajat searah jarum jam dari utara.
     */
    public static function initialBearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dLng = deg2rad($lng2 - $lng1);

        $y = sin($dLng) * cos($phi2);
        $x = cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($dLng);

        return fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0);
    }

    public static function compassPoint(float $bearing): string
    {
        $index = (int) round(fmod($bearing + 360.0, 360.0) / 45.0) % count(self::COMPASS_POINTS);

        return self::COMPASS_POINTS[$index];
    }

    /**
     * Perkiraan waktu blok penerbangan: waktu jelajah ditambah overhead darat dan menanjak/menurun.
     */
    public static function estimatedFlightMinutes(float $distanceKm): int
    {
        if ($distanceKm <= 0.0) {
            return 0;
        }

        return (int) round($distanceKm / self::CRUISE_SPEED_KMH * 60 + self::OVERHEAD_MINUTES);
    }

    /**
     * Titik-titik antara di sepanjang lintasan lingkaran besar, untuk digambar di peta.
     *
     * @return list<array{0: float, 1: float}>
     */
    public static function greatCirclePath(float $lat1, float $lng1, float $lat2, float $lng2, int $segments = 64): array
    {
        $phi1 = deg2rad($lat1);
        $lambda1 = deg2rad($lng1);
        $phi2 = deg2rad($lat2);
        $lambda2 = deg2rad($lng2);

        $angularDistance = self::distanceKm($lat1, $lng1, $lat2, $lng2) / self::EARTH_RADIUS_KM;

        if ($angularDistance < 1e-9) {
            return [[round($lat1, 5), round($lng1, 5)], [round($lat2, 5), round($lng2, 5)]];
        }

        $path = [];
        for ($i = 0; $i <= $segments; $i++) {
            $fraction = $i / $segments;
            $a = sin((1 - $fraction) * $angularDistance) / sin($angularDistance);
            $b = sin($fraction * $angularDistance) / sin($angularDistance);

            $x = $a * cos($phi1) * cos($lambda1) + $b * cos($phi2) * cos($lambda2);
            $y = $a * cos($phi1) * sin($lambda1) + $b * cos($phi2) * sin($lambda2);
            $z = $a * sin($phi1) + $b * sin($phi2);

            $path[] = [
                round(rad2deg(atan2($z, sqrt($x ** 2 + $y ** 2))), 5),
                round(rad2deg(atan2($y, $x)), 5),
            ];
        }

        return $path;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function airportsFromJson(): array
    {
        $path = database_path('data/dataset_bandara_tubes.json');

        if (! file_exists($path)) {
            return [];
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path));
        $data = json_decode($content, true);

        return is_array($data) ? $data : [];
    }
}
