<?php

namespace Tests\Unit;

use App\Services\ChatbotTravelService;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fuseki dipalsukan mati, sehingga data bandara diambil dari dataset JSON.
 */
class ChatbotTravelServiceTest extends TestCase
{
    private ChatbotTravelService $travel;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::fake(['*' => Http::response('down', 500)]);
        app()->setLocale('id');
        $this->travel = app(ChatbotTravelService::class);
    }

    /**
     * @return array<string, array{0: string, 1: ?int, 2: int}>
     */
    public static function clockProvider(): array
    {
        return [
            'jam angka' => ['berangkat jam 8', 8, 0],
            'pukul dengan titik' => ['pukul 20.30', 20, 30],
            'jam malam' => ['jam 8 malam', 20, 0],
            'jam siang' => ['jam 1 siang', 13, 0],
            'jam 12 malam' => ['jam 12 malam', 0, 0],
            'pm inggris' => ['at 7:45 pm', 19, 45],
            'am tanpa menit' => ['leaving 6am', 6, 0],
            'tanpa jam' => ['berapa jam terbang', null, 0],
        ];
    }

    #[DataProvider('clockProvider')]
    public function test_extracts_departure_clock(string $text, ?int $hour, int $minute): void
    {
        $clock = $this->travel->extractClockTime($text);

        if ($hour === null) {
            $this->assertNull($clock);

            return;
        }

        $this->assertSame($hour, $clock['hour']);
        $this->assertSame($minute, $clock['minute']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function airportProvider(): array
    {
        return [
            'kota populer' => ['jakarta', 'CGK'],
            'kode iata' => ['dps', 'DPS'],
            'kode icao' => ['wimm', 'KNO'],
            'alias kota luar negeri' => ['kuala lumpur', 'KUL'],
            'nama bandara' => ['juanda', 'SUB'],
            'kata pengisi dibuang' => ['bandara changi', 'SIN'],
        ];
    }

    #[DataProvider('airportProvider')]
    public function test_resolves_airport(string $phrase, string $iata): void
    {
        $this->assertSame($iata, $this->travel->resolveAirport($phrase)['iata']);
    }

    public function test_extracts_route_in_several_phrasings(): void
    {
        foreach ([
            'jarak medan ke kuala lumpur' => ['KNO', 'KUL'],
            'dari cgk menuju dps berapa jauh' => ['CGK', 'DPS'],
            'jarak antara surabaya dan makassar' => ['SUB', 'UPG'],
            'how long does it take to fly from kul to bkk' => ['KUL', 'BKK'],
        ] as $text => [$from, $to]) {
            $route = $this->travel->extractRoute($text);

            $this->assertSame([$from, $to], [$route[0]['iata'], $route[1]['iata']], $text);
        }
    }

    public function test_route_to_same_airport_is_ignored(): void
    {
        $this->assertNull($this->travel->extractRoute('jarak jakarta ke cgk'));
    }

    public function test_arrival_crosses_midnight_and_time_zones(): void
    {
        $reply = $this->travel->reply(
            'berangkat dari jayapura jam 22.30 sampai di medan jam berapa?',
            new DateTimeImmutable('2026-12-08 03:00:00 UTC')
        );

        $this->assertStringContainsString('PERKIRAAN JAM TIBA DJJ → KNO', $reply);
        $this->assertStringContainsString('Berangkat: 22:30 WIT', $reply);
        $this->assertMatchesRegularExpression('/Tiba: 0\d:\d{2} WIB .*\[\+1 hari\]/u', $reply);
    }

    public function test_local_time_reply_uses_requested_city(): void
    {
        $reply = $this->travel->reply('jam berapa sekarang di jayapura', new DateTimeImmutable('2026-12-08 03:00:00 UTC'));

        $this->assertStringContainsString('WAKTU LOKAL DI JAYAPURA', $reply);
        $this->assertStringContainsString('Sekarang pukul 12:00 WIT', $reply);
        $this->assertStringContainsString('Asia/Jayapura (UTC+9)', $reply);
    }

    public function test_unrelated_message_returns_null(): void
    {
        $this->assertNull($this->travel->reply('profil bandara kualanamu'));
        $this->assertNull($this->travel->reply('bandara terdekat dari medan'));
        $this->assertNull($this->travel->reply('berapa jumlah bandara di indonesia'));
    }
}
