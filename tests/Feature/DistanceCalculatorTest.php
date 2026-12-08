<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Menguji kalkulator jarak dengan Fuseki dimatikan, sehingga data diambil dari dataset JSON.
 */
class DistanceCalculatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::fake(['*' => Http::response('down', 500)]);
    }

    public function test_distance_api_returns_great_circle_result(): void
    {
        $this->getJson('/api/airports/distance?from=APT-0121&to=APT-0024')
            ->assertOk()
            ->assertJsonPath('from.iata', 'CGK')
            ->assertJsonPath('to.iata', 'DPS')
            ->assertJsonPath('compass', 'E')
            ->assertJsonStructure([
                'from' => ['id', 'name', 'lat', 'lng'],
                'to' => ['id', 'name', 'lat', 'lng'],
                'distance_km', 'distance_nm', 'distance_mi',
                'bearing_deg', 'compass', 'estimated_minutes', 'path',
            ]);
    }

    public function test_distance_api_includes_time_zones_for_arrival_planner(): void
    {
        $this->getJson('/api/airports/distance?from=APT-0121&to=APT-0024')
            ->assertOk()
            ->assertJsonPath('from.timezone', 'Asia/Jakarta')
            ->assertJsonPath('from.tz_abbr', 'WIB')
            ->assertJsonPath('from.utc_offset_minutes', 420)
            ->assertJsonPath('to.timezone', 'Asia/Makassar')
            ->assertJsonPath('to.tz_abbr', 'WITA')
            ->assertJsonPath('time_difference_minutes', 60);

        $this->getJson('/api/airports/distance?from=APT-0270&to=APT-0121')
            ->assertOk()
            ->assertJsonPath('time_difference_minutes', -60);
    }

    public function test_distance_page_shows_arrival_planner(): void
    {
        $this->get('/kalkulator-jarak')
            ->assertOk()
            ->assertSee('id="arrival-planner"', false)
            ->assertSee('"tz_abbr":"WIB"', false);
    }

    public function test_distance_api_is_case_insensitive_for_airport_ids(): void
    {
        $this->getJson('/api/airports/distance?from=apt-0121&to=apt-0270')
            ->assertOk()
            ->assertJsonPath('to.iata', 'SIN');
    }

    public function test_distance_api_requires_both_airports(): void
    {
        $this->getJson('/api/airports/distance?from=APT-0121')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_distance_api_rejects_same_airport(): void
    {
        $this->getJson('/api/airports/distance?from=APT-0121&to=APT-0121')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_distance_api_returns_not_found_for_unknown_airport(): void
    {
        $this->getJson('/api/airports/distance?from=APT-0121&to=APT-9999')
            ->assertNotFound();
    }

    public function test_page_renders_and_preselects_airports_from_query(): void
    {
        $this->get('/kalkulator-jarak?from=APT-0121&to=APT-0024')
            ->assertOk()
            ->assertSee(__('messages.dist_heading'))
            ->assertViewHas('initialFrom', 'APT-0121')
            ->assertViewHas('initialTo', 'APT-0024');
    }

    public function test_page_ignores_unknown_airports_in_query(): void
    {
        $this->get('/kalkulator-jarak?from=bogus')
            ->assertOk()
            ->assertViewHas('initialFrom', null)
            ->assertViewHas('initialTo', null);
    }
}
