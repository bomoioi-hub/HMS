<?php

namespace App\Http\Controllers\Hms;

use App\Http\Controllers\Controller;
use App\Services\Reservations\ReservationCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ReservationCalendarController extends Controller
{
    /** Jumlah malam yang ditampilkan dalam satu halaman. */
    private const DAYS = 14;

    public function index(Request $request, ReservationCalendarService $calendar): View
    {
        $validated = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $start = Carbon::parse($validated['tanggal'] ?? Carbon::now('Asia/Jakarta')->toDateString(), 'Asia/Jakarta');

        return view('hms.reservations.calendar', [
            'board' => $calendar->forRange($start, self::DAYS),
            'start' => $start->toDateString(),
            'previous' => $start->copy()->subDays(self::DAYS)->toDateString(),
            'next' => $start->copy()->addDays(self::DAYS)->toDateString(),
            'today' => Carbon::now('Asia/Jakarta')->toDateString(),
        ]);
    }
}
