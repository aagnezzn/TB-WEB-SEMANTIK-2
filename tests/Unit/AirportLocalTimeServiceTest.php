<?php

namespace Tests\Unit;

use App\Services\AirportLocalTimeService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AirportLocalTimeServiceTest extends TestCase
{
    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function timezoneProvider(): array
    {
        return [
            'jakarta wib' => [['iso_region' => 'ID-JK', 'longitude_deg' => 106.6], 'Asia/Jakarta'],
            'bali wita' => [['iso_region' => 'ID-BA', 'longitude_deg' => 115.2], 'Asia/Makassar'],
            'papua wit' => [['iso_region' => 'ID-PP', 'longitude_deg' => 140.5], 'Asia/Jayapura'],
            'maluku utara wit' => [['iso_region' => 'ID-MU', 'longitude_deg' => 127.4], 'Asia/Jayapura'],
            'indonesia tanpa provinsi dari bujur' => [['iso_region' => 'ID-XX', 'longitude_deg' => 119.5], 'Asia/Makassar'],
            'myanmar' => [['iso_region' => 'MM-06', 'longitude_deg' => 96.1], 'Asia/Yangon'],
            'sabah tetap malaysia' => [['iso_region' => 'MY-12', 'longitude_deg' => 116.0], 'Asia/Kuala_Lumpur'],
            'nama negara dari fuseki' => [['iso_country' => 'Filipina', 'longitude_deg' => 121.0], 'Asia/Manila'],
            'kode negara saja' => [['iso_country' => 'SG'], 'Asia/Singapore'],
        ];
    }

    /**
     * @param  array<string, mixed>  $airport
     */
    #[DataProvider('timezoneProvider')]
    public function test_resolves_timezone(array $airport, string $expected): void
    {
        $this->assertSame($expected, (new AirportLocalTimeService)->timezoneFor($airport));
    }

    public function test_unknown_country_has_no_timezone(): void
    {
        $service = new AirportLocalTimeService;

        $this->assertNull($service->timezoneFor(['iso_region' => 'ZZ-01']));
        $this->assertNull($service->describe(['iso_region' => 'ZZ-01']));
    }

    public function test_describes_local_time_and_sun_for_soekarno_hatta(): void
    {
        $airport = ['iso_region' => 'ID-BT', 'latitude_deg' => -6.1256, 'longitude_deg' => 106.6558];
        $now = new DateTimeImmutable('2026-12-08 03:30:00 UTC');

        $result = (new AirportLocalTimeService)->describe($airport, $now);

        $this->assertSame('Asia/Jakarta', $result['timezone']);
        $this->assertSame('WIB', $result['abbreviation']);
        $this->assertSame('UTC+7', $result['utc_offset']);
        $this->assertSame(420, $result['utc_offset_minutes']);
        $this->assertSame('10:30', $result['local_time']);
        $this->assertSame('2026-12-08', $result['local_date']);
        $this->assertMatchesRegularExpression('/^05:\d{2}$/', $result['sunrise']);
        $this->assertMatchesRegularExpression('/^1[78]:\d{2}$/', $result['sunset']);
        $this->assertMatchesRegularExpression('/^12:\d{2}$/', $result['day_length']);
        $this->assertTrue($result['is_daytime']);
    }

    public function test_half_hour_offset_and_nighttime_for_yangon(): void
    {
        $airport = ['iso_region' => 'MM-06', 'latitude_deg' => 16.9073, 'longitude_deg' => 96.1332];
        $now = new DateTimeImmutable('2026-12-08 16:00:00 UTC');

        $result = (new AirportLocalTimeService)->describe($airport, $now);

        $this->assertSame('UTC+6:30', $result['abbreviation']);
        $this->assertSame('22:30', $result['local_time']);
        $this->assertFalse($result['is_daytime']);
    }

    public function test_zone_info_has_no_clock_fields(): void
    {
        $zone = (new AirportLocalTimeService)->zoneInfo(['iso_region' => 'ID-PP']);

        $this->assertSame(
            ['timezone' => 'Asia/Jayapura', 'abbreviation' => 'WIT', 'utc_offset' => 'UTC+9', 'utc_offset_minutes' => 540],
            $zone
        );
    }

    public function test_without_coordinates_skips_sun_times(): void
    {
        $result = (new AirportLocalTimeService)->describe(['iso_region' => 'TH-10']);

        $this->assertSame('Asia/Bangkok', $result['timezone']);
        $this->assertNull($result['sunrise']);
        $this->assertNull($result['is_daytime']);
    }
}
