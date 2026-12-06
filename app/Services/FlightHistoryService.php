<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Mencari penerbangan asli terakhir antara dua bandara dari riwayat OpenSky Network.
 *
 * Riwayat OpenSky diperbarui setiap malam, jadi yang tersedia hanya penerbangan
 * hingga kemarin (UTC). Daftar keberangkatan diambil per jendela 2 hari (batas API)
 * dan di-cache per bandara, karena data hari yang sudah lewat tidak berubah.
 */
class FlightHistoryService
{
    public const TOKEN_URL = 'https://auth.opensky-network.org/auth/realms/opensky-network/protocol/openid-connect/token';

    public const DEPARTURES_URL = 'https://opensky-network.org/api/flights/departure';

    /** Lebar satu jendela kueri dalam hari (batas maksimal API OpenSky). */
    public const WINDOW_DAYS = 2;

    /** Jumlah jendela yang ditelusuri ke belakang (total 6 hari). */
    public const MAX_WINDOWS = 3;

    public const STATUS_FOUND = 'found';

    public const STATUS_NONE = 'none';

    public const STATUS_UNAVAILABLE = 'unavailable';

    private const TOKEN_CACHE_KEY = 'opensky.token';

    private const COOLDOWN_CACHE_KEY = 'opensky.flights.cooldown';

    /**
     * @return array{status: string, flight: array{callsign: ?string, icao24: ?string, departed_at: string, arrived_at: string, duration_minutes: int}|null}
     */
    public function lastFlight(string $originIcao, string $destinationIcao, float $distanceKm): array
    {
        $originIcao = strtoupper($originIcao);
        $destinationIcao = strtoupper($destinationIcao);
        $today = CarbonImmutable::now('UTC')->startOfDay();

        for ($window = 0; $window < self::MAX_WINDOWS; $window++) {
            $end = $today->subDays($window * self::WINDOW_DAYS);
            $begin = $end->subDays(self::WINDOW_DAYS);

            $departures = $this->departures($originIcao, $begin->getTimestamp(), $end->getTimestamp() - 1);

            if ($departures === null) {
                return ['status' => self::STATUS_UNAVAILABLE, 'flight' => null];
            }

            $flight = self::latestMatchingFlight($departures, $destinationIcao, $distanceKm);

            if ($flight !== null) {
                return ['status' => self::STATUS_FOUND, 'flight' => $flight];
            }
        }

        return ['status' => self::STATUS_NONE, 'flight' => null];
    }

    /**
     * Penerbangan terbaru menuju bandara tujuan yang durasinya masuk akal untuk jarak tersebut.
     *
     * @param  list<array<string, mixed>>  $departures
     * @return array{callsign: ?string, icao24: ?string, departed_at: string, arrived_at: string, duration_minutes: int}|null
     */
    public static function latestMatchingFlight(array $departures, string $destinationIcao, float $distanceKm): ?array
    {
        $latest = null;

        foreach ($departures as $flight) {
            $firstSeen = $flight['firstSeen'] ?? null;
            $lastSeen = $flight['lastSeen'] ?? null;

            if (strcasecmp((string) ($flight['estArrivalAirport'] ?? ''), $destinationIcao) !== 0
                || ! is_int($firstSeen)
                || ! is_int($lastSeen)
                || ! self::isPlausibleDuration(($lastSeen - $firstSeen) / 60, $distanceKm)) {
                continue;
            }

            if ($latest === null || $firstSeen > $latest['firstSeen']) {
                $latest = $flight;
            }
        }

        if ($latest === null) {
            return null;
        }

        $callsign = trim((string) ($latest['callsign'] ?? ''));

        return [
            'callsign' => $callsign !== '' ? $callsign : null,
            'icao24' => $latest['icao24'] ?? null,
            'departed_at' => CarbonImmutable::createFromTimestampUTC($latest['firstSeen'])->toIso8601String(),
            'arrived_at' => CarbonImmutable::createFromTimestampUTC($latest['lastSeen'])->toIso8601String(),
            'duration_minutes' => (int) round(($latest['lastSeen'] - $latest['firstSeen']) / 60),
        ];
    }

    /**
     * Menyaring data ADS-B yang terpotong atau salah tebak tujuan: kecepatan rata-rata
     * harus berada di antara 250 dan 1.000 km/jam, dengan kelonggaran 90 menit untuk holding
     * dan waktu di darat yang ikut terekam.
     */
    public static function isPlausibleDuration(float $minutes, float $distanceKm): bool
    {
        if ($minutes <= 0) {
            return false;
        }

        $fastest = $distanceKm / 1000 * 60;
        $slowest = $distanceKm / 250 * 60 + 90;

        return $minutes >= $fastest && $minutes <= $slowest;
    }

    /**
     * Daftar keberangkatan dari satu bandara pada rentang waktu tertentu.
     * Null berarti OpenSky tidak dapat dihubungi; daftar kosong berarti tidak ada penerbangan.
     *
     * @return list<array<string, mixed>>|null
     */
    private function departures(string $airportIcao, int $begin, int $end): ?array
    {
        $cacheKey = "opensky.departures.{$airportIcao}.{$begin}";

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        if (Cache::has(self::COOLDOWN_CACHE_KEY)) {
            return null;
        }

        try {
            $response = $this->request($airportIcao, $begin, $end);

            if ($response->status() === 401 && $this->hasCredentials()) {
                Cache::forget(self::TOKEN_CACHE_KEY);
                $response = $this->request($airportIcao, $begin, $end);
            }
        } catch (Throwable $e) {
            report($e);
            Cache::put(self::COOLDOWN_CACHE_KEY, true, 120);

            return null;
        }

        if ($response->status() === 404) {
            $departures = [];
        } elseif ($response->successful() && is_array($response->json())) {
            $departures = array_values($response->json());
        } else {
            $retryAfter = (int) $response->header('X-Rate-Limit-Retry-After-Seconds');
            Cache::put(self::COOLDOWN_CACHE_KEY, true, $retryAfter > 0 ? min($retryAfter, 3600) : 120);

            return null;
        }

        Cache::put($cacheKey, $departures, now()->addDays(7));

        return $departures;
    }

    private function request(string $airportIcao, int $begin, int $end): Response
    {
        $request = Http::timeout(15)->acceptJson();

        $token = $this->accessToken();
        if ($token !== null) {
            $request = $request->withToken($token);
        }

        return $request->get(self::DEPARTURES_URL, [
            'airport' => $airportIcao,
            'begin' => $begin,
            'end' => $end,
        ]);
    }

    /**
     * Token OAuth2 (client credentials). Tanpa kredensial, permintaan dikirim anonim
     * dengan kuota yang jauh lebih kecil.
     */
    private function accessToken(): ?string
    {
        if (! $this->hasCredentials()) {
            return null;
        }

        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = Http::timeout(15)->asForm()->post(self::TOKEN_URL, [
            'grant_type' => 'client_credentials',
            'client_id' => config('services.opensky.client_id'),
            'client_secret' => config('services.opensky.client_secret'),
        ]);

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token)) {
            return null;
        }

        $expiresIn = (int) ($response->json('expires_in') ?? 1800);
        Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, $expiresIn - 60));

        return $token;
    }

    private function hasCredentials(): bool
    {
        return filled(config('services.opensky.client_id')) && filled(config('services.opensky.client_secret'));
    }
}
