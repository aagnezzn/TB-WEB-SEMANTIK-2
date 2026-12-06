<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Menguji API penerbangan asli terakhir dengan OpenSky dipalsukan (Fuseki mati, data dari JSON).
 */
class LastFlightApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        CarbonImmutable::setTestNow('2026-12-06 10:00:00');
        config([
            'services.opensky.client_id' => 'test-client',
            'services.opensky.client_secret' => 'test-secret',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<int, mixed>|int  $departures  Daftar penerbangan, atau kode status HTTP.
     */
    private function fakeOpenSky(array|int $departures): void
    {
        Http::fake([
            'auth.opensky-network.org/*' => Http::response(['access_token' => 'token-123', 'expires_in' => 1800]),
            'opensky-network.org/api/flights/departure*' => is_int($departures)
                ? Http::response('', $departures)
                : Http::response($departures),
            '*' => Http::response('down', 500),
        ]);
    }

    public function test_returns_most_recent_actual_flight(): void
    {
        $departed = CarbonImmutable::parse('2026-12-05 01:00:00', 'UTC')->getTimestamp();

        $this->fakeOpenSky([
            ['icao24' => '8a0001', 'callsign' => 'GIA404  ', 'firstSeen' => $departed, 'lastSeen' => $departed + 98 * 60, 'estDepartureAirport' => 'WIII', 'estArrivalAirport' => 'WADD'],
        ]);

        $this->getJson('/api/airports/last-flight?from=APT-0121&to=APT-0024')
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('flight.callsign', 'GIA404')
            ->assertJsonPath('flight.duration_minutes', 98)
            ->assertJsonPath('flight.departed_at', '2026-12-05T01:00:00+00:00');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/flights/departure')
            && $request->hasHeader('Authorization', 'Bearer token-123')
            && $request['airport'] === 'WIII'
            && $request['begin'] === CarbonImmutable::parse('2026-12-04', 'UTC')->getTimestamp()
            && $request['end'] === CarbonImmutable::parse('2026-12-06', 'UTC')->getTimestamp() - 1);
    }

    public function test_reports_none_after_searching_all_windows_and_caches_them(): void
    {
        $this->fakeOpenSky(404);

        $this->getJson('/api/airports/last-flight?from=APT-0121&to=APT-0024')
            ->assertOk()
            ->assertJsonPath('status', 'none')
            ->assertJsonPath('flight', null);

        $this->getJson('/api/airports/last-flight?from=APT-0121&to=APT-0270')
            ->assertOk()
            ->assertJsonPath('status', 'none');

        $departureRequests = Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/flights/departure'));
        $this->assertCount(3, $departureRequests);
    }

    public function test_reports_unavailable_when_opensky_fails(): void
    {
        $this->fakeOpenSky(503);

        $this->getJson('/api/airports/last-flight?from=APT-0121&to=APT-0024')
            ->assertOk()
            ->assertJsonPath('status', 'unavailable');
    }

    public function test_sends_anonymous_request_without_credentials(): void
    {
        config(['services.opensky.client_id' => null, 'services.opensky.client_secret' => null]);
        $this->fakeOpenSky(404);

        $this->getJson('/api/airports/last-flight?from=APT-0121&to=APT-0024')->assertOk();

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'auth.opensky-network.org'));
        Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization'));
    }

    public function test_validates_airports(): void
    {
        $this->fakeOpenSky(404);

        $this->getJson('/api/airports/last-flight?from=APT-0121&to=APT-0121')
            ->assertUnprocessable();

        $this->getJson('/api/airports/last-flight?from=APT-0121&to=APT-9999')
            ->assertNotFound();
    }
}
