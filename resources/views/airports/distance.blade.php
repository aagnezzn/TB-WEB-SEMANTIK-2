<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>{{ __('messages.dist_page_title') }}</title>
    @include('layouts.og', ['ogTitle' => __('messages.dist_page_title'), 'ogDescription' => __('messages.dist_sub')])

    <link rel="icon" type="image/svg+xml" href="{{ asset('images/icon.svg') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])


    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap');

        body { font-family: 'Inter', sans-serif; }

        #distance-map {
            height: calc(100vh - 100px);
            min-height: 520px;
            width: 100%;
            z-index: 0;
        }

        .picker-option { transition: background .15s ease; }
        .picker-option:hover,
        .picker-option.highlighted { background: rgba(168, 198, 231, .3); }

        .route-chip { transition: all .15s ease; }
        .route-chip:hover { background: #7FA8D6; color: #fff; border-color: #7FA8D6; }

        #bearing-arrow { transition: transform .5s ease; }

        .airport-pin {
            width: 34px; height: 34px; border-radius: 9999px;
            display: flex; align-items: center; justify-content: center;
            color: #fff; font-weight: 700; font-size: 13px;
            border: 3px solid #fff; box-shadow: 0 2px 6px rgba(0,0,0,.3);
        }

        .plane-icon { width: 24px; height: 24px; filter: drop-shadow(0 1px 2px rgba(0,0,0,.35)); }

        @media (max-width: 768px) {
            #distance-map { height: 60vh; min-height: 400px; }
        }

        /* Layar lebar: panel peta menempel di bawah navbar dan setinggi layar, jadi tetap terlihat saat halaman di-scroll. */
        @media (min-width: 1024px) {
            .map-panel {
                position: sticky;
                top: 6rem;
                height: calc(100vh - 7.5rem);
                min-height: 480px;
                display: flex;
                flex-direction: column;
            }

            .map-panel #distance-map {
                flex: 1 1 auto;
                height: auto;
                min-height: 0;
            }
        }

        body::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='80' height='80' viewBox='0 0 80 80'%3E%3Cg fill='none' stroke='%237FA8D6' stroke-width='1.4'%3E%3Cellipse cx='40' cy='20' rx='9' ry='18'/%3E%3Cellipse cx='40' cy='60' rx='9' ry='18'/%3E%3Cellipse cx='20' cy='40' rx='18' ry='9'/%3E%3Cellipse cx='60' cy='40' rx='18' ry='9'/%3E%3C/g%3E%3Cg fill='%23E0A93B'%3E%3Ccircle cx='40' cy='40' r='3'/%3E%3Ccircle cx='0' cy='0' r='2'/%3E%3Ccircle cx='80' cy='0' r='2'/%3E%3Ccircle cx='0' cy='80' r='2'/%3E%3Ccircle cx='80' cy='80' r='2'/%3E%3C/g%3E%3C/svg%3E");
            background-size: 80px 80px;
            opacity: 0.35;
            -webkit-mask-image: linear-gradient(to bottom, #000 0%, rgba(0,0,0,.25) 100%);
            mask-image: linear-gradient(to bottom, #000 0%, rgba(0,0,0,.25) 100%);
        }
    </style>
</head>

<body class="min-h-screen flex flex-col bg-gradient-to-b from-[#FFF7D6] via-[#FFF2B2]/60 to-[#A8C6E7]/40 text-slate-800">

    @include('layouts.navbar')

    <main class="flex-1 w-full max-w-7xl mx-auto px-4 md:px-8 py-8">

        <div class="mb-6">
            <h1 class="text-3xl md:text-4xl font-bold text-[#7FA8D6]">{{ __('messages.dist_heading') }}</h1>
            <p class="text-slate-600 mt-2">{{ __('messages.dist_sub') }}</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[380px_1fr] gap-6 items-start">

            <!-- Panel kiri: pemilihan bandara dan hasil -->
            <section class="space-y-6">
                <div class="bg-white/80 backdrop-blur-sm rounded-2xl shadow-md p-6">

                    @foreach (['origin' => ['label' => __('messages.dist_origin'), 'color' => '#7FA8D6', 'letter' => 'A'], 'destination' => ['label' => __('messages.dist_destination'), 'color' => '#E0A93B', 'letter' => 'B']] as $role => $picker)
                        <div class="relative" data-picker="{{ $role }}">
                            <label for="{{ $role }}-search" class="flex items-center gap-2 text-sm font-semibold mb-2">
                                <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-white text-xs" style="background: {{ $picker['color'] }}">{{ $picker['letter'] }}</span>
                                {{ $picker['label'] }}
                            </label>

                            <div data-role="search-wrap">
                                <input id="{{ $role }}-search" type="text" autocomplete="off"
                                       data-role="input"
                                       placeholder="{{ __('messages.dist_search_placeholder') }}"
                                       class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm focus:outline-hidden focus:ring-2 focus:ring-[#7FA8D6]">
                                <ul data-role="results" role="listbox"
                                    class="hidden absolute z-20 left-0 right-0 mt-1 max-h-72 overflow-y-auto bg-white rounded-xl shadow-lg border border-slate-100"></ul>
                            </div>

                            <div data-role="selected" class="hidden rounded-xl border border-[#7FA8D6]/40 bg-[#A8C6E7]/15 px-4 py-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p data-role="selected-name" class="font-semibold text-slate-800 truncate"></p>
                                        <p data-role="selected-meta" class="text-xs text-slate-500 mt-0.5"></p>
                                    </div>
                                    <button type="button" data-role="clear"
                                            class="shrink-0 text-xs font-semibold text-[#7FA8D6] hover:underline">
                                        {{ __('messages.dist_change') }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        @if ($role === 'origin')
                            <div class="flex justify-center my-3">
                                <button id="swap-airports" type="button"
                                        title="{{ __('messages.dist_swap') }}" aria-label="{{ __('messages.dist_swap') }}"
                                        class="w-10 h-10 rounded-full bg-white border border-slate-200 shadow-xs text-[#7FA8D6] hover:bg-[#7FA8D6] hover:text-white transition-colors flex items-center justify-center">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" />
                                    </svg>
                                </button>
                            </div>
                        @endif
                    @endforeach

                    <div id="popular-wrap" class="hidden mt-5">
                        <p class="text-xs font-semibold text-slate-500 mb-2">{{ __('messages.dist_popular') }}</p>
                        <div id="popular-routes" class="flex flex-wrap gap-2"></div>
                    </div>
                </div>

                <div class="bg-white/80 backdrop-blur-sm rounded-2xl shadow-md p-6">
                    <h2 class="text-xl font-bold text-[#7FA8D6] mb-4">{{ __('messages.dist_result_heading') }}</h2>

                    <p id="result-status" class="text-sm text-slate-500">{{ __('messages.dist_empty') }}</p>

                    <div id="result-body" class="hidden">
                        <div class="rounded-xl bg-gradient-to-r from-[#7FA8D6] to-[#A8C6E7] text-white p-5 mb-4">
                            <p class="text-xs uppercase tracking-wide text-white/80">{{ __('messages.dist_distance') }}</p>
                            <p class="text-4xl font-bold mt-1"><span id="result-km">-</span> <span class="text-xl font-semibold">km</span></p>
                            <p id="result-route" class="text-sm text-white/90 mt-1"></p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="rounded-xl border border-slate-200 bg-white p-3">
                                <p class="text-xs text-slate-500">{{ __('messages.dist_nautical') }}</p>
                                <p class="text-lg font-bold text-slate-700"><span id="result-nm">-</span> NM</p>
                            </div>
                            <div class="rounded-xl border border-slate-200 bg-white p-3">
                                <p class="text-xs text-slate-500">{{ __('messages.dist_statute') }}</p>
                                <p class="text-lg font-bold text-slate-700"><span id="result-mi">-</span> mi</p>
                            </div>
                            <div class="col-span-2 rounded-xl border border-slate-200 bg-white p-3">
                                <p class="text-xs text-slate-500">{{ __('messages.dist_bearing') }}</p>
                                <div class="flex items-center gap-2">
                                    <svg id="bearing-arrow" xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-[#E0A93B]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M12 2l6 18-6-4-6 4 6-18z" />
                                    </svg>
                                    <p class="text-lg font-bold text-slate-700" id="result-bearing">-</p>
                                </div>
                            </div>
                            <div class="col-span-2 rounded-xl border border-slate-200 bg-white p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs text-slate-500">{{ __('messages.dist_flight_time') }}</p>
                                    <span id="time-badge" class="text-[10px] font-semibold uppercase tracking-wide px-2 py-0.5 rounded-full bg-slate-100 text-slate-500"></span>
                                </div>
                                <p class="text-lg font-bold text-slate-700" id="result-time">-</p>
                                <p id="time-source" class="text-xs text-slate-500 mt-1"></p>
                                <p id="time-secondary" class="hidden text-xs text-slate-400 mt-0.5"></p>
                            </div>
                        </div>

                        <!-- Perencana Waktu Tiba -->
                        <div id="arrival-planner" class="hidden mt-4 rounded-xl border border-slate-200 bg-white p-4">
                            <h3 class="text-sm font-bold text-slate-700">{{ __('messages.plan_title') }}</h3>
                            <p class="text-xs text-slate-500 mt-0.5">{{ __('messages.plan_subtitle') }}</p>

                            <div class="mt-3 flex flex-wrap items-end gap-2">
                                <label class="flex flex-col text-xs text-slate-500 gap-1">
                                    {{ __('messages.plan_depart_date') }}
                                    <input id="plan-date" type="date" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm text-slate-700 focus:outline-none focus:border-[#7FA8D6]">
                                </label>
                                <label class="flex flex-col text-xs text-slate-500 gap-1">
                                    <span>{{ __('messages.plan_depart_time') }} (<span id="plan-origin-abbr">-</span>)</span>
                                    <input id="plan-time" type="time" step="300" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm text-slate-700 focus:outline-none focus:border-[#7FA8D6]">
                                </label>
                                <button id="plan-now" type="button" class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-600 hover:border-[#7FA8D6] hover:text-[#7FA8D6]">{{ __('messages.plan_now') }}</button>
                            </div>

                            <div class="mt-4 grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                                <div class="rounded-xl bg-[#7FA8D6]/10 border border-[#7FA8D6]/30 p-3">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-[#5f8fc4]">{{ __('messages.plan_depart') }} · <span id="plan-origin-code">A</span></p>
                                    <p class="text-2xl font-bold text-slate-800 tabular-nums"><span id="plan-depart-time">-</span> <span id="plan-depart-abbr" class="text-xs font-semibold text-[#5f8fc4]"></span></p>
                                    <p id="plan-depart-date" class="text-xs text-slate-500"></p>
                                </div>

                                <div class="text-center px-1">
                                    <p id="plan-duration" class="text-xs font-semibold text-slate-600 whitespace-nowrap">-</p>
                                    <p class="text-slate-400 text-lg leading-none">&rarr;</p>
                                    <p id="plan-duration-kind" class="text-[10px] text-slate-400 whitespace-nowrap"></p>
                                </div>

                                <div class="rounded-xl bg-[#E0A93B]/10 border border-[#E0A93B]/30 p-3">
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-[#b9861f]">{{ __('messages.plan_arrive') }} · <span id="plan-destination-code">B</span></p>
                                    <p class="text-2xl font-bold text-slate-800 tabular-nums"><span id="plan-arrive-time">-</span> <span id="plan-arrive-abbr" class="text-xs font-semibold text-[#b9861f]"></span></p>
                                    <p class="text-xs text-slate-500"><span id="plan-arrive-date"></span> <span id="plan-day-shift" class="hidden ml-1 px-1.5 py-0.5 rounded bg-[#E0A93B]/20 text-[#b9861f] font-semibold"></span></p>
                                </div>
                            </div>

                            <p id="plan-zone-diff" class="text-xs font-semibold text-slate-600 mt-3"></p>
                            <p id="plan-origin-clock" class="text-xs text-slate-500 mt-0.5"></p>
                            <p class="text-[11px] text-slate-400 mt-2 leading-snug">{{ __('messages.plan_note') }}</p>
                        </div>

                        <div class="flex flex-wrap gap-2 mt-4">
                            <a id="origin-detail" href="#" class="px-4 py-2 rounded-full border border-slate-200 bg-white text-sm font-semibold text-slate-600 hover:border-[#7FA8D6]">A · {{ __('messages.dist_view_detail') }}</a>
                            <a id="destination-detail" href="#" class="px-4 py-2 rounded-full border border-slate-200 bg-white text-sm font-semibold text-slate-600 hover:border-[#E0A93B]">B · {{ __('messages.dist_view_detail') }}</a>
                        </div>
                    </div>

                    <p class="text-xs text-slate-500 mt-5 leading-relaxed">{{ __('messages.dist_disclaimer') }}</p>
                </div>
            </section>

            <!-- Panel kanan: peta -->
            <section class="map-panel bg-white/80 backdrop-blur-sm rounded-2xl shadow-md overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100">
                    <h2 class="font-bold text-[#7FA8D6]">{{ __('messages.dist_map_heading') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('messages.dist_map_sub') }}</p>
                </div>
                <div id="distance-map"></div>
            </section>
        </div>
    </main>

    @include('layouts.footer')


    <script>
    document.addEventListener('DOMContentLoaded', function () {

        const airportData = @json($airportData);
        const initialFrom = @json($initialFrom);
        const initialTo = @json($initialTo);

        const distanceApiUrl = @json(route('airports.distance'));
        const lastFlightApiUrl = @json(route('airports.last-flight'));
        const pageUrl = @json(route('distance.index'));
        const detailBaseUrl = @json(url('/airports'));

        const text = {
            noResults: @json(__('messages.dist_no_results')),
            empty: @json(__('messages.dist_empty')),
            calculating: @json(__('messages.dist_calculating')),
            failed: @json(__('messages.dist_failed')),
            sameAirport: @json(__('messages.dist_same_airport')),
            badgeActual: @json(__('messages.dist_badge_actual')),
            badgeEstimate: @json(__('messages.dist_badge_estimate')),
            searchingFlight: @json(__('messages.dist_searching_flight')),
            lastFlight: @json(__('messages.dist_last_flight')),
            formulaEstimate: @json(__('messages.dist_formula_estimate')),
            noFlight: @json(__('messages.dist_no_recent_flight')),
            flightUnavailable: @json(__('messages.dist_flight_unavailable')),
            noIcao: @json(__('messages.dist_no_icao')),
            hr: @json(__('messages.dist_unit_hr')),
            min: @json(__('messages.dist_unit_min')),
            compass: @json(explode(',', __('messages.dist_compass'))),
            planSameZone: @json(__('messages.plan_same_zone')),
            planAhead: @json(__('messages.plan_zone_ahead')),
            planBehind: @json(__('messages.plan_zone_behind')),
            planOriginClock: @json(__('messages.plan_origin_clock')),
            planNextDay: @json(__('messages.plan_day_shift')),
        };

        const compassCodes = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
        const popularRoutes = [['CGK', 'DPS'], ['CGK', 'SIN'], ['KNO', 'KUL'], ['SIN', 'BKK'], ['MNL', 'CGK'], ['SGN', 'HAN']];
        const numberFormat = new Intl.NumberFormat(document.documentElement.lang === 'id' ? 'id-ID' : 'en-US', { maximumFractionDigits: 1 });

        const byId = new Map(airportData.map(airport => [airport.id, airport]));
        const byIata = new Map(airportData.filter(airport => airport.iata).map(airport => [airport.iata.toUpperCase(), airport]));

        const state = { origin: null, destination: null };

        // =====================================
        // PETA
        // =====================================

        const aseanBounds = L.latLngBounds([-13, 90], [28, 142]);

        const map = L.map('distance-map', {
            center: [3, 115],
            zoom: 5,
            maxBounds: aseanBounds.pad(0.2),
            minZoom: 4,
            maxZoom: 12,
        });

        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19,
            noWrap: true,
        }).addTo(map);

        window.addEventListener('resize', () => map.invalidateSize());

        const routeLayer = L.layerGroup().addTo(map);

        function pinIcon(letter, color) {
            return L.divIcon({
                className: '',
                html: `<div class="airport-pin" style="background:${color}">${letter}</div>`,
                iconSize: [34, 34],
                iconAnchor: [17, 17],
            });
        }

        function planeIcon(bearing) {
            // Ikon pesawat menghadap utara (0°), lalu diputar sesuai arah lintasan.
            return L.divIcon({
                className: '',
                html: `<div class="plane-icon" style="transform: rotate(${bearing}deg)"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="#E0A93B" stroke="#ffffff" stroke-width="1"><path d="M12 2c.8 0 1.5.7 1.5 1.5V9l7.5 4.5V16l-7.5-2.3V19l2 1.5V22L12 21l-3.5 1v-1.5l2-1.5v-5.3L3 16v-2.5L10.5 9V3.5C10.5 2.7 11.2 2 12 2z"/></svg></div>`,
                iconSize: [24, 24],
                iconAnchor: [12, 12],
            });
        }

        function airportCode(airport) {
            return airport.iata || airport.icao || airport.id;
        }

        function popupContent(airport) {
            const wrapper = document.createElement('div');
            const name = document.createElement('strong');
            name.textContent = airport.name;
            const meta = document.createElement('div');
            meta.className = 'text-xs text-slate-500';
            meta.textContent = [airportCode(airport), airport.municipality, airport.country].filter(Boolean).join(' · ');
            wrapper.append(name, meta);

            return wrapper;
        }

        function drawMarkers() {
            routeLayer.clearLayers();

            const points = [];
            [['origin', 'A', '#7FA8D6'], ['destination', 'B', '#E0A93B']].forEach(([role, letter, color]) => {
                const airport = state[role];
                if (!airport) {
                    return;
                }
                L.marker([airport.lat, airport.lng], { icon: pinIcon(letter, color) })
                    .bindPopup(popupContent(airport))
                    .addTo(routeLayer);
                points.push([airport.lat, airport.lng]);
            });

            if (points.length === 1) {
                map.setView(points[0], 7);
            }
        }

        function drawRoute(result) {
            const path = result.path;

            L.polyline(path, { color: '#ffffff', weight: 7, opacity: 0.9 }).addTo(routeLayer);
            L.polyline(path, { color: '#7FA8D6', weight: 4, dashArray: '10 8' }).addTo(routeLayer);

            const middle = path[Math.floor(path.length / 2)];
            const next = path[Math.min(path.length - 1, Math.floor(path.length / 2) + 1)];
            const midBearing = bearingBetween(middle, next);
            L.marker(middle, { icon: planeIcon(midBearing), interactive: false }).addTo(routeLayer);

            map.fitBounds(L.latLngBounds(path), { padding: [60, 60], maxZoom: 9 });
        }

        function bearingBetween(from, to) {
            const toRad = degrees => degrees * Math.PI / 180;
            const y = Math.sin(toRad(to[1] - from[1])) * Math.cos(toRad(to[0]));
            const x = Math.cos(toRad(from[0])) * Math.sin(toRad(to[0]))
                - Math.sin(toRad(from[0])) * Math.cos(toRad(to[0])) * Math.cos(toRad(to[1] - from[1]));

            return (Math.atan2(y, x) * 180 / Math.PI + 360) % 360;
        }

        // =====================================
        // PEMILIH BANDARA
        // =====================================

        function normalize(value) {
            return (value || '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        }

        function searchAirports(query) {
            const needle = normalize(query.trim());
            if (needle === '') {
                return [];
            }

            const ranked = [];
            for (const airport of airportData) {
                const codes = [airport.iata, airport.icao].map(normalize);
                const name = normalize(airport.name);
                const haystack = [name, normalize(airport.municipality), normalize(airport.country)].join(' ');

                let rank = null;
                if (codes.includes(needle)) {
                    rank = 0;
                } else if (name.startsWith(needle)) {
                    rank = 1;
                } else if (haystack.includes(needle) || codes.some(code => code.startsWith(needle))) {
                    rank = 2;
                }

                if (rank !== null) {
                    ranked.push([rank, airport]);
                }
            }

            return ranked.sort((a, b) => a[0] - b[0]).slice(0, 8).map(([, airport]) => airport);
        }

        const pickers = {};

        document.querySelectorAll('[data-picker]').forEach(element => {
            const role = element.dataset.picker;
            const input = element.querySelector('[data-role="input"]');
            const results = element.querySelector('[data-role="results"]');
            const searchWrap = element.querySelector('[data-role="search-wrap"]');
            const selected = element.querySelector('[data-role="selected"]');
            const selectedName = element.querySelector('[data-role="selected-name"]');
            const selectedMeta = element.querySelector('[data-role="selected-meta"]');
            const clearButton = element.querySelector('[data-role="clear"]');

            let options = [];
            let highlighted = -1;

            function closeResults() {
                results.classList.add('hidden');
                highlighted = -1;
            }

            function renderResults() {
                options = searchAirports(input.value);
                results.replaceChildren();
                highlighted = -1;

                if (input.value.trim() === '') {
                    closeResults();
                    return;
                }

                if (options.length === 0) {
                    const empty = document.createElement('li');
                    empty.className = 'px-4 py-3 text-sm text-slate-500';
                    empty.textContent = text.noResults;
                    results.append(empty);
                }

                options.forEach((airport, index) => {
                    const item = document.createElement('li');
                    item.className = 'picker-option px-4 py-2 cursor-pointer';
                    item.setAttribute('role', 'option');

                    const name = document.createElement('p');
                    name.className = 'text-sm font-semibold text-slate-700';
                    name.textContent = airport.name;

                    const meta = document.createElement('p');
                    meta.className = 'text-xs text-slate-500';
                    meta.textContent = [airport.iata, airport.icao, airport.municipality, airport.country].filter(Boolean).join(' · ');

                    item.append(name, meta);
                    item.addEventListener('mousedown', event => {
                        event.preventDefault();
                        select(airport);
                    });
                    item.dataset.index = index;
                    results.append(item);
                });

                results.classList.remove('hidden');
            }

            function moveHighlight(step) {
                if (options.length === 0) {
                    return;
                }
                highlighted = (highlighted + step + options.length) % options.length;
                results.querySelectorAll('.picker-option').forEach((item, index) => {
                    item.classList.toggle('highlighted', index === highlighted);
                    if (index === highlighted) {
                        item.scrollIntoView({ block: 'nearest' });
                    }
                });
            }

            function show(airport) {
                if (airport) {
                    selectedName.textContent = airport.name;
                    selectedMeta.textContent = [airportCode(airport), airport.municipality, airport.country].filter(Boolean).join(' · ');
                    selected.classList.remove('hidden');
                    searchWrap.classList.add('hidden');
                } else {
                    selected.classList.add('hidden');
                    searchWrap.classList.remove('hidden');
                    input.value = '';
                }
                closeResults();
            }

            function select(airport) {
                state[role] = airport;
                show(airport);
                onSelectionChange();
            }

            input.addEventListener('input', renderResults);
            input.addEventListener('focus', renderResults);
            input.addEventListener('blur', closeResults);
            input.addEventListener('keydown', event => {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    moveHighlight(1);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    moveHighlight(-1);
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    const choice = options[highlighted >= 0 ? highlighted : 0];
                    if (choice) {
                        select(choice);
                    }
                } else if (event.key === 'Escape') {
                    closeResults();
                }
            });

            clearButton.addEventListener('click', () => {
                state[role] = null;
                show(null);
                onSelectionChange();
                input.focus();
            });

            pickers[role] = { show, select };
        });

        document.getElementById('swap-airports').addEventListener('click', () => {
            [state.origin, state.destination] = [state.destination, state.origin];
            pickers.origin.show(state.origin);
            pickers.destination.show(state.destination);
            onSelectionChange();
        });

        // =====================================
        // PERHITUNGAN
        // =====================================

        const resultStatus = document.getElementById('result-status');
        const resultBody = document.getElementById('result-body');
        let requestCounter = 0;

        function formatDuration(totalMinutes) {
            const hours = Math.floor(totalMinutes / 60);
            const minutes = totalMinutes % 60;

            return hours > 0 ? `${hours} ${text.hr} ${minutes} ${text.min}` : `${minutes} ${text.min}`;
        }

        function showStatus(message) {
            resultStatus.textContent = message;
            resultStatus.classList.remove('hidden');
            resultBody.classList.add('hidden');
        }

        function updateUrl() {
            const params = new URLSearchParams();
            if (state.origin) {
                params.set('from', state.origin.id);
            }
            if (state.destination) {
                params.set('to', state.destination.id);
            }
            const query = params.toString();
            history.replaceState(null, '', query ? `${pageUrl}?${query}` : pageUrl);
        }

        async function onSelectionChange() {
            drawMarkers();
            updateUrl();

            if (!state.origin || !state.destination) {
                showStatus(text.empty);
                return;
            }

            if (state.origin.id === state.destination.id) {
                showStatus(text.sameAirport);
                return;
            }

            const requestId = ++requestCounter;
            showStatus(text.calculating);

            try {
                const params = new URLSearchParams({ from: state.origin.id, to: state.destination.id });
                const response = await fetch(`${distanceApiUrl}?${params}`, { headers: { Accept: 'application/json' } });
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                const result = await response.json();

                if (requestId !== requestCounter) {
                    return;
                }

                renderResult(result);
                loadLastFlight(requestId, result);
            } catch (error) {
                if (requestId === requestCounter) {
                    showStatus(text.failed);
                }
            }
        }

        function renderResult(result) {
            planner.from = result.from;
            planner.to = result.to;
            document.getElementById('result-km').textContent = numberFormat.format(result.distance_km);
            document.getElementById('result-nm').textContent = numberFormat.format(result.distance_nm);
            document.getElementById('result-mi').textContent = numberFormat.format(result.distance_mi);
            showFlightTime({
                minutes: result.estimated_minutes,
                actual: false,
                source: text.searchingFlight,
                secondary: null,
            });

            const compassIndex = compassCodes.indexOf(result.compass);
            document.getElementById('result-bearing').textContent =
                `${Math.round(result.bearing_deg)}° ${text.compass[compassIndex] ?? result.compass}`;
            document.getElementById('bearing-arrow').style.transform = `rotate(${result.bearing_deg}deg)`;

            document.getElementById('result-route').textContent =
                `${airportCode(result.from)} → ${airportCode(result.to)} · ${result.from.municipality || result.from.name} → ${result.to.municipality || result.to.name}`;

            document.getElementById('origin-detail').href = `${detailBaseUrl}/${encodeURIComponent(result.from.id)}`;
            document.getElementById('destination-detail').href = `${detailBaseUrl}/${encodeURIComponent(result.to.id)}`;

            resultStatus.classList.add('hidden');
            resultBody.classList.remove('hidden');

            drawRoute(result);
        }

        // =====================================
        // WAKTU TERBANG: PENERBANGAN ASLI TERAKHIR (OPENSKY) ATAU RUMUS
        // =====================================

        const timeBadge = document.getElementById('time-badge');
        const timeSource = document.getElementById('time-source');
        const timeSecondary = document.getElementById('time-secondary');
        const dateFormat = new Intl.DateTimeFormat(document.documentElement.lang === 'id' ? 'id-ID' : 'en-US', {
            day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'UTC', timeZoneName: 'short',
        });

        function showFlightTime({ minutes, actual, source, secondary }) {
            document.getElementById('result-time').textContent = formatDuration(minutes);

            timeBadge.textContent = actual ? text.badgeActual : text.badgeEstimate;
            timeBadge.className = 'text-[10px] font-semibold uppercase tracking-wide px-2 py-0.5 rounded-full '
                + (actual ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500');

            timeSource.textContent = source;
            timeSecondary.textContent = secondary ?? '';
            timeSecondary.classList.toggle('hidden', !secondary);

            planner.minutes = minutes;
            planner.actual = actual;
            renderPlanner();
        }

        // =====================================
        // PERENCANA WAKTU TIBA
        // Jam berangkat = waktu lokal bandara A; jam tiba = waktu lokal bandara B.
        // Negara ASEAN tidak memakai DST, jadi selisih UTC tiap bandara tetap.
        // =====================================

        const planner = { from: null, to: null, minutes: null, actual: false };
        const plannerBox = document.getElementById('arrival-planner');
        const planDateInput = document.getElementById('plan-date');
        const planTimeInput = document.getElementById('plan-time');
        const planDayFormat = new Intl.DateTimeFormat(document.documentElement.lang === 'id' ? 'id-ID' : 'en-GB', {
            weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
        });
        const MINUTE_MS = 60000;
        const DAY_MS = 86400000;

        function pad(value) {
            return String(value).padStart(2, '0');
        }

        function compactDuration(totalMinutes) {
            const hours = Math.floor(totalMinutes / 60);
            const minutes = totalMinutes % 60;
            const parts = [];
            if (hours > 0) parts.push(`${hours} ${text.hr}`);
            if (minutes > 0 || hours === 0) parts.push(`${minutes} ${text.min}`);
            return parts.join(' ');
        }

        // Jam dinding di zona dengan selisih UTC tertentu, dibaca lewat getter UTC.
        function wallClock(utcMs, offsetMinutes) {
            const shifted = new Date(utcMs + offsetMinutes * MINUTE_MS);

            return {
                time: `${pad(shifted.getUTCHours())}:${pad(shifted.getUTCMinutes())}`,
                date: planDayFormat.format(shifted),
                day: Date.UTC(shifted.getUTCFullYear(), shifted.getUTCMonth(), shifted.getUTCDate()),
            };
        }

        function cityOf(airport) {
            return airport.municipality || airport.name;
        }

        function setPlannerToNow() {
            if (!planner.from || planner.from.utc_offset_minutes === null) {
                return;
            }

            // Waktu sekarang di bandara A, dibulatkan ke 30 menit berikutnya.
            const step = 30 * MINUTE_MS;
            const local = new Date(Math.ceil((Date.now() + planner.from.utc_offset_minutes * MINUTE_MS) / step) * step);

            planDateInput.value = `${local.getUTCFullYear()}-${pad(local.getUTCMonth() + 1)}-${pad(local.getUTCDate())}`;
            planTimeInput.value = `${pad(local.getUTCHours())}:${pad(local.getUTCMinutes())}`;
        }

        function renderPlanner() {
            const { from, to, minutes } = planner;
            const ready = from && to && minutes !== null
                && from.utc_offset_minutes !== null && to.utc_offset_minutes !== null;

            plannerBox.classList.toggle('hidden', !ready);
            if (!ready) {
                return;
            }

            if (!planDateInput.value || !planTimeInput.value) {
                setPlannerToNow();
            }

            const [year, month, day] = planDateInput.value.split('-').map(Number);
            const [hour, minute] = planTimeInput.value.split(':').map(Number);
            if ([year, month, day, hour, minute].some(Number.isNaN)) {
                return;
            }

            const departUtc = Date.UTC(year, month - 1, day, hour, minute) - from.utc_offset_minutes * MINUTE_MS;
            const arriveUtc = departUtc + minutes * MINUTE_MS;
            const depart = wallClock(departUtc, from.utc_offset_minutes);
            const arrive = wallClock(arriveUtc, to.utc_offset_minutes);
            const dayShift = Math.round((arrive.day - depart.day) / DAY_MS);

            document.getElementById('plan-origin-abbr').textContent = from.tz_abbr;
            document.getElementById('plan-origin-code').textContent = airportCode(from);
            document.getElementById('plan-destination-code').textContent = airportCode(to);
            document.getElementById('plan-depart-time').textContent = depart.time;
            document.getElementById('plan-depart-abbr').textContent = from.tz_abbr;
            document.getElementById('plan-depart-date').textContent = depart.date;
            document.getElementById('plan-arrive-time').textContent = arrive.time;
            document.getElementById('plan-arrive-abbr').textContent = to.tz_abbr;
            document.getElementById('plan-arrive-date').textContent = arrive.date;
            document.getElementById('plan-duration').textContent = compactDuration(minutes);
            document.getElementById('plan-duration-kind').textContent = planner.actual ? text.badgeActual : text.badgeEstimate;

            const shiftBadge = document.getElementById('plan-day-shift');
            shiftBadge.textContent = text.planNextDay.replace(':n', (dayShift > 0 ? '+' : '') + dayShift);
            shiftBadge.classList.toggle('hidden', dayShift === 0);

            const zoneDiff = to.utc_offset_minutes - from.utc_offset_minutes;
            const zoneTemplate = zoneDiff === 0 ? text.planSameZone : (zoneDiff > 0 ? text.planAhead : text.planBehind);
            document.getElementById('plan-zone-diff').textContent = zoneTemplate
                .replace(':to', cityOf(to))
                .replace(':from', cityOf(from))
                .replace(':diff', compactDuration(Math.abs(zoneDiff)));

            const originAtArrival = wallClock(arriveUtc, from.utc_offset_minutes);
            document.getElementById('plan-origin-clock').textContent = zoneDiff === 0
                ? ''
                : text.planOriginClock.replace(':city', cityOf(from)).replace(':time', `${originAtArrival.time} ${from.tz_abbr}`);
        }

        planDateInput.addEventListener('input', renderPlanner);
        planTimeInput.addEventListener('input', renderPlanner);
        document.getElementById('plan-now').addEventListener('click', () => {
            setPlannerToNow();
            renderPlanner();
        });

        async function loadLastFlight(requestId, result) {
            let payload = { status: 'unavailable' };

            try {
                const params = new URLSearchParams({ from: result.from.id, to: result.to.id });
                const response = await fetch(`${lastFlightApiUrl}?${params}`, { headers: { Accept: 'application/json' } });
                if (response.ok) {
                    payload = await response.json();
                }
            } catch (error) {
                // Tetap memakai perkiraan rumus.
            }

            if (requestId !== requestCounter) {
                return;
            }

            if (payload.status === 'found' && payload.flight) {
                const flight = payload.flight;
                const label = [flight.callsign, dateFormat.format(new Date(flight.departed_at))].filter(Boolean).join(' · ');

                showFlightTime({
                    minutes: flight.duration_minutes,
                    actual: true,
                    source: `${text.lastFlight}: ${label}`,
                    secondary: `${text.formulaEstimate}: ${formatDuration(result.estimated_minutes)}`,
                });

                return;
            }

            const reasons = { none: text.noFlight, unsupported: text.noIcao };

            showFlightTime({
                minutes: result.estimated_minutes,
                actual: false,
                source: reasons[payload.status] ?? text.flightUnavailable,
                secondary: null,
            });
        }

        // =====================================
        // RUTE POPULER & PRAPILIH DARI URL
        // =====================================

        const popularWrap = document.getElementById('popular-wrap');
        const popularElement = document.getElementById('popular-routes');

        popularRoutes.forEach(([fromCode, toCode]) => {
            const from = byIata.get(fromCode);
            const to = byIata.get(toCode);
            if (!from || !to) {
                return;
            }

            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'route-chip px-3 py-1.5 rounded-full border border-slate-200 bg-white text-xs font-semibold text-slate-600';
            chip.textContent = `${fromCode} → ${toCode}`;
            chip.addEventListener('click', () => {
                state.origin = from;
                state.destination = to;
                pickers.origin.show(from);
                pickers.destination.show(to);
                onSelectionChange();
            });
            popularElement.append(chip);
            popularWrap.classList.remove('hidden');
        });

        state.origin = byId.get(initialFrom) ?? null;
        state.destination = byId.get(initialTo) ?? null;
        pickers.origin.show(state.origin);
        pickers.destination.show(state.destination);
        onSelectionChange();
    });
    </script>
</body>
</html>
