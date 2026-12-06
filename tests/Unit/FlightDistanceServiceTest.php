<?php

namespace Tests\Unit;

use App\Services\FlightDistanceService;
use PHPUnit\Framework\TestCase;

class FlightDistanceServiceTest extends TestCase
{
    public function test_one_degree_of_longitude_on_equator_is_about_111_km(): void
    {
        $this->assertEqualsWithDelta(111.19, FlightDistanceService::distanceKm(0, 0, 0, 1), 0.01);
    }

    public function test_distance_is_zero_for_same_point_and_symmetric(): void
    {
        $this->assertSame(0.0, FlightDistanceService::distanceKm(-6.12557, 106.655998, -6.12557, 106.655998));

        $this->assertEqualsWithDelta(
            FlightDistanceService::distanceKm(-6.12557, 106.655998, -8.748409, 115.167123),
            FlightDistanceService::distanceKm(-8.748409, 115.167123, -6.12557, 106.655998),
            1e-9,
        );
    }

    public function test_initial_bearing_for_cardinal_directions(): void
    {
        $this->assertEqualsWithDelta(0.0, FlightDistanceService::initialBearing(0, 0, 10, 0), 1e-9);
        $this->assertEqualsWithDelta(90.0, FlightDistanceService::initialBearing(0, 0, 0, 10), 1e-9);
        $this->assertEqualsWithDelta(180.0, FlightDistanceService::initialBearing(10, 0, 0, 0), 1e-9);
        $this->assertEqualsWithDelta(270.0, FlightDistanceService::initialBearing(0, 10, 0, 0), 1e-9);
    }

    public function test_compass_point_rounds_to_nearest_of_eight_directions(): void
    {
        $this->assertSame('N', FlightDistanceService::compassPoint(0));
        $this->assertSame('N', FlightDistanceService::compassPoint(350));
        $this->assertSame('NE', FlightDistanceService::compassPoint(40));
        $this->assertSame('E', FlightDistanceService::compassPoint(100));
        $this->assertSame('SW', FlightDistanceService::compassPoint(220));
        $this->assertSame('NW', FlightDistanceService::compassPoint(320));
    }

    public function test_estimated_flight_minutes_adds_overhead_to_cruise_time(): void
    {
        $this->assertSame(0, FlightDistanceService::estimatedFlightMinutes(0));
        $this->assertSame(90, FlightDistanceService::estimatedFlightMinutes(800));
        $this->assertSame(150, FlightDistanceService::estimatedFlightMinutes(1600));
    }

    public function test_great_circle_path_starts_and_ends_at_the_airports(): void
    {
        $path = FlightDistanceService::greatCirclePath(-6.12557, 106.655998, 3.637847, 98.870566, 32);

        $this->assertCount(33, $path);
        $this->assertEqualsWithDelta(-6.12557, $path[0][0], 1e-4);
        $this->assertEqualsWithDelta(106.655998, $path[0][1], 1e-4);
        $this->assertEqualsWithDelta(3.637847, $path[32][0], 1e-4);
        $this->assertEqualsWithDelta(98.870566, $path[32][1], 1e-4);
    }

    public function test_calculate_jakarta_to_bali(): void
    {
        $result = FlightDistanceService::calculate(
            ['lat' => -6.12557, 'lng' => 106.655998],
            ['lat' => -8.748409, 'lng' => 115.167123],
        );

        $this->assertEqualsWithDelta(982, $result['distance_km'], 5);
        $this->assertEqualsWithDelta($result['distance_km'] / 1.852, $result['distance_nm'], 0.1);
        $this->assertEqualsWithDelta($result['distance_km'] / 1.609344, $result['distance_mi'], 0.1);
        $this->assertSame('E', $result['compass']);
        $this->assertGreaterThan(90, $result['bearing_deg']);
        $this->assertSame(104, $result['estimated_minutes']);
        $this->assertCount(65, $result['path']);
    }
}
