<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Menentukan zona waktu, waktu lokal, serta jam matahari terbit dan terbenam
 * sebuah bandara. Semuanya dihitung lokal dari kode wilayah dan koordinat,
 * tanpa API eksternal. Seluruh negara ASEAN tidak memakai DST, sehingga
 * selisih UTC bersifat tetap.
 */
class AirportLocalTimeService
{
    /**
     * Zona waktu per negara (selain Indonesia yang dibagi tiga).
     *
     * @var array<string, string>
     */
    private const COUNTRY_TIMEZONES = [
        'BN' => 'Asia/Brunei',
        'KH' => 'Asia/Phnom_Penh',
        'LA' => 'Asia/Vientiane',
        'MM' => 'Asia/Yangon',
        'MY' => 'Asia/Kuala_Lumpur',
        'PH' => 'Asia/Manila',
        'SG' => 'Asia/Singapore',
        'TH' => 'Asia/Bangkok',
        'TL' => 'Asia/Dili',
        'VN' => 'Asia/Ho_Chi_Minh',
    ];

    /**
     * Nama negara (seperti yang dikembalikan Fuseki) ke kode ISO.
     *
     * @var array<string, string>
     */
    private const COUNTRY_NAMES = [
        'indonesia' => 'ID',
        'malaysia' => 'MY',
        'singapore' => 'SG',
        'singapura' => 'SG',
        'thailand' => 'TH',
        'filipina' => 'PH',
        'philippines' => 'PH',
        'vietnam' => 'VN',
        'kamboja' => 'KH',
        'cambodia' => 'KH',
        'laos' => 'LA',
        'myanmar' => 'MM',
        'brunei darussalam' => 'BN',
        'brunei' => 'BN',
        'timor leste' => 'TL',
        'timor-leste' => 'TL',
    ];

    /**
     * Provinsi Indonesia (ISO 3166-2:ID) per zona waktu.
     *
     * @var array<string, list<string>>
     */
    private const INDONESIA_REGIONS = [
        'Asia/Jakarta' => ['AC', 'SU', 'SB', 'RI', 'KR', 'JA', 'SS', 'BE', 'BB', 'LA', 'BT', 'JK', 'JB', 'JT', 'YO', 'JI', 'KB', 'KT', 'JW', 'SM'],
        'Asia/Makassar' => ['BA', 'NB', 'NT', 'KS', 'KI', 'KU', 'SA', 'ST', 'SN', 'SG', 'GO', 'SR', 'NU', 'SL'],
        'Asia/Jayapura' => ['MA', 'MU', 'PA', 'PB', 'PT', 'PS', 'PE', 'PD', 'PP', 'ML'],
    ];

    /**
     * Singkatan resmi zona waktu Indonesia.
     *
     * @var array<string, string>
     */
    private const INDONESIA_ABBREVIATIONS = [
        'Asia/Jakarta' => 'WIB',
        'Asia/Makassar' => 'WITA',
        'Asia/Jayapura' => 'WIT',
    ];

    /**
     * @param  array<string, mixed>  $airport  Kunci: iso_region, iso_country, longitude_deg
     */
    public function timezoneFor(array $airport): ?string
    {
        $country = $this->countryCode($airport);

        if ($country === 'ID') {
            return $this->indonesianTimezone($airport);
        }

        return self::COUNTRY_TIMEZONES[$country] ?? null;
    }

    /**
     * Identitas zona waktu bandara (tanpa jam saat ini).
     *
     * @param  array<string, mixed>  $airport
     * @return array{timezone: string, abbreviation: string, utc_offset: string, utc_offset_minutes: int}|null
     */
    public function zoneInfo(array $airport, ?DateTimeImmutable $at = null): ?array
    {
        $timezoneName = $this->timezoneFor($airport);

        if ($timezoneName === null) {
            return null;
        }

        $offsetMinutes = intdiv(($at ?? new DateTimeImmutable)->setTimezone(new DateTimeZone($timezoneName))->getOffset(), 60);

        return [
            'timezone' => $timezoneName,
            'abbreviation' => self::INDONESIA_ABBREVIATIONS[$timezoneName] ?? $this->formatOffset($offsetMinutes),
            'utc_offset' => $this->formatOffset($offsetMinutes),
            'utc_offset_minutes' => $offsetMinutes,
        ];
    }

    /**
     * Ringkasan waktu lokal bandara untuk ditampilkan di halaman detail.
     *
     * @param  array<string, mixed>  $airport
     * @return array{timezone: string, abbreviation: string, utc_offset: string, utc_offset_minutes: int, local_time: string, local_date: string, sunrise: ?string, sunset: ?string, sunrise_ts: ?int, sunset_ts: ?int, day_length: ?string, is_daytime: ?bool}|null
     */
    public function describe(array $airport, ?DateTimeImmutable $now = null): ?array
    {
        $now ??= new DateTimeImmutable;
        $zone = $this->zoneInfo($airport, $now);

        if ($zone === null) {
            return null;
        }

        $localNow = $now->setTimezone(new DateTimeZone($zone['timezone']));

        return [
            ...$zone,
            'local_time' => $localNow->format('H:i'),
            'local_date' => $localNow->format('Y-m-d'),
            ...$this->sunTimes($airport, $localNow),
        ];
    }

    /**
     * @param  array<string, mixed>  $airport
     * @return array{sunrise: ?string, sunset: ?string, sunrise_ts: ?int, sunset_ts: ?int, day_length: ?string, is_daytime: ?bool}
     */
    private function sunTimes(array $airport, DateTimeImmutable $localNow): array
    {
        $empty = ['sunrise' => null, 'sunset' => null, 'sunrise_ts' => null, 'sunset_ts' => null, 'day_length' => null, 'is_daytime' => null];

        $latitude = $airport['latitude_deg'] ?? null;
        $longitude = $airport['longitude_deg'] ?? null;

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return $empty;
        }

        $noon = $localNow->setTime(12, 0);
        $info = date_sun_info($noon->getTimestamp(), (float) $latitude, (float) $longitude);

        if (! is_int($info['sunrise'] ?? null) || ! is_int($info['sunset'] ?? null)) {
            return $empty;
        }

        $sunrise = $info['sunrise'];
        $sunset = $info['sunset'];
        $dayMinutes = intdiv($sunset - $sunrise, 60);
        $nowTimestamp = $localNow->getTimestamp();

        return [
            'sunrise' => $localNow->setTimestamp($sunrise)->format('H:i'),
            'sunset' => $localNow->setTimestamp($sunset)->format('H:i'),
            'sunrise_ts' => $sunrise,
            'sunset_ts' => $sunset,
            'day_length' => sprintf('%d:%02d', intdiv($dayMinutes, 60), $dayMinutes % 60),
            'is_daytime' => $nowTimestamp >= $sunrise && $nowTimestamp < $sunset,
        ];
    }

    /**
     * @param  array<string, mixed>  $airport
     */
    private function indonesianTimezone(array $airport): string
    {
        $province = strtoupper(substr((string) ($airport['iso_region'] ?? ''), 3));

        foreach (self::INDONESIA_REGIONS as $timezone => $provinces) {
            if (in_array($province, $provinces, true)) {
                return $timezone;
            }
        }

        $longitude = $airport['longitude_deg'] ?? null;

        if (! is_numeric($longitude)) {
            return 'Asia/Jakarta';
        }

        return match (true) {
            $longitude < 114.5 => 'Asia/Jakarta',
            $longitude < 126.0 => 'Asia/Makassar',
            default => 'Asia/Jayapura',
        };
    }

    /**
     * Kode negara diambil dari iso_region ("ID-JK"); bila kosong, dari iso_country
     * yang bisa berupa kode ("ID") maupun nama ("Indonesia") dari Fuseki.
     *
     * @param  array<string, mixed>  $airport
     */
    private function countryCode(array $airport): ?string
    {
        $region = (string) ($airport['iso_region'] ?? '');

        if (preg_match('/^([A-Z]{2})-/i', $region, $matches) === 1) {
            return strtoupper($matches[1]);
        }

        $country = trim((string) ($airport['iso_country'] ?? ''));

        if (strlen($country) === 2) {
            return strtoupper($country);
        }

        return self::COUNTRY_NAMES[strtolower($country)] ?? null;
    }

    private function formatOffset(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '+';
        $minutes = abs($minutes);
        $remainder = $minutes % 60;

        return 'UTC'.$sign.intdiv($minutes, 60).($remainder > 0 ? sprintf(':%02d', $remainder) : '');
    }
}
