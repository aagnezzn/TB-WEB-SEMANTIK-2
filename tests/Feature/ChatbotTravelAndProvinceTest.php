<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Menguji chatbot untuk pertanyaan provinsi, jarak, jam tiba, dan waktu lokal
 * dengan Fuseki dimatikan, sehingga data diambil dari dataset JSON.
 */
class ChatbotTravelAndProvinceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::fake(['*' => Http::response('down', 500)]);
    }

    private function ask(string $message, string $locale = 'id'): string
    {
        return $this->postJson('/chatbot/send', ['message' => $message, 'locale' => $locale])
            ->assertOk()
            ->json('reply');
    }

    public function test_lists_airports_in_explicit_province(): void
    {
        $reply = $this->ask('Bandara apa saja di provinsi Jawa Timur?');

        $this->assertStringContainsString('BANDARA DI PROVINSI JAWA TIMUR', $reply);
        $this->assertStringContainsString('Juanda International Airport', $reply);
        $this->assertStringNotContainsString('Kualanamu', $reply);
    }

    public function test_lists_airports_in_province_abbreviation(): void
    {
        $reply = $this->ask('daftar bandara di sumut');

        $this->assertStringContainsString('SUMATERA UTARA', $reply);
        $this->assertStringContainsString('Kualanamu International Airport', $reply);
    }

    public function test_island_question_still_uses_island_flow(): void
    {
        $this->assertStringContainsString('BANDARA DI BALI', $this->ask('bandara di bali'));
    }

    public function test_answers_distance_question(): void
    {
        $reply = $this->ask('Berapa jarak Medan ke Kuala Lumpur?');

        $this->assertStringContainsString('JARAK KNO → KUL', $reply);
        $this->assertStringContainsString('km', $reply);
        $this->assertStringContainsString('1 jam lebih cepat', $reply);
    }

    public function test_answers_arrival_time_question(): void
    {
        $reply = $this->ask('Kalau berangkat jam 8 malam dari Jakarta, jam berapa tiba di Bali?');

        $this->assertStringContainsString('PERKIRAAN JAM TIBA CGK → DPS', $reply);
        $this->assertStringContainsString('Berangkat: 20:00 WIB', $reply);
        $this->assertMatchesRegularExpression('/Tiba: 22:\d{2} WITA/u', $reply);
    }

    public function test_answers_time_difference_question(): void
    {
        $reply = $this->ask('selisih waktu jakarta dan bali');

        $this->assertStringContainsString('SELISIH WAKTU JAKARTA – BALI', $reply);
        $this->assertStringContainsString('1 jam lebih cepat', $reply);
    }

    public function test_answers_local_time_in_english(): void
    {
        $reply = $this->ask('What time is it in Yangon?', 'en');

        $this->assertStringContainsString('LOCAL TIME IN YANGON', $reply);
        $this->assertStringContainsString('UTC+6:30', $reply);
    }

    public function test_existing_profile_question_is_unchanged(): void
    {
        $this->assertStringContainsString('Kualanamu International Airport', $this->ask('Berikan profil Bandara Kualanamu'));
    }
}
