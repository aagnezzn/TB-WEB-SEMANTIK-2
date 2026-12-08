<?php

namespace App\Services;

/**
 * Mengenali nama provinsi Indonesia dan negara bagian Malaysia dari teks, lalu
 * memetakannya ke kode ISO 3166-2 yang dipakai af:regionCode / iso_region bandara.
 */
class ProvinceResolver
{
    /**
     * Kode wilayah => [nama resmi, alias tambahan (huruf kecil, tanpa tanda baca)].
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    private const PROVINCES = [
        // Indonesia
        'ID-AC' => ['Aceh', ['aceh', 'nanggroe aceh darussalam', 'nad']],
        'ID-SU' => ['Sumatera Utara', ['sumatera utara', 'sumatra utara', 'sumut', 'north sumatra', 'north sumatera']],
        'ID-SB' => ['Sumatera Barat', ['sumatera barat', 'sumatra barat', 'sumbar', 'west sumatra', 'west sumatera']],
        'ID-RI' => ['Riau', ['riau']],
        'ID-KR' => ['Kepulauan Riau', ['kepulauan riau', 'kepri', 'riau islands']],
        'ID-JA' => ['Jambi', ['jambi']],
        'ID-SS' => ['Sumatera Selatan', ['sumatera selatan', 'sumatra selatan', 'sumsel', 'south sumatra', 'south sumatera']],
        'ID-BB' => ['Kepulauan Bangka Belitung', ['bangka belitung', 'kepulauan bangka belitung', 'babel']],
        'ID-BE' => ['Bengkulu', ['bengkulu']],
        'ID-LA' => ['Lampung', ['lampung']],
        'ID-JK' => ['DKI Jakarta', ['dki jakarta', 'dki']],
        'ID-BT' => ['Banten', ['banten']],
        'ID-JB' => ['Jawa Barat', ['jawa barat', 'jabar', 'west java']],
        'ID-JT' => ['Jawa Tengah', ['jawa tengah', 'jateng', 'central java']],
        'ID-YO' => ['DI Yogyakarta', ['di yogyakarta', 'daerah istimewa yogyakarta', 'diy', 'yogyakarta', 'jogja', 'jogjakarta', 'yogya']],
        'ID-JI' => ['Jawa Timur', ['jawa timur', 'jatim', 'east java']],
        'ID-BA' => ['Bali', ['bali']],
        'ID-NB' => ['Nusa Tenggara Barat', ['nusa tenggara barat', 'ntb', 'west nusa tenggara']],
        'ID-NT' => ['Nusa Tenggara Timur', ['nusa tenggara timur', 'ntt', 'east nusa tenggara']],
        'ID-KB' => ['Kalimantan Barat', ['kalimantan barat', 'kalbar', 'west kalimantan']],
        'ID-KT' => ['Kalimantan Tengah', ['kalimantan tengah', 'kalteng', 'central kalimantan']],
        'ID-KS' => ['Kalimantan Selatan', ['kalimantan selatan', 'kalsel', 'south kalimantan']],
        'ID-KI' => ['Kalimantan Timur', ['kalimantan timur', 'kaltim', 'east kalimantan']],
        'ID-KU' => ['Kalimantan Utara', ['kalimantan utara', 'kaltara', 'north kalimantan']],
        'ID-SA' => ['Sulawesi Utara', ['sulawesi utara', 'sulut', 'north sulawesi']],
        'ID-GO' => ['Gorontalo', ['gorontalo']],
        'ID-ST' => ['Sulawesi Tengah', ['sulawesi tengah', 'sulteng', 'central sulawesi']],
        'ID-SR' => ['Sulawesi Barat', ['sulawesi barat', 'sulbar', 'west sulawesi']],
        'ID-SN' => ['Sulawesi Selatan', ['sulawesi selatan', 'sulsel', 'south sulawesi']],
        'ID-SG' => ['Sulawesi Tenggara', ['sulawesi tenggara', 'sultra', 'southeast sulawesi']],
        'ID-MA' => ['Maluku', ['maluku']],
        'ID-MU' => ['Maluku Utara', ['maluku utara', 'malut', 'north maluku']],
        'ID-PB' => ['Papua Barat', ['papua barat', 'west papua']],
        'ID-PD' => ['Papua Barat Daya', ['papua barat daya', 'southwest papua']],
        'ID-PA' => ['Papua', ['papua']],
        'ID-PT' => ['Papua Tengah', ['papua tengah', 'central papua']],
        'ID-PE' => ['Papua Pegunungan', ['papua pegunungan', 'highland papua']],
        'ID-PS' => ['Papua Selatan', ['papua selatan', 'south papua']],

        // Malaysia (negeri / wilayah persekutuan)
        'MY-01' => ['Johor', ['johor']],
        'MY-02' => ['Kedah', ['kedah']],
        'MY-03' => ['Kelantan', ['kelantan']],
        'MY-04' => ['Melaka', ['melaka', 'malacca', 'malaka']],
        'MY-05' => ['Negeri Sembilan', ['negeri sembilan']],
        'MY-06' => ['Pahang', ['pahang']],
        'MY-07' => ['Pulau Pinang', ['pulau pinang', 'penang']],
        'MY-08' => ['Perak', ['perak']],
        'MY-09' => ['Perlis', ['perlis']],
        'MY-10' => ['Selangor', ['selangor']],
        'MY-11' => ['Terengganu', ['terengganu']],
        'MY-12' => ['Sabah', ['sabah']],
        'MY-13' => ['Sarawak', ['sarawak']],
        'MY-14' => ['Kuala Lumpur', ['wilayah persekutuan kuala lumpur']],
        'MY-15' => ['Labuan', ['labuan']],
        'MY-16' => ['Putrajaya', ['putrajaya']],
    ];

    /**
     * Kode tambahan yang ikut dicakup sebuah provinsi. Sebagian data lama memakai
     * ID-PP (satuan geografis Papua) untuk bandara di Provinsi Papua.
     *
     * @var array<string, list<string>>
     */
    private const EXTRA_CODES = [
        'ID-PA' => ['ID-PP'],
    ];

    /** Kata yang menandakan pengguna memang menanyakan provinsi/negara bagian. */
    private const PROVINCE_KEYWORDS = ['provinsi', 'propinsi', 'prov', 'province', 'negara bagian', 'negeri', 'state'];

    /**
     * @return array{code: string, name: string, codes: list<string>, alias: string, explicit: bool}|null
     */
    public function extract(string $normalizedMessage): ?array
    {
        $text = ' '.mb_strtolower($normalizedMessage).' ';
        $best = null;

        foreach (self::PROVINCES as $code => [$name, $aliases]) {
            foreach ($aliases as $alias) {
                $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($alias, '/').'(?![\p{L}\p{N}])/u';

                if (preg_match($pattern, $text) === 1 && ($best === null || mb_strlen($alias) > mb_strlen($best['alias']))) {
                    $best = ['code' => $code, 'name' => $name, 'alias' => $alias];
                }
            }
        }

        if ($best === null) {
            return null;
        }

        $explicit = false;
        foreach (self::PROVINCE_KEYWORDS as $keyword) {
            if (preg_match('/(?<![\p{L}])'.preg_quote($keyword, '/').'(?![\p{L}])/u', $text) === 1) {
                $explicit = true;
                break;
            }
        }

        return [
            'code' => $best['code'],
            'name' => $best['name'],
            'codes' => [$best['code'], ...(self::EXTRA_CODES[$best['code']] ?? [])],
            'alias' => $best['alias'],
            'explicit' => $explicit,
        ];
    }

    /**
     * Nama provinsi untuk sebuah kode wilayah (mis. "ID-JI" => "Jawa Timur").
     */
    public function nameFor(string $regionCode): ?string
    {
        $regionCode = strtoupper($regionCode);

        foreach (self::PROVINCES as $code => [$name]) {
            if ($code === $regionCode || in_array($regionCode, self::EXTRA_CODES[$code] ?? [], true)) {
                return $name;
            }
        }

        return null;
    }
}
