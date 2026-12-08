<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $airport['name'] ?? __('messages.show_page_title') }} - AeroSearch</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/icon.svg') }}">
    
    <!-- Open Graph Protocol (Meta Tags Media Sosial / Web Semantik) -->
    @include('layouts.og', [
        'ogTitle' => ($airport['name'] ?? 'Airport Details') . ' - AeroSearch',
        'ogDescription' => 'Complete information on ' . ($airport['name'] ?? '') . ' in ' . ($airport['municipality'] ?? '-') . ', ' . ($airport['iso_country'] ?? '-') . '. ICAO Code: ' . ($airport['ident'] ?? '-') . '.',
        'ogType' => 'place',
        'ogImage' => $semantic['thumbnail'] ?? null,
    ])

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap');
        body { font-family: 'Inter', sans-serif; }
        body::before {
    content: "";
    position: fixed;
    inset: 0;
    z-index: -1;
    pointer-events: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='80' height='80' viewBox='0 0 80 80'%3E%3Cg fill='none' stroke='%237FA8D6' stroke-width='1.4'%3E%3Cellipse cx='40' cy='20' rx='9' ry='18'/%3E%3Cellipse cx='40' cy='60' rx='9' ry='18'/%3E%3Cellipse cx='20' cy='40' rx='18' ry='9'/%3E%3Cellipse cx='60' cy='40' rx='18' ry='9'/%3E%3C/g%3E%3Cg fill='%23E0A93B'%3E%3Ccircle cx='40' cy='40' r='3'/%3E%3Ccircle cx='0' cy='0' r='2'/%3E%3Ccircle cx='80' cy='0' r='2'/%3E%3Ccircle cx='0' cy='80' r='2'/%3E%3Ccircle cx='80' cy='80' r='2'/%3E%3C/g%3E%3C/svg%3E");
    background-size: 80px 80px;
    opacity: 0.35;
    /* pola jelas di atas, memudar ke bawah supaya teks tetap nyaman dibaca */
    -webkit-mask-image: linear-gradient(to bottom, #000 0%, rgba(0,0,0,.25) 100%);
    mask-image: linear-gradient(to bottom, #000 0%, rgba(0,0,0,.25) 100%);
}
    </style>
</head>
<body class="bg-gradient-to-b from-[#FFF7D6] via-[#FFF2B2]/60 to-[#A8C6E7]/40 min-h-screen flex flex-col relative text-slate-800">

    <!-- Navbar -->
    @include('layouts.navbar')

    <!-- Main Detail Content dengan Anotasi RDFa (schema.org/Airport) -->
    @php
        $isScheduled = in_array($airport['scheduled_service'] ?? null, ['yes', '1', 1, true], true);
        $icaoCode = $airport['icao_code'] ?? $airport['ident'] ?? null;
        $iataCode = $airport['iata_code'] ?? null;
        $hasCoordinates = is_numeric($airport['latitude_deg'] ?? null) && is_numeric($airport['longitude_deg'] ?? null);
        $elevationFt = is_numeric($airport['elevation_ft'] ?? null) ? (int) $airport['elevation_ft'] : null;
        $websiteUrl = $airport['home_link'] ?? $airport['website'] ?? null;
        $contact = $airport['phone'] ?? $airport['contact'] ?? null;
        $hasAbout = !empty($semantic) && (!empty($semantic['abstract']) || !empty($semantic['operator']) || !empty($semantic['opened']));
    @endphp

    <main class="w-full max-w-5xl mx-auto px-4 py-10 md:py-14 grow" vocab="http://schema.org/" typeof="Airport">

        <!-- Tombol Kembali -->
        <a href="{{ url()->previous() }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-[#7FA8D6] transition mb-4">
            <span>&larr;</span>
            <span>{{ __('messages.show_btn_back') }}</span>
        </a>

        <!-- Header Bandara -->
        <section class="bg-white/80 backdrop-blur-md rounded-3xl border-2 border-white shadow-xl overflow-hidden">
            <div class="flex flex-col md:flex-row">
                <div class="p-6 md:p-8 flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <span class="text-xs font-bold uppercase tracking-wider px-3 py-1 bg-[#A8C6E7]/30 text-[#5f8fc4] rounded-full inline-flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                            </svg>
                            <span property="description">{{ \Illuminate\Support\Str::headline($airport['type'] ?? 'Airport') }}</span>
                        </span>

                        @if(isset($airport['scheduled_service']))
                        <span class="text-xs font-semibold px-3 py-1 rounded-full inline-flex items-center gap-1.5 {{ $isScheduled ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}" title="{{ __('messages.show_scheduled_service') }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $isScheduled ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                            {{ $isScheduled ? __('messages.show_scheduled_yes') : __('messages.show_scheduled_no') }}
                        </span>
                        @endif
                    </div>

                    <h1 class="text-2xl md:text-3xl font-bold text-slate-800 leading-tight" property="name">
                        {{ $airport['name'] ?? 'Airport Name Not Available' }}
                    </h1>

                    <p class="mt-2 text-slate-600 flex items-center gap-1.5" property="location" typeof="Place">
                        <svg class="w-4 h-4 text-rose-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        <span property="address" typeof="PostalAddress"><span property="addressLocality">{{ $airport['municipality'] ?? '-' }}</span>, <span property="addressCountry">{{ $airport['iso_country'] ?? '-' }}</span></span>
                    </p>

                    <!-- Kode Bandara -->
                    <div class="mt-5 flex flex-wrap gap-3">
                        <div class="bg-slate-800 text-white rounded-2xl px-4 py-2">
                            <p class="text-[10px] font-semibold uppercase tracking-widest text-slate-300">ICAO</p>
                            <p class="text-xl font-bold font-mono tracking-wider" property="icaoCode">{{ $icaoCode ?: '-' }}</p>
                        </div>
                        <div class="bg-[#7FA8D6] text-white rounded-2xl px-4 py-2">
                            <p class="text-[10px] font-semibold uppercase tracking-widest text-white/80">IATA</p>
                            <p class="text-xl font-bold font-mono tracking-wider" property="iataCode">{{ $iataCode ?: '-' }}</p>
                        </div>
                    </div>
                </div>

                @if(!empty($semantic['thumbnail']))
                @php
                    // Banyak gambar DBpedia berupa logo: tampilkan utuh, jangan dipotong.
                    $isLogo = preg_match('/logo|\.svg|\.png/i', urldecode($semantic['thumbnail'])) === 1;
                @endphp
                <div class="md:w-80 shrink-0 h-48 md:h-auto md:min-h-56 {{ $isLogo ? 'bg-white flex items-center justify-center p-6 border-t md:border-t-0 md:border-l border-slate-100' : 'bg-slate-100' }}">
                    <img src="{{ $semantic['thumbnail'] }}" alt="{{ $airport['name'] ?? '' }}" class="{{ $isLogo ? 'max-h-36 max-w-full object-contain' : 'w-full h-full object-cover' }}" loading="lazy" property="image" onerror="this.parentElement.remove()">
                </div>
                @endif
            </div>
        </section>

        <!-- Konten: Informasi (kiri) & Waktu Lokal (kanan) -->
        <div class="mt-6 grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

            <div class="lg:col-span-2 space-y-6">
                <!-- Informasi Bandara -->
                <section class="bg-white/80 backdrop-blur-md p-6 rounded-3xl border-2 border-white shadow-xl">
                    <h2 class="text-lg font-bold text-slate-800 mb-3">{{ __('messages.show_section_info') }}</h2>

                    <dl class="divide-y divide-slate-200/70">
                        <!-- Koordinat (RDFa GeoCoordinates) -->
                        <div class="py-3 grid grid-cols-3 gap-3" property="geo" typeof="GeoCoordinates">
                            <dt class="text-sm text-slate-500">{{ __('messages.show_label_coordinates') }}</dt>
                            <dd class="col-span-2 text-sm font-semibold text-slate-700">
                                @if($hasCoordinates)
                                    <span class="font-mono"><span property="latitude">{{ $airport['latitude_deg'] }}</span>, <span property="longitude">{{ $airport['longitude_deg'] }}</span></span>
                                    <a href="https://www.openstreetmap.org/?mlat={{ $airport['latitude_deg'] }}&mlon={{ $airport['longitude_deg'] }}#map=13/{{ $airport['latitude_deg'] }}/{{ $airport['longitude_deg'] }}" target="_blank" rel="noopener noreferrer" class="ml-2 text-xs font-semibold text-[#7FA8D6] hover:underline">{{ __('messages.show_btn_view_map') }} &rarr;</a>
                                @else
                                    -
                                @endif
                            </dd>
                        </div>

                        <!-- Ketinggian -->
                        <div class="py-3 grid grid-cols-3 gap-3">
                            <dt class="text-sm text-slate-500">{{ __('messages.show_label_elevation') }}</dt>
                            <dd class="col-span-2 text-sm font-semibold text-slate-700">
                                @if($elevationFt !== null)
                                    {{ number_format($elevationFt) }} ft <span class="text-slate-400 font-normal">({{ number_format($elevationFt * 0.3048) }} m)</span>
                                @else
                                    -
                                @endif
                            </dd>
                        </div>

                        @if(!empty($airport['island']))
                        <div class="py-3 grid grid-cols-3 gap-3">
                            <dt class="text-sm text-slate-500">{{ __('messages.show_label_island') }}</dt>
                            <dd class="col-span-2 text-sm font-semibold text-slate-700">{{ $airport['island'] }}</dd>
                        </div>
                        @endif

                        <!-- Benua / Wilayah -->
                        <div class="py-3 grid grid-cols-3 gap-3">
                            <dt class="text-sm text-slate-500">{{ __('messages.show_label_region') }}</dt>
                            <dd class="col-span-2 text-sm font-semibold text-slate-700">{{ $airport['continent'] ?? '-' }}@if(!empty($airport['iso_region'])) <span class="text-slate-400 font-normal">&middot; {{ $airport['iso_region'] }}</span>@endif</dd>
                        </div>

                        <!-- Situs Web Resmi (RDFa url) -->
                        @if(!empty($websiteUrl))
                        <div class="py-3 grid grid-cols-3 gap-3">
                            <dt class="text-sm text-slate-500">{{ __('messages.show_label_website') }}</dt>
                            <dd class="col-span-2 text-sm">
                                <a property="url" href="{{ $websiteUrl }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#7FA8D6] hover:underline">{{ __('messages.show_btn_visit_website') }} &rarr;</a>
                            </dd>
                        </div>
                        @endif

                        <!-- Referensi Wikipedia -->
                        @if(!empty($airport['wikipedia_link']))
                        <div class="py-3 grid grid-cols-3 gap-3">
                            <dt class="text-sm text-slate-500">{{ __('messages.show_label_wikipedia') }}</dt>
                            <dd class="col-span-2 text-sm">
                                <a href="{{ $airport['wikipedia_link'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-[#7FA8D6] hover:underline">{{ __('messages.show_btn_open_article') }} &rarr;</a>
                            </dd>
                        </div>
                        @endif

                        <!-- Kontak / Telepon (RDFa telephone) -->
                        @if(!empty($contact))
                        <div class="py-3 grid grid-cols-3 gap-3">
                            <dt class="text-sm text-slate-500">{{ __('messages.show_label_contact') }}</dt>
                            <dd class="col-span-2 text-sm font-semibold text-slate-700" property="telephone">{{ $contact }}</dd>
                        </div>
                        @endif
                    </dl>
                </section>

                <!-- Tentang Bandara (DBpedia) -->
                @if($hasAbout)
                <section class="bg-white/80 backdrop-blur-md p-6 rounded-3xl border-2 border-white shadow-xl">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h2 class="text-lg font-bold text-slate-800">{{ __('messages.show_section_about') }}</h2>
                        <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">DBpedia</span>
                    </div>

                    @if(!empty($semantic['operator']) || !empty($semantic['opened']))
                    <div class="flex flex-wrap gap-2 mb-3">
                        @if(!empty($semantic['operator']))
                            <span class="text-xs bg-slate-100 text-slate-600 px-3 py-1 rounded-full"><span class="font-semibold">{{ __('messages.show_label_operator') }}:</span> {{ $semantic['operator'] }}</span>
                        @endif
                        @if(!empty($semantic['opened']))
                            <span class="text-xs bg-slate-100 text-slate-600 px-3 py-1 rounded-full"><span class="font-semibold">{{ __('messages.show_label_opened') }}:</span> {{ $semantic['opened'] }}</span>
                        @endif
                    </div>
                    @endif

                    @if(!empty($semantic['abstract']))
                        <p class="text-sm text-slate-600 leading-relaxed" property="description">{{ \Illuminate\Support\Str::limit($semantic['abstract'], 700) }}</p>
                    @endif

                    @if(!empty($semantic['dbpedia']))
                        <a href="{{ $semantic['dbpedia'] }}" property="sameAs" target="_blank" rel="noopener noreferrer" class="text-xs font-semibold text-[#7FA8D6] hover:underline mt-3 inline-block break-all">{{ $semantic['dbpedia'] }}</a>
                    @endif
                </section>
                @endif
            </div>

            <!-- Waktu Lokal, Matahari Terbit & Terbenam -->
            @if(!empty($localTime))
            <aside id="local-time" class="bg-white/80 backdrop-blur-md p-6 rounded-3xl border-2 border-white shadow-xl lg:sticky lg:top-6">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-lg font-bold text-slate-800">{{ __('messages.time_title') }}</h2>
                    @if($localTime['is_daytime'] !== null)
                    <span id="local-time-phase" class="text-xs font-semibold px-2.5 py-1 rounded-full {{ $localTime['is_daytime'] ? 'bg-amber-100 text-amber-700' : 'bg-indigo-100 text-indigo-700' }}">
                        {{ $localTime['is_daytime'] ? __('messages.time_daytime') : __('messages.time_nighttime') }}
                    </span>
                    @endif
                </div>

                <div class="mt-4 text-center">
                    <p class="flex items-baseline justify-center gap-2">
                        <span id="local-time-clock" class="text-4xl font-bold text-slate-800 tabular-nums tracking-tight">{{ $localTime['local_time'] }}</span>
                        <span class="text-sm font-bold text-[#7FA8D6]">{{ $localTime['abbreviation'] }}</span>
                    </p>
                    <p id="local-time-date" class="text-sm text-slate-600 mt-1">{{ \Illuminate\Support\Carbon::parse($localTime['local_date'])->locale(app()->getLocale())->translatedFormat('l, j F Y') }}</p>
                    <p id="local-time-diff" class="text-xs font-semibold text-[#5f8fc4] mt-2"></p>
                </div>

                @if($localTime['sunrise'] !== null)
                <div class="grid grid-cols-3 gap-2 mt-5">
                    <div class="bg-amber-50 border border-amber-100 rounded-2xl py-2.5 text-center">
                        <p class="text-[11px] text-slate-500 leading-tight">{{ __('messages.time_sunrise') }}</p>
                        <p class="text-base font-bold text-amber-600 tabular-nums mt-0.5">{{ $localTime['sunrise'] }}</p>
                    </div>
                    <div class="bg-orange-50 border border-orange-100 rounded-2xl py-2.5 text-center">
                        <p class="text-[11px] text-slate-500 leading-tight">{{ __('messages.time_sunset') }}</p>
                        <p class="text-base font-bold text-orange-600 tabular-nums mt-0.5">{{ $localTime['sunset'] }}</p>
                    </div>
                    <div class="bg-sky-50 border border-sky-100 rounded-2xl py-2.5 text-center">
                        <p class="text-[11px] text-slate-500 leading-tight">{{ __('messages.time_day_length') }}</p>
                        <p class="text-base font-bold text-sky-600 tabular-nums mt-0.5">{{ $localTime['day_length'] }}</p>
                    </div>
                </div>
                <p id="local-time-countdown" class="text-xs text-slate-500 text-center mt-3"></p>
                @endif

                <div class="mt-4 pt-3 border-t border-slate-200/70">
                    <p class="text-xs text-slate-500">{{ __('messages.time_timezone') }}: <span class="font-semibold text-slate-700">{{ $localTime['timezone'] }} ({{ $localTime['utc_offset'] }})</span></p>
                    <p class="text-[11px] text-slate-400 mt-1 leading-snug">{{ __('messages.time_note') }}</p>
                </div>
            </aside>
            @endif
        </div>

        <!-- Operasi Real-time: cuaca METAR + pesawat di sekitar bandara -->
        @php
            $liveIcao = strtoupper((string) ($airport['icao_code'] ?? $airport['ident'] ?? ''));
            $liveEnabled = preg_match('/^[A-Z0-9]{3,8}$/', $liveIcao) === 1
                && is_numeric($airport['latitude_deg'] ?? null)
                && is_numeric($airport['longitude_deg'] ?? null);
        @endphp

        @if($liveEnabled)
        <section id="live-ops" class="mt-6 bg-white/80 backdrop-blur-md p-6 md:p-8 rounded-3xl border-2 border-white shadow-xl">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <div class="flex items-center gap-3">
                    <h2 class="text-xl font-bold text-slate-800">{{ __('messages.live_title') }}</h2>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 bg-emerald-100 px-2.5 py-1 rounded-full">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                        </span>
                        LIVE
                    </span>
                </div>
                <p id="live-updated" class="text-xs text-slate-500">{{ __('messages.live_loading') }}</p>
            </div>

            <!-- Cuaca bandara -->
            <h3 class="text-sm font-semibold text-slate-500 mb-2">{{ __('messages.live_weather') }}</h3>
            <div id="live-weather" class="mb-6">
                <p class="text-sm text-slate-400">{{ __('messages.live_loading') }}</p>
            </div>

            <!-- Lalu lintas pesawat -->
            <h3 class="text-sm font-semibold text-slate-500 mb-2">{{ __('messages.live_traffic') }}</h3>
            <div id="live-counts" class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4"></div>

            <div id="live-map" class="rounded-2xl overflow-hidden border border-white/80" style="height: 340px; z-index: 0;"></div>

            <ul id="live-aircraft" class="mt-4 divide-y divide-slate-100 text-sm"></ul>
        </section>
        @endif
    </main>

    <!-- Footer -->
    @include('layouts.footer')

    @if(!empty($localTime))
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const TIME = @json($localTime);
        const LOCALE = @json(app()->getLocale() === 'id' ? 'id-ID' : 'en-GB');
        const t = {
            same: @json(__('messages.time_same_as_you')),
            ahead: @json(__('messages.time_ahead')),
            behind: @json(__('messages.time_behind')),
            hour: @json(__('messages.time_hour_unit')),
            minute: @json(__('messages.time_minute_unit')),
            sunsetIn: @json(__('messages.time_sunset_in')),
            sunriseIn: @json(__('messages.time_sunrise_in')),
            day: @json(__('messages.time_daytime')),
            night: @json(__('messages.time_nighttime'))
        };

        const clockBox = document.getElementById('local-time-clock');
        const dateBox = document.getElementById('local-time-date');
        const diffBox = document.getElementById('local-time-diff');
        const countdownBox = document.getElementById('local-time-countdown');
        const phaseBox = document.getElementById('local-time-phase');

        const timeFormat = new Intl.DateTimeFormat(LOCALE, { timeZone: TIME.timezone, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
        const dateFormat = new Intl.DateTimeFormat(LOCALE, { timeZone: TIME.timezone, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

        function duration(totalMinutes) {
            const hours = Math.floor(totalMinutes / 60);
            const minutes = totalMinutes % 60;
            const parts = [];
            if (hours > 0) parts.push(hours + ' ' + t.hour);
            if (minutes > 0 || hours === 0) parts.push(minutes + ' ' + t.minute);
            return parts.join(' ');
        }

        // Selisih zona waktu bandara terhadap zona waktu perangkat pengunjung
        const visitorOffset = -new Date().getTimezoneOffset();
        const diff = TIME.utc_offset_minutes - visitorOffset;
        diffBox.textContent = diff === 0
            ? t.same
            : (diff > 0 ? t.ahead : t.behind).replace(':diff', duration(Math.abs(diff)));

        function tick() {
            const now = new Date();
            clockBox.textContent = timeFormat.format(now).replace(/\./g, ':');
            dateBox.textContent = dateFormat.format(now);

            if (TIME.sunrise_ts === null || !countdownBox) return;

            const nowTs = Math.floor(now.getTime() / 1000);
            const isDay = nowTs >= TIME.sunrise_ts && nowTs < TIME.sunset_ts;
            const nextSunrise = nowTs < TIME.sunrise_ts ? TIME.sunrise_ts : TIME.sunrise_ts + 86400;
            const target = isDay ? TIME.sunset_ts : nextSunrise;
            const minutesLeft = Math.max(0, Math.ceil((target - nowTs) / 60));

            countdownBox.textContent = (isDay ? t.sunsetIn : t.sunriseIn).replace(':diff', duration(minutesLeft));

            if (phaseBox) {
                phaseBox.textContent = isDay ? t.day : t.night;
                phaseBox.className = 'text-xs font-semibold px-2.5 py-1 rounded-full ' +
                    (isDay ? 'bg-amber-100 text-amber-700' : 'bg-indigo-100 text-indigo-700');
            }
        }

        tick();
        setInterval(tick, 1000);
    });
    </script>
    @endif

    @if($liveEnabled)
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const LIVE_URL = @json(route('airports.live', ['icao' => $liveIcao]));
        const AIRPORT = { lat: @json((float) $airport['latitude_deg']), lng: @json((float) $airport['longitude_deg']), name: @json($airport['name'] ?? '') };
        const REFRESH_MS = 30000;

        const t = {
            updated: @json(__('messages.live_updated')),
            unavailable: @json(__('messages.live_weather_unavailable')),
            trafficUnavailable: @json(__('messages.live_traffic_unavailable')),
            noAircraft: @json(__('messages.live_no_aircraft')),
            wind: @json(__('messages.live_wind')),
            calm: @json(__('messages.live_calm')),
            visibility: @json(__('messages.live_visibility')),
            clouds: @json(__('messages.live_clouds')),
            clear: @json(__('messages.live_clear')),
            temperature: @json(__('messages.live_temperature')),
            pressure: @json(__('messages.live_pressure')),
            observed: @json(__('messages.live_observed')),
            rawMetar: @json(__('messages.live_raw_metar')),
            ground: @json(__('messages.live_ground')),
            arriving: @json(__('messages.live_arriving')),
            departing: @json(__('messages.live_departing')),
            overflight: @json(__('messages.live_overflight')),
            total: @json(__('messages.live_total')),
            altitude: @json(__('messages.live_altitude')),
            note: @json(__('messages.live_traffic_note')),
            cat: {
                VFR: @json(__('messages.live_cat_vfr')),
                MVFR: @json(__('messages.live_cat_mvfr')),
                IFR: @json(__('messages.live_cat_ifr')),
                LIFR: @json(__('messages.live_cat_lifr'))
            }
        };

        const CAT_COLORS = { VFR: '#16a34a', MVFR: '#2563eb', IFR: '#dc2626', LIFR: '#9333ea' };
        const PHASE_COLORS = { ground: '#64748b', arriving: '#f59e0b', departing: '#0ea5e9', overflight: '#7FA8D6' };
        const COVER = { FEW: 'Few', SCT: 'Scattered', BKN: 'Broken', OVC: 'Overcast', CLR: 'Clear', SKC: 'Clear', NSC: 'Clear', CAVOK: 'CAVOK', VV: 'Vertical vis.' };

        const weatherBox = document.getElementById('live-weather');
        const countsBox = document.getElementById('live-counts');
        const listBox = document.getElementById('live-aircraft');
        const noteBox = document.getElementById('live-traffic-note');
        const updatedBox = document.getElementById('live-updated');

        // ---- Peta pesawat ----
        const map = L.map('live-map', { scrollWheelZoom: false }).setView([AIRPORT.lat, AIRPORT.lng], 9);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors', maxZoom: 18
        }).addTo(map);

        L.marker([AIRPORT.lat, AIRPORT.lng]).addTo(map).bindPopup(AIRPORT.name);
        L.circle([AIRPORT.lat, AIRPORT.lng], { radius: 40000, color: '#7FA8D6', weight: 1, fill: false, dashArray: '4 6' }).addTo(map);

        const planeLayer = L.layerGroup().addTo(map);

        function planeIcon(plane) {
            const color = PHASE_COLORS[plane.phase] || PHASE_COLORS.overflight;
            // Pesawat menghadap ke atas (utara) lalu diputar sesuai arah terbang
            return L.divIcon({
                className: '',
                iconSize: [26, 26],
                iconAnchor: [13, 13],
                html: '<svg width="26" height="26" viewBox="0 0 24 24" style="transform: rotate(' + (plane.heading || 0) + 'deg); filter: drop-shadow(0 1px 2px rgba(0,0,0,.45))">' +
                    '<path fill="' + color + '" stroke="#fff" stroke-width="1" d="M12 2c.8 0 1.4.9 1.4 2v5.2l8.1 4.8v2.2l-8.1-2.3v4.6l2.1 1.6V22L12 20.8 8.5 22v-1.9l2.1-1.6v-4.6L2.5 16.2V14l8.1-4.8V4c0-1.1.6-2 1.4-2z"/></svg>'
            });
        }

        // ---- Utilitas tampilan ----
        function el(tag, className, text) {
            const node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function tile(label, value, sub) {
            const box = el('div', 'bg-white/60 border border-white/80 rounded-2xl p-3');
            box.appendChild(el('p', 'text-xs text-slate-500', label));
            box.appendChild(el('p', 'text-lg font-bold text-slate-800 mt-0.5', value));
            if (sub) box.appendChild(el('p', 'text-xs text-slate-400 mt-0.5', sub));
            return box;
        }

        function formatCardinal(deg) {
            const names = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
            return names[Math.round(deg / 45) % 8];
        }

        function renderWeather(weather) {
            weatherBox.innerHTML = '';

            if (!weather) {
                weatherBox.appendChild(el('p', 'text-sm text-slate-400', t.unavailable));
                return;
            }

            const category = weather.flight_category;
            const grid = el('div', 'grid grid-cols-2 md:grid-cols-4 gap-3');

            const catBox = el('div', 'rounded-2xl p-3 text-white');
            catBox.style.backgroundColor = CAT_COLORS[category] || '#64748b';
            catBox.appendChild(el('p', 'text-xs opacity-90', 'Flight category'));
            catBox.appendChild(el('p', 'text-lg font-bold mt-0.5', category || '-'));
            catBox.appendChild(el('p', 'text-xs opacity-90 mt-0.5', t.cat[category] || ''));
            grid.appendChild(catBox);

            const windText = weather.wind_speed_kt === null || weather.wind_speed_kt === 0
                ? t.calm
                : (weather.wind_direction !== null ? formatCardinal(weather.wind_direction) + ' ' + weather.wind_direction + '\u00b0 ' : '') +
                  weather.wind_speed_kt + ' kt';
            const windSub = weather.wind_speed_kt
                ? '\u2248 ' + Math.round(weather.wind_speed_kt * 1.852) + ' km/j' + (weather.wind_gust_kt ? ' \u2022 gust ' + weather.wind_gust_kt + ' kt' : '')
                : '';
            grid.appendChild(tile(t.wind, windText, windSub));

            grid.appendChild(tile(
                t.visibility,
                weather.visibility_km === null ? '-' : (weather.visibility_is_min ? '\u2265 ' : '') + weather.visibility_km + ' km'
            ));

            grid.appendChild(tile(
                t.temperature,
                weather.temperature_c === null ? '-' : weather.temperature_c + '\u00b0C',
                weather.dewpoint_c === null ? '' : 'Dew point ' + weather.dewpoint_c + '\u00b0C'
            ));

            const cloudText = weather.clouds && weather.clouds.length
                ? weather.clouds.map(function (layer) {
                    return (COVER[layer.cover] || layer.cover) + (layer.base_ft ? ' ' + layer.base_ft.toLocaleString() + ' ft' : '');
                }).join(', ')
                : t.clear;
            const cloudBox = tile(t.clouds, cloudText, weather.ceiling_ft ? 'Ceiling ' + weather.ceiling_ft.toLocaleString() + ' ft' : '');
            cloudBox.className += ' col-span-2';
            grid.appendChild(cloudBox);

            grid.appendChild(tile(t.pressure, weather.pressure_hpa === null ? '-' : weather.pressure_hpa + ' hPa'));

            const observed = weather.observed_at
                ? new Date(weather.observed_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
                : '-';
            grid.appendChild(tile(t.observed, observed));

            weatherBox.appendChild(grid);
        }

        function renderTraffic(traffic) {
            countsBox.innerHTML = '';
            listBox.innerHTML = '';
            planeLayer.clearLayers();

            if (!traffic) {
                if (noteBox) noteBox.textContent = t.trafficUnavailable;
                return;
            }

            const counts = traffic.counts;
            [['total', t.total, '#334155'], ['arriving', t.arriving, PHASE_COLORS.arriving],
             ['departing', t.departing, PHASE_COLORS.departing], ['ground', t.ground, PHASE_COLORS.ground]]
                .forEach(function (item) {
                    const box = tile(item[1], String(counts[item[0]]));
                    box.firstChild.style.color = item[2];
                    box.firstChild.style.fontWeight = '600';
                    countsBox.appendChild(box);
                });

            traffic.aircraft.forEach(function (plane, index) {
                const label = plane.callsign + ' \u2022 ' + t[plane.phase] +
                    (plane.altitude_m !== null ? ' \u2022 ' + plane.altitude_m.toLocaleString() + ' m' : '') +
                    (plane.speed_kmh !== null ? ' \u2022 ' + plane.speed_kmh + ' km/j' : '');

                L.marker([plane.lat, plane.lng], { icon: planeIcon(plane), zIndexOffset: 500 })
                    .bindTooltip(label)
                    .addTo(planeLayer);

                if (index < 8) {
                    const row = el('li', 'py-2 flex items-center justify-between gap-3');
                    const left = el('div', 'flex items-center gap-2 min-w-0');
                    const dot = el('span', 'w-2.5 h-2.5 rounded-full shrink-0');
                    dot.style.backgroundColor = PHASE_COLORS[plane.phase];
                    left.appendChild(dot);
                    left.appendChild(el('span', 'font-semibold text-slate-700 truncate', plane.callsign));
                    left.appendChild(el('span', 'text-xs text-slate-400 truncate', plane.country || ''));

                    const right = el('span', 'text-xs text-slate-500 shrink-0',
                        t[plane.phase] + (plane.altitude_m !== null ? ' \u2022 ' + plane.altitude_m.toLocaleString() + ' m' : '') +
                        ' \u2022 ' + plane.distance_km + ' km');

                    row.appendChild(left);
                    row.appendChild(right);
                    listBox.appendChild(row);
                }
            });
        }

        async function refresh() {
            try {
                const response = await fetch(LIVE_URL, { headers: { 'Accept': 'application/json' } });
                if (!response.ok) throw new Error('HTTP ' + response.status);

                const data = await response.json();

                renderWeather(data.weather);
                renderTraffic(data.traffic);
                updatedBox.textContent = t.updated + ' ' +
                    new Date(data.updated_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            } catch (error) {
                updatedBox.textContent = t.unavailable;
            }
        }

        refresh();
        setInterval(function () {
            if (!document.hidden) refresh();
        }, REFRESH_MS);

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) refresh();
        });
    });
    </script>
    @endif

</body>
</html>