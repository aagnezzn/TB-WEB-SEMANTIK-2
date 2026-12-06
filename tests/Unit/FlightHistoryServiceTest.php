<?php

namespace Tests\Unit;

use App\Services\FlightHistoryService;
use PHPUnit\Framework\TestCase;

class FlightHistoryServiceTest extends TestCase
{
    public function test_picks_most_recent_flight_to_destination(): void
    {
        $departures = [
            ['icao24' => 'aaa111', 'callsign' => 'GIA400  ', 'firstSeen' => 1_800_000_000, 'lastSeen' => 1_800_000_000 + 95 * 60, 'estArrivalAirport' => 'WADD'],
            ['icao24' => 'bbb222', 'callsign' => 'LNI10   ', 'firstSeen' => 1_800_050_000, 'lastSeen' => 1_800_050_000 + 100 * 60, 'estArrivalAirport' => 'WADD'],
            ['icao24' => 'ccc333', 'callsign' => 'SJY1    ', 'firstSeen' => 1_800_090_000, 'lastSeen' => 1_800_090_000 + 120 * 60, 'estArrivalAirport' => 'WSSS'],
        ];

        $flight = FlightHistoryService::latestMatchingFlight($departures, 'wadd', 982);

        $this->assertNotNull($flight);
        $this->assertSame('LNI10', $flight['callsign']);
        $this->assertSame('bbb222', $flight['icao24']);
        $this->assertSame(100, $flight['duration_minutes']);
        $this->assertSame('2027-01-15T21:53:20+00:00', $flight['departed_at']);
    }

    public function test_ignores_flights_with_implausible_duration_or_missing_times(): void
    {
        $departures = [
            ['callsign' => 'TOOFAST', 'firstSeen' => 1_800_000_000, 'lastSeen' => 1_800_000_000 + 20 * 60, 'estArrivalAirport' => 'WADD'],
            ['callsign' => 'TOOSLOW', 'firstSeen' => 1_800_010_000, 'lastSeen' => 1_800_010_000 + 600 * 60, 'estArrivalAirport' => 'WADD'],
            ['callsign' => 'NOTIME', 'firstSeen' => null, 'lastSeen' => 1_800_020_000, 'estArrivalAirport' => 'WADD'],
            ['callsign' => 'NODEST', 'firstSeen' => 1_800_030_000, 'lastSeen' => 1_800_030_000 + 100 * 60, 'estArrivalAirport' => null],
        ];

        $this->assertNull(FlightHistoryService::latestMatchingFlight($departures, 'WADD', 982));
    }

    public function test_blank_callsign_becomes_null(): void
    {
        $flight = FlightHistoryService::latestMatchingFlight([
            ['callsign' => '        ', 'firstSeen' => 1_800_000_000, 'lastSeen' => 1_800_000_000 + 100 * 60, 'estArrivalAirport' => 'WADD'],
        ], 'WADD', 982);

        $this->assertNull($flight['callsign']);
    }

    public function test_plausible_duration_bounds(): void
    {
        $this->assertFalse(FlightHistoryService::isPlausibleDuration(0, 982));
        $this->assertFalse(FlightHistoryService::isPlausibleDuration(50, 982));
        $this->assertTrue(FlightHistoryService::isPlausibleDuration(100, 982));
        $this->assertTrue(FlightHistoryService::isPlausibleDuration(300, 982));
        $this->assertFalse(FlightHistoryService::isPlausibleDuration(400, 982));
    }
}
