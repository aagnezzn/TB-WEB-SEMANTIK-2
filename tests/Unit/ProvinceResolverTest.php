<?php

namespace Tests\Unit;

use App\Services\ProvinceResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProvinceResolverTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function provinceProvider(): array
    {
        return [
            'nama lengkap dengan kata provinsi' => ['bandara di provinsi jawa timur', 'ID-JI', true],
            'singkatan' => ['daftar bandara di sumut', 'ID-SU', false],
            'ejaan sumatra' => ['bandara sumatra barat', 'ID-SB', false],
            'kepulauan riau lebih panjang dari riau' => ['bandara di kepulauan riau', 'ID-KR', false],
            'bahasa inggris' => ['airports in east java province', 'ID-JI', true],
            'jogja' => ['bandara di jogja', 'ID-YO', false],
            'negara bagian malaysia' => ['bandara di negara bagian sabah', 'MY-12', true],
        ];
    }

    #[DataProvider('provinceProvider')]
    public function test_extracts_province(string $message, string $code, bool $explicit): void
    {
        $province = (new ProvinceResolver)->extract($message);

        $this->assertSame($code, $province['code']);
        $this->assertSame($explicit, $province['explicit']);
    }

    public function test_papua_also_covers_legacy_code(): void
    {
        $province = (new ProvinceResolver)->extract('bandara di provinsi papua');

        $this->assertSame(['ID-PA', 'ID-PP'], $province['codes']);
    }

    public function test_papua_pegunungan_is_not_papua(): void
    {
        $this->assertSame('ID-PE', (new ProvinceResolver)->extract('bandara papua pegunungan')['code']);
    }

    public function test_message_without_province_returns_null(): void
    {
        $this->assertNull((new ProvinceResolver)->extract('profil bandara kualanamu'));
    }

    public function test_name_for_region_code(): void
    {
        $resolver = new ProvinceResolver;

        $this->assertSame('Jawa Timur', $resolver->nameFor('ID-JI'));
        $this->assertSame('Papua', $resolver->nameFor('id-pp'));
        $this->assertNull($resolver->nameFor('TH-10'));
    }
}
