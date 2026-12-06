<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Token OAuth2 (client credentials) OpenSky Network yang dipakai bersama oleh semua service.
 * Tanpa kredensial, permintaan dikirim anonim dengan kuota yang jauh lebih kecil
 * (dan tanpa akses ke riwayat penerbangan).
 */
class OpenSkyTokenProvider
{
    public const TOKEN_URL = 'https://auth.opensky-network.org/auth/realms/opensky-network/protocol/openid-connect/token';

    private const TOKEN_CACHE_KEY = 'opensky.token';

    public function hasCredentials(): bool
    {
        return filled(config('services.opensky.client_id')) && filled(config('services.opensky.client_secret'));
    }

    /**
     * Token akses yang masih berlaku, diambil dari cache atau diminta ulang ke server OpenSky.
     */
    public function token(): ?string
    {
        if (! $this->hasCredentials()) {
            return null;
        }

        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = Http::timeout(15)->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'client_credentials',
                'client_id' => config('services.opensky.client_id'),
                'client_secret' => config('services.opensky.client_secret'),
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token)) {
            return null;
        }

        $expiresIn = (int) ($response->json('expires_in') ?? 1800);
        Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, $expiresIn - 60));

        return $token;
    }

    public function forget(): void
    {
        Cache::forget(self::TOKEN_CACHE_KEY);
    }

    /**
     * Permintaan GET ke API OpenSky dengan token bila tersedia. Jika token ditolak (401),
     * token dibuang lalu permintaan diulang sekali dengan token baru.
     *
     * @param  array<string, mixed>  $query
     */
    public function get(string $url, array $query, int $timeoutSeconds = 15): Response
    {
        $response = $this->request($timeoutSeconds)->get($url, $query);

        if ($response->status() === 401 && $this->hasCredentials()) {
            $this->forget();
            $response = $this->request($timeoutSeconds)->get($url, $query);
        }

        return $response;
    }

    private function request(int $timeoutSeconds): PendingRequest
    {
        $request = Http::timeout($timeoutSeconds)->acceptJson();

        $token = $this->token();

        return $token !== null ? $request->withToken($token) : $request;
    }
}
