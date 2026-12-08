<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;

/**
 * Kemampuan chatbot untuk pertanyaan jarak, lama terbang, perkiraan jam tiba,
 * waktu lokal, dan selisih zona waktu antar-bandara. Perhitungan memakai
 * FlightDistanceService (great-circle) dan AirportLocalTimeService (zona waktu).
 */
class ChatbotTravelService
{
    /**
     * Nama kota/tempat populer => kode IATA bandara utamanya (urutan = prioritas).
     *
     * @var array<string, list<string>>
     */
    private const CITY_AIRPORTS = [
        'jakarta' => ['CGK'], 'tangerang' => ['CGK'], 'cengkareng' => ['CGK'], 'soetta' => ['CGK'], 'soekarno hatta' => ['CGK'],
        'halim' => ['HLP'],
        'bali' => ['DPS'], 'denpasar' => ['DPS'], 'ngurah rai' => ['DPS'],
        'medan' => ['KNO'], 'surabaya' => ['SUB'], 'bandung' => ['BDO'], 'semarang' => ['SRG'],
        'yogyakarta' => ['YIA', 'JOG'], 'jogja' => ['YIA', 'JOG'], 'jogjakarta' => ['YIA', 'JOG'], 'yogya' => ['YIA', 'JOG'],
        'solo' => ['SOC'], 'surakarta' => ['SOC'], 'malang' => ['MLG'],
        'makassar' => ['UPG'], 'balikpapan' => ['BPN'], 'samarinda' => ['AAP'], 'banjarmasin' => ['BDJ'],
        'pontianak' => ['PNK'], 'palangkaraya' => ['PKY'], 'palangka raya' => ['PKY'], 'tarakan' => ['TRK'],
        'manado' => ['MDC'], 'palu' => ['PLW'], 'kendari' => ['KDI'], 'gorontalo' => ['GTO'],
        'lombok' => ['LOP'], 'mataram' => ['LOP'], 'kupang' => ['KOE'], 'labuan bajo' => ['LBJ'],
        'ambon' => ['AMQ'], 'ternate' => ['TTE'], 'jayapura' => ['DJJ'], 'sorong' => ['SOQ'], 'timika' => ['TIM'],
        'merauke' => ['MKQ'], 'biak' => ['BIK'], 'manokwari' => ['MKW'],
        'padang' => ['PDG'], 'pekanbaru' => ['PKU'], 'palembang' => ['PLM'], 'batam' => ['BTH'],
        'banda aceh' => ['BTJ'], 'aceh' => ['BTJ'], 'jambi' => ['DJB'], 'bengkulu' => ['BKS'],
        'lampung' => ['TKG'], 'bandar lampung' => ['TKG'], 'pangkalpinang' => ['PGK'], 'pangkal pinang' => ['PGK'],
        'tanjung pinang' => ['TNJ'], 'tanjungpinang' => ['TNJ'],
        'singapura' => ['SIN'], 'singapore' => ['SIN'],
        'kuala lumpur' => ['KUL'], 'kl' => ['KUL'], 'penang' => ['PEN'], 'langkawi' => ['LGK'],
        'kota kinabalu' => ['BKI'], 'kuching' => ['KCH'], 'johor bahru' => ['JHB'], 'johor' => ['JHB'],
        'bangkok' => ['BKK'], 'phuket' => ['HKT'], 'chiang mai' => ['CNX'], 'krabi' => ['KBV'], 'hat yai' => ['HDY'],
        'manila' => ['MNL'], 'cebu' => ['CEB'], 'davao' => ['DVO'], 'clark' => ['CRK'], 'iloilo' => ['ILO'],
        'hanoi' => ['HAN'], 'ha noi' => ['HAN'], 'ho chi minh' => ['SGN'], 'saigon' => ['SGN'], 'hcmc' => ['SGN'],
        'da nang' => ['DAD'], 'danang' => ['DAD'], 'nha trang' => ['CXR'], 'phu quoc' => ['PQC'],
        'phnom penh' => ['PNH'], 'siem reap' => ['SAI', 'REP'], 'vientiane' => ['VTE'], 'luang prabang' => ['LPQ'],
        'yangon' => ['RGN'], 'rangoon' => ['RGN'], 'mandalay' => ['MDL'],
        'brunei' => ['BWN'], 'bandar seri begawan' => ['BWN'], 'dili' => ['DIL'],
    ];

    /** Kata yang dibuang sebelum mencocokkan nama tempat. */
    private const STOPWORDS = [
        'bandara', 'bandar', 'udara', 'airport', 'airports', 'kota', 'kabupaten', 'the', 'int', 'internasional', 'international',
        'berapa', 'brp', 'km', 'kilometer', 'jauh', 'jarak', 'jaraknya', 'ya', 'dong', 'sih', 'nih', 'itu', 'sekarang', 'saat', 'ini',
        'lama', 'jam', 'menit', 'terbang', 'naik', 'pesawat', 'by', 'plane', 'flight', 'is', 'it', 'now', 'right', 'tolong',
        'please', 'di', 'in', 'at', 'of', 'for', 'waktu', 'zona', 'lokal', 'setempat', 'time', 'zone', 'timezone', 'what',
        'local', 'current', 'pukul', 'apa', 'yang', 'adalah', 'matahari', 'terbit', 'terbenam', 'sunrise', 'sunset', 'kapan',
        'when', 'does', 'do', 'how', 'far', 'long', 'distance', 'durasi', 'tempuh', 'penerbangan', 'perjalanan', 'selisih',
        'beda', 'perbedaan', 'difference', 'dan', 'and', 'antara', 'between', 'dengan', 'sama', 'ke', 'to', 'dari', 'from',
        'kak', 'min', 'bang', 'gan', 'mau', 'tau', 'tahu', 'know', 'tell', 'me', 'saya', 'aku', 'kamu', 'kalau', 'jika',
        'take', 'takes', 'there', 'are', 'how',
    ];

    private const ORIGIN_MARKERS = ['dari', 'from', 'antara', 'between'];

    private const DESTINATION_MARKERS = ['ke', 'to', 'menuju', 'tiba', 'sampai', 'mendarat', 'arrive', 'arriving', 'arrives', 'land', 'landing', 'hingga'];

    private const BOUNDARY_WORDS = [
        'kalau', 'jika', 'bila', 'if', 'when', 'berangkat', 'depart', 'departing', 'departs', 'leaving', 'leave', 'berapa',
        'jam', 'pukul', 'dan', 'and', 'dengan', 'naik', 'pakai', 'by', 'sekarang', 'now', 'besok', 'tomorrow', 'lusa',
    ];

    private const ARRIVAL_KEYWORDS = ['tiba', 'sampai', 'mendarat', 'landing', 'arrive', 'arrival', 'arriving', 'land', 'berangkat', 'depart', 'departing', 'leaving'];

    private const ZONE_DIFFERENCE_KEYWORDS = ['selisih waktu', 'beda waktu', 'perbedaan waktu', 'selisih jam', 'beda jam', 'time difference', 'time zone difference'];

    private const DISTANCE_KEYWORDS = [
        'jarak', 'jauh', 'jauhnya', 'berapa km', 'km', 'kilometer', 'distance', 'how far', 'berapa lama', 'lama terbang', 'lama penerbangan',
        'lama perjalanan', 'waktu tempuh', 'durasi', 'flight time', 'how long', 'berapa jam',
    ];

    private const LOCAL_TIME_KEYWORDS = [
        'jam berapa', 'pukul berapa', 'waktu di', 'waktu sekarang', 'waktu lokal', 'waktu setempat', 'zona waktu',
        'timezone', 'time zone', 'what time', 'local time', 'current time', 'matahari terbit', 'matahari terbenam',
        'sunrise', 'sunset',
    ];

    public function __construct(
        private FlightDistanceService $flightDistance,
        private AirportLocalTimeService $localTime,
        private ChatbotNlpService $nlp,
    ) {}

    /**
     * Balasan untuk pertanyaan jarak/waktu, atau null bila pesan bukan pertanyaan semacam itu.
     */
    public function reply(string $message, ?DateTimeImmutable $now = null): ?string
    {
        $now ??= new DateTimeImmutable;
        $lower = mb_strtolower($message);
        $clock = $this->extractClockTime($lower);
        $text = $this->nlp->normalize($clock !== null ? str_replace($clock['match'], ' ', $lower) : $lower);

        // Kata kunci dicek pada teks asli juga, karena normalisasi slang mengubah mis. "km" menjadi "kamu".
        $haystack = $text.' '.$lower;
        $route = $this->extractRoute($text) ?? $this->extractRoute($text, pairMode: true);
        $departNow = $this->containsAny($haystack, ['sekarang', 'now', 'saat ini', 'right now']);

        if ($route !== null && $this->containsAny($haystack, self::ARRIVAL_KEYWORDS) && ($clock !== null || $departNow)) {
            return $this->arrivalReply($route[0], $route[1], $clock, $this->dayOffset($haystack), $now);
        }

        if ($route !== null && $this->containsAny($haystack, self::ZONE_DIFFERENCE_KEYWORDS)) {
            return $this->zoneDifferenceReply($route[0], $route[1]);
        }

        if ($route !== null && $this->containsAny($haystack, self::DISTANCE_KEYWORDS)) {
            return $this->distanceReply($route[0], $route[1]);
        }

        if ($this->containsAny($haystack, self::LOCAL_TIME_KEYWORDS) && ! $this->containsAny($haystack, ['tiba', 'sampai', 'arrive', 'berangkat', 'depart'])) {
            $airport = $this->resolveFlexible(explode(' ', $text));

            if ($airport !== null) {
                return $this->localTimeReply($airport, $now);
            }
        }

        return null;
    }

    /**
     * Jam keberangkatan dalam pesan ("jam 8", "pukul 20.30", "8 malam", "7:45 pm").
     *
     * @return array{hour: int, minute: int, match: string}|null
     */
    public function extractClockTime(string $lower): ?array
    {
        $patterns = [
            '/\b(?:jam|jm|pukul|pkl|at)\s*(\d{1,2})(?:[.:](\d{2}))?\s*(pagi|siang|sore|petang|malam|am|pm)?(?![\p{L}\d])/u',
            '/\b(\d{1,2})[.:](\d{2})\s*(pagi|siang|sore|petang|malam|am|pm)?(?![\p{L}\d])/u',
            '/\b(\d{1,2})()\s*(am|pm|pagi|siang|sore|petang|malam)(?![\p{L}])/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $lower, $matches) !== 1) {
                continue;
            }

            $hour = (int) $matches[1];
            $minute = isset($matches[2]) && $matches[2] !== '' ? (int) $matches[2] : 0;
            $hour = $this->applyMeridiem($hour, $matches[3] ?? '');

            if ($hour > 23 || $minute > 59) {
                continue;
            }

            return ['hour' => $hour, 'minute' => $minute, 'match' => $matches[0]];
        }

        return null;
    }

    /**
     * Bandara asal dan tujuan dari pesan yang sudah dinormalisasi. Dalam pairMode,
     * "X dan Y" / "X and Y" / "X vs Y" juga dibaca sebagai pasangan bandara.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null
     */
    public function extractRoute(string $text, bool $pairMode = false): ?array
    {
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $hasBetween = $pairMode || array_intersect($words, ['antara', 'between']) !== [];
        $destinationMarkers = $hasBetween ? [...self::DESTINATION_MARKERS, 'dan', 'and', 'dengan', 'sama', 'vs', 'versus'] : self::DESTINATION_MARKERS;
        $boundaries = [...self::ORIGIN_MARKERS, ...$destinationMarkers, ...self::BOUNDARY_WORDS];

        $origins = [];
        $destinations = [];

        foreach ($words as $index => $word) {
            if (in_array($word, self::ORIGIN_MARKERS, true)) {
                $origins[] = $this->phraseAfter($words, $index + 1, $boundaries);
            } elseif (in_array($word, $destinationMarkers, true)) {
                $start = $index + 1;
                while (isset($words[$start]) && in_array($words[$start], ['di', 'in', 'at', 'ke', 'on'], true)) {
                    $start++;
                }
                $destinations[] = $this->phraseAfter($words, $start, $boundaries);

                // Tanpa penanda asal ("jakarta ke bali"): ambil kata sebelum penanda tujuan.
                if ($origins === []) {
                    $before = [];
                    for ($i = $index - 1; $i >= 0 && count($before) < 4 && ! in_array($words[$i], $boundaries, true); $i--) {
                        array_unshift($before, $words[$i]);
                    }
                    $origins[] = $before;
                }
            }
        }

        $origin = $this->firstResolved($origins);
        $destination = $this->firstResolved($destinations);

        if ($origin === null || $destination === null || $origin['id'] === $destination['id']) {
            return null;
        }

        return [$origin, $destination];
    }

    /**
     * Mencocokkan teks bebas ke satu bandara: kode IATA/ICAO, kota populer, alias, lalu nama/kota.
     *
     * @return array<string, mixed>|null
     */
    public function resolveAirport(string $phrase): ?array
    {
        $words = array_values(array_filter(
            preg_split('/\s+/', mb_strtolower(trim($phrase)), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            fn (string $word): bool => ! in_array($word, self::STOPWORDS, true)
        ));
        $phrase = implode(' ', $words);

        if ($phrase === '') {
            return null;
        }

        if (isset(self::CITY_AIRPORTS[$phrase])) {
            foreach (self::CITY_AIRPORTS[$phrase] as $iata) {
                if (($airport = $this->findByCode($iata)) !== null) {
                    // Tampilkan kota yang disebut pengguna (mis. "Jayapura"), bukan kota administratif bandara ("Sentani").
                    $airport['display_city'] = in_array($phrase, ['kl', 'hcmc', 'dki'], true) ? strtoupper($phrase) : mb_convert_case($phrase, MB_CASE_TITLE);

                    return $airport;
                }
            }
        }

        if (preg_match('/^[a-z]{3}$|^[a-z0-9]{4}$/', $phrase) === 1 && ($airport = $this->findByCode($phrase)) !== null) {
            return $airport;
        }

        $alias = $this->nlp->extractAirportEntity($phrase);
        if ($alias !== null && ! empty($alias['iata']) && ($airport = $this->findByCode($alias['iata'])) !== null) {
            return $airport;
        }

        if (mb_strlen($phrase) < 4) {
            return null;
        }

        $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($phrase, '/').'(?![\p{L}\p{N}])/u';
        $candidates = array_filter(
            $this->flightDistance->airports(),
            fn (array $airport): bool => preg_match($pattern, mb_strtolower($airport['name'].' '.($airport['municipality'] ?? ''))) === 1
        );

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (array $a, array $b): int => [$this->typeRank($a), empty($a['iata'])] <=> [$this->typeRank($b), empty($b['iata'])]);

        return $candidates[0];
    }

    /**
     * @param  list<string>  $words
     * @return array<string, mixed>|null
     */
    private function resolveFlexible(array $words): ?array
    {
        $words = array_slice(array_values($words), 0, 12);
        $count = count($words);

        for ($length = min(4, $count); $length >= 1; $length--) {
            for ($start = 0; $start + $length <= $count; $start++) {
                $airport = $this->resolveAirport(implode(' ', array_slice($words, $start, $length)));

                if ($airport !== null) {
                    return $airport;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<list<string>>  $phrases
     * @return array<string, mixed>|null
     */
    private function firstResolved(array $phrases): ?array
    {
        foreach ($phrases as $words) {
            if ($words !== [] && ($airport = $this->resolveFlexible($words)) !== null) {
                return $airport;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $words
     * @param  list<string>  $boundaries
     * @return list<string>
     */
    private function phraseAfter(array $words, int $start, array $boundaries): array
    {
        $phrase = [];

        for ($i = $start; isset($words[$i]) && count($phrase) < 5 && ! in_array($words[$i], $boundaries, true); $i++) {
            $phrase[] = $words[$i];
        }

        return $phrase;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByCode(string $code): ?array
    {
        $code = strtoupper($code);

        foreach ($this->flightDistance->airports() as $airport) {
            if (strtoupper((string) $airport['iata']) === $code || strtoupper((string) $airport['icao']) === $code) {
                return $airport;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $airport
     */
    private function typeRank(array $airport): int
    {
        return match ($airport['type'] ?? null) {
            'large_airport' => 0,
            'medium_airport' => 1,
            'small_airport' => 2,
            default => 3,
        };
    }

    private function applyMeridiem(int $hour, string $meridiem): int
    {
        return match ($meridiem) {
            'am', 'pagi' => $hour === 12 ? 0 : $hour,
            'pm', 'sore', 'petang' => $hour < 12 ? $hour + 12 : $hour,
            'siang' => $hour <= 5 ? $hour + 12 : $hour,
            'malam' => $hour === 12 ? 0 : ($hour >= 6 && $hour < 12 ? $hour + 12 : $hour),
            default => $hour,
        };
    }

    private function dayOffset(string $text): int
    {
        return match (true) {
            $this->containsAny($text, ['lusa', 'day after tomorrow']) => 2,
            $this->containsAny($text, ['besok', 'tomorrow']) => 1,
            default => 0,
        };
    }

    /**
     * @param  list<string>  $keywords
     */
    private function containsAny(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (preg_match('/(?<![\p{L}])'.preg_quote($keyword, '/').'(?![\p{L}])/u', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------
    // Balasan
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     */
    private function distanceReply(array $from, array $to): string
    {
        $isEn = $this->isEnglish();
        $result = FlightDistanceService::calculate($from, $to);
        $compass = ($isEn
            ? ['N' => 'North', 'NE' => 'Northeast', 'E' => 'East', 'SE' => 'Southeast', 'S' => 'South', 'SW' => 'Southwest', 'W' => 'West', 'NW' => 'Northwest']
            : ['N' => 'Utara', 'NE' => 'Timur Laut', 'E' => 'Timur', 'SE' => 'Tenggara', 'S' => 'Selatan', 'SW' => 'Barat Daya', 'W' => 'Barat', 'NW' => 'Barat Laut']
        )[$result['compass']] ?? $result['compass'];

        $reply = ($isEn ? 'DISTANCE ' : 'JARAK ').$this->code($from).' → '.$this->code($to)."\n\n";
        $reply .= $this->label($from).' → '.$this->label($to)."\n\n";
        $reply .= ($isEn ? '• Great-circle distance: ' : '• Jarak garis lurus (great-circle): ')
            .$this->number($result['distance_km']).' km ('.$this->number($result['distance_nm']).' NM)'."\n";
        $reply .= ($isEn ? '• Initial heading: ' : '• Arah terbang: ').round($result['bearing_deg']).'° '.$compass."\n";
        $reply .= ($isEn ? '• Estimated flight time: ± ' : '• Perkiraan lama terbang: ± ').$this->duration($result['estimated_minutes'])."\n";

        if (($zoneLine = $this->zoneDifferenceLine($from, $to)) !== null) {
            $reply .= '• '.$zoneLine."\n";
        }

        $reply .= $isEn
            ? "\nFlight time is estimated at 800 km/h cruise plus 30 minutes for taxi, climb and descent. Open the Distance Calculator menu to see the route on the map and the most recent real flight."
            : "\nLama terbang diperkirakan dari kecepatan jelajah 800 km/jam ditambah 30 menit untuk taksi, menanjak, dan mendarat. Buka menu Kalkulator Jarak untuk melihat rutenya di peta dan durasi penerbangan asli terakhir.";

        return $reply;
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @param  array{hour: int, minute: int, match: string}|null  $clock
     */
    private function arrivalReply(array $from, array $to, ?array $clock, int $dayOffset, DateTimeImmutable $now): string
    {
        $isEn = $this->isEnglish();

        if ($from['timezone'] === null || $to['timezone'] === null) {
            return $this->distanceReply($from, $to);
        }

        $minutes = FlightDistanceService::calculate($from, $to)['estimated_minutes'];
        $originZone = new DateTimeZone($from['timezone']);
        $depart = $now->setTimezone($originZone);

        if ($clock !== null) {
            $depart = $depart->modify("+{$dayOffset} day")->setTime($clock['hour'], $clock['minute']);
        }

        $arrive = $depart->modify("+{$minutes} minutes")->setTimezone(new DateTimeZone($to['timezone']));
        $dayShift = (int) round((strtotime($arrive->format('Y-m-d')) - strtotime($depart->format('Y-m-d'))) / 86400);

        $reply = ($isEn ? 'ARRIVAL TIME ' : 'PERKIRAAN JAM TIBA ').$this->code($from).' → '.$this->code($to)."\n\n";
        $reply .= ($isEn ? '• Depart: ' : '• Berangkat: ').$depart->format('H:i').' '.$from['tz_abbr']
            .' ('.$this->dateLabel($depart).') '.($isEn ? 'from ' : 'dari ').$this->label($from)."\n";
        $reply .= ($isEn ? '• Flight time: ± ' : '• Lama terbang: ± ').$this->duration($minutes)."\n";
        $reply .= ($isEn ? '• Arrive: ' : '• Tiba: ').$arrive->format('H:i').' '.$to['tz_abbr']
            .' ('.$this->dateLabel($arrive).')'.($dayShift !== 0 ? ' ['.($dayShift > 0 ? '+' : '').$dayShift.($isEn ? ' day]' : ' hari]') : '')
            .' '.($isEn ? 'at ' : 'di ').$this->label($to)."\n";

        if ($from['utc_offset_minutes'] !== $to['utc_offset_minutes']) {
            $originClock = $arrive->setTimezone($originZone)->format('H:i').' '.$from['tz_abbr'];
            $reply .= $isEn
                ? '• At that moment it is '.$originClock.' in '.$this->city($from).".\n"
                : '• Saat itu di '.$this->city($from).' pukul '.$originClock.".\n";
        }

        $reply .= $isEn
            ? "\nThis is an estimate from the flight distance; airline schedules, layovers and delays are not included. Try the Arrival Time Planner in the Distance Calculator menu to change the departure time."
            : "\nIni perkiraan dari jarak terbang; belum termasuk jadwal maskapai, transit, atau keterlambatan. Coba juga Perencana Waktu Tiba di menu Kalkulator Jarak untuk mengubah jam berangkat.";

        return $reply;
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     */
    private function zoneDifferenceReply(array $from, array $to): string
    {
        $isEn = $this->isEnglish();
        $line = $this->zoneDifferenceLine($from, $to)
            ?? ($isEn ? 'The time zone of one of these airports is not known.' : 'Zona waktu salah satu bandara belum diketahui.');

        $reply = ($isEn ? 'TIME DIFFERENCE ' : 'SELISIH WAKTU ').mb_strtoupper($this->city($from).' – '.$this->city($to))."\n\n";
        $reply .= '• '.$this->city($from).': '.($from['tz_abbr'] ?? '-').' ('.($from['timezone'] ?? '-').")\n";
        $reply .= '• '.$this->city($to).': '.($to['tz_abbr'] ?? '-').' ('.($to['timezone'] ?? '-').")\n\n";

        return $reply.$line;
    }

    /**
     * @param  array<string, mixed>  $airport
     */
    private function localTimeReply(array $airport, DateTimeImmutable $now): string
    {
        $isEn = $this->isEnglish();
        $info = $this->localTime->describe([
            'iso_region' => $airport['region'],
            'iso_country' => $airport['country'],
            'latitude_deg' => $airport['lat'],
            'longitude_deg' => $airport['lng'],
        ], $now);

        if ($info === null) {
            return $isEn
                ? 'Sorry, the time zone of '.$this->label($airport).' is not known yet.'
                : 'Maaf, zona waktu '.$this->label($airport).' belum diketahui.';
        }

        $local = $now->setTimezone(new DateTimeZone($info['timezone']));

        $reply = ($isEn ? 'LOCAL TIME IN ' : 'WAKTU LOKAL DI ').mb_strtoupper($this->city($airport))."\n\n";
        $reply .= $isEn
            ? 'It is now '.$local->format('H:i').' '.$info['abbreviation'].', '.$this->dateLabel($local).".\n\n"
            : 'Sekarang pukul '.$local->format('H:i').' '.$info['abbreviation'].', '.$this->dateLabel($local).".\n\n";
        $reply .= ($isEn ? '• Airport: ' : '• Bandara: ').$this->label($airport)."\n";
        $reply .= ($isEn ? '• Time zone: ' : '• Zona waktu: ').$info['timezone'].' ('.$info['utc_offset'].")\n";

        if ($info['sunrise'] !== null) {
            $reply .= ($isEn ? '• Sunrise / sunset today: ' : '• Matahari terbit / terbenam hari ini: ')
                .$info['sunrise'].' / '.$info['sunset'].' '.$info['abbreviation']."\n";
            $reply .= '• '.($info['is_daytime'] ? ($isEn ? 'It is daytime there.' : 'Di sana sedang siang hari.') : ($isEn ? 'It is nighttime there.' : 'Di sana sedang malam hari.'))."\n";
        }

        return $reply.($isEn
            ? "\nCalculated from the airport's region code and coordinates in the AeroFind dataset."
            : "\nDihitung dari kode wilayah dan koordinat bandara pada dataset AeroFind.");
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     */
    private function zoneDifferenceLine(array $from, array $to): ?string
    {
        if ($from['utc_offset_minutes'] === null || $to['utc_offset_minutes'] === null) {
            return null;
        }

        $isEn = $this->isEnglish();
        $difference = $to['utc_offset_minutes'] - $from['utc_offset_minutes'];

        if ($difference === 0) {
            return $isEn
                ? $this->city($from).' and '.$this->city($to).' share the same time zone ('.$from['tz_abbr'].').'
                : $this->city($from).' dan '.$this->city($to).' berada di zona waktu yang sama ('.$from['tz_abbr'].').';
        }

        $amount = $this->duration(abs($difference));

        return $isEn
            ? $this->city($to).' ('.$to['tz_abbr'].') is '.$amount.($difference > 0 ? ' ahead of ' : ' behind ').$this->city($from).' ('.$from['tz_abbr'].').'
            : 'Waktu '.$this->city($to).' ('.$to['tz_abbr'].') '.$amount.($difference > 0 ? ' lebih cepat dari ' : ' lebih lambat dari ').$this->city($from).' ('.$from['tz_abbr'].').';
    }

    // ------------------------------------------------------------------
    // Format
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $airport
     */
    private function code(array $airport): string
    {
        return (string) ($airport['iata'] ?: $airport['icao'] ?: $airport['id']);
    }

    /**
     * @param  array<string, mixed>  $airport
     */
    private function city(array $airport): string
    {
        return (string) ($airport['display_city'] ?? null ?: $airport['municipality'] ?: $airport['name']);
    }

    /**
     * @param  array<string, mixed>  $airport
     */
    private function label(array $airport): string
    {
        return $airport['name'].' ('.$this->code($airport).', '.$this->city($airport).')';
    }

    private function duration(int $minutes): string
    {
        $isEn = $this->isEnglish();
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        $parts = [];

        if ($hours > 0) {
            $parts[] = $hours.($isEn ? ' h' : ' jam');
        }
        if ($rest > 0 || $hours === 0) {
            $parts[] = $rest.($isEn ? ' min' : ' menit');
        }

        return implode(' ', $parts);
    }

    private function number(float $value): string
    {
        return $this->isEnglish() ? number_format($value, 0, '.', ',') : number_format($value, 0, ',', '.');
    }

    private function dateLabel(DateTimeImmutable $date): string
    {
        return Carbon::instance($date)->locale(app()->getLocale())->translatedFormat('l, j F Y');
    }

    private function isEnglish(): bool
    {
        return app()->getLocale() === 'en';
    }
}
