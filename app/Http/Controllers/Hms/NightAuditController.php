<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\DailyClosing;
use App\Models\Reservation;
use App\Services\NightAudit\DailySummaryService;
use App\Services\NightAudit\NightAuditService;
use App\Services\Reservations\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class NightAuditController extends Controller
{
    public function index(NightAuditService $nightAudit, DailySummaryService $summaries): View
    {
        $date = $nightAudit->nextDate();
        $canClose = $nightAudit->canCloseNow();

        return view('hms.night-audit.index', [
            'date' => $date,
            'canClose' => $canClose,
            'blockers' => $canClose ? $nightAudit->blockers($date) : null,
            'pending' => $canClose ? $this->pendingRoomCharges($nightAudit, $date) : null,
            'summary' => $canClose ? $summaries->forDate($date) : null,
            'closings' => DailyClosing::with('closer')->orderByDesc('business_date')->paginate(15),
        ]);
    }

    /** @return array{nights: int, cents: int}|null kosong bila tarif pajak belum dikonfigurasi */
    private function pendingRoomCharges(NightAuditService $nightAudit, Carbon $date): ?array
    {
        try {
            return $nightAudit->pendingRoomCharges($date);
        } catch (BusinessRuleException) {
            return null;
        }
    }

    public function show(DailyClosing $closing): View
    {
        return view('hms.night-audit.show', ['closing' => $closing->load('closer')]);
    }

    public function store(Request $request, NightAuditService $nightAudit): RedirectResponse
    {
        $validated = $request->validate([
            'business_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $closing = $nightAudit->close($validated['business_date'], $validated['notes'] ?? null, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('night-audit.show', $closing)
            ->with('success', 'Tanggal '.$closing->business_date->format('d-m-Y').' ditutup.');
    }

    public function noShow(Reservation $reservation, ReservationService $reservations): RedirectResponse
    {
        try {
            $reservations->markNoShow($reservation);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Reservasi '.$reservation->code.' ditandai tidak datang.');
    }
}
