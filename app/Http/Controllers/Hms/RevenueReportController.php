<?php

namespace App\Http\Controllers\Hms;

use App\Http\Controllers\Controller;
use App\Services\Accounting\Money;
use App\Services\Reservations\RevenueReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RevenueReportController extends Controller
{
    /** Batas rentang laporan agar perhitungan tetap ringan. */
    private const MAX_RANGE_DAYS = 366;

    public function index(Request $request, RevenueReportService $report): View|RedirectResponse
    {
        $validated = $request->validate([
            'start' => ['nullable', 'date'],
            'end' => ['nullable', 'date', 'after_or_equal:start'],
        ]);

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $start = Carbon::parse($validated['start'] ?? $today->copy()->startOfMonth()->toDateString(), 'Asia/Jakarta');
        $end = Carbon::parse($validated['end'] ?? $today->toDateString(), 'Asia/Jakarta');

        if ($start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
            return back()->withInput()->with('error', 'Rentang laporan maksimal '.self::MAX_RANGE_DAYS.' hari.');
        }

        $metrics = $report->forPeriod($start, $end);

        return view('hms.revenue.index', [
            'start' => $start,
            'end' => $end,
            'metrics' => $metrics,
            'revenueDisplay' => Money::display(Money::fromCents($metrics['room_revenue_cents'])),
            'adrDisplay' => Money::display(Money::fromCents($metrics['adr_cents'])),
            'revparDisplay' => Money::display(Money::fromCents($metrics['revpar_cents'])),
            'fbDisplay' => Money::display(Money::fromCents($metrics['fb_revenue_cents'])),
            'totalDisplay' => Money::display(Money::fromCents($metrics['total_revenue_cents'])),
        ]);
    }
}
