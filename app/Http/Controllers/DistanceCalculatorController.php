<?php

namespace App\Http\Controllers;

use App\Services\FlightDistanceService;
use App\Services\FlightHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DistanceCalculatorController extends Controller
{
    public function __construct(private FlightDistanceService $flightDistance) {}

    /**
     * Halaman kalkulator jarak terbang antar-bandara.
     * Parameter ?from= dan ?to= (ID bandara) dipakai untuk tautan yang bisa dibagikan.
     */
    public function index(Request $request): View
    {
        $airportData = $this->flightDistance->airports();

        $initialFrom = $this->flightDistance->find((string) $request->query('from', ''))['id'] ?? null;
        $initialTo = $this->flightDistance->find((string) $request->query('to', ''))['id'] ?? null;

        return view('airports.distance', compact('airportData', 'initialFrom', 'initialTo'));
    }

    /**
     * API: jarak, arah, perkiraan waktu terbang, dan lintasan great-circle antara dua bandara.
     */
    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'string', 'max:20'],
            'to' => ['required', 'string', 'max:20', 'different:from'],
        ]);

        $from = $this->flightDistance->find($validated['from']);
        $to = $this->flightDistance->find($validated['to']);

        if ($from === null || $to === null) {
            return response()->json([
                'message' => __('messages.dist_airport_not_found'),
            ], 404);
        }

        return response()->json([
            'from' => $from,
            'to' => $to,
            ...FlightDistanceService::calculate($from, $to),
            'time_difference_minutes' => $from['utc_offset_minutes'] !== null && $to['utc_offset_minutes'] !== null
                ? $to['utc_offset_minutes'] - $from['utc_offset_minutes']
                : null,
        ]);
    }

    /**
     * API: durasi penerbangan asli terakhir antara dua bandara dari riwayat OpenSky.
     * Status "unsupported" bila salah satu bandara tidak punya kode ICAO.
     */
    public function lastFlight(Request $request, FlightHistoryService $flightHistory): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'string', 'max:20'],
            'to' => ['required', 'string', 'max:20', 'different:from'],
        ]);

        $from = $this->flightDistance->find($validated['from']);
        $to = $this->flightDistance->find($validated['to']);

        if ($from === null || $to === null) {
            return response()->json([
                'message' => __('messages.dist_airport_not_found'),
            ], 404);
        }

        if (blank($from['icao']) || blank($to['icao'])) {
            return response()->json(['status' => 'unsupported', 'flight' => null]);
        }

        $distanceKm = FlightDistanceService::distanceKm($from['lat'], $from['lng'], $to['lat'], $to['lng']);

        return response()->json($flightHistory->lastFlight($from['icao'], $to['icao'], $distanceKm));
    }
}
