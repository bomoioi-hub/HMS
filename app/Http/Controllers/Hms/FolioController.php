<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Services\Folio\FolioService;
use App\Services\Folio\RoomChargeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FolioController extends Controller
{
    public function show(Reservation $reservation, FolioService $folios, RoomChargeService $roomCharges): View
    {
        $reservation->load(['guest', 'company', 'room.roomType']);
        $folio = $folios->openFor($reservation);
        $folio->load('entries.reversal');

        return view('hms.folio.show', [
            'reservation' => $reservation,
            'folio' => $folio,
            'balance' => $folio->balance(),
            'unposted' => $this->unpostedNights($reservation, $roomCharges),
            'refundable' => $folios->refundableCents($folio) / 100,
            'companies' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'typeLabels' => FolioEntry::TYPE_LABELS,
            'chargeCategories' => FolioService::CHARGE_CATEGORIES,
        ]);
    }

    public function post(Request $request, Reservation $reservation, FolioService $folios): RedirectResponse
    {
        $validated = $request->validate([
            'kind' => ['required', 'in:charge,payment,deposit_refund,refund'],
            'category' => ['required_if:kind,charge', 'nullable', 'in:'.implode(',', FolioService::CHARGE_CATEGORIES)],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'payment_method' => ['required_if:kind,payment,deposit_refund,refund', 'nullable', 'in:cash,card,transfer,qris'],
        ]);

        $folio = $folios->openFor($reservation);

        try {
            $folios->post(
                $folio,
                $validated['kind'],
                $validated['kind'] === 'charge' ? $validated['category'] : 'payment',
                $validated['description'],
                (string) $validated['amount'],
                $request->user(),
                $validated['payment_method'] ?? null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Entri folio berhasil dicatat.');
    }

    /** Membukukan malam yang sudah lewat, agar tamu yang akan keluar dapat melihat dan membayar tagihannya. */
    public function postNights(Request $request, Reservation $reservation, RoomChargeService $roomCharges): RedirectResponse
    {
        try {
            $nights = $roomCharges->postDueNights($reservation, $roomCharges->departureThrough($reservation), $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $nights.' malam dibukukan ke folio.');
    }

    /**
     * Malam yang belum dibukukan untuk tamu yang sedang menginap. Nominal kosong bila tarif pajak belum dikonfigurasi.
     *
     * @return array{due: int, total: int, cents: ?int}
     */
    private function unpostedNights(Reservation $reservation, RoomChargeService $roomCharges): array
    {
        if ($reservation->status !== Reservation::CHECKED_IN) {
            return ['due' => 0, 'total' => 0, 'cents' => 0];
        }

        $nights = $roomCharges->unpostedNights($reservation);

        try {
            $cents = $roomCharges->estimateCents($reservation, $nights);
        } catch (BusinessRuleException) {
            $cents = null;
        }

        return [
            'due' => count($roomCharges->unpostedNights($reservation, $roomCharges->departureThrough($reservation))),
            'total' => count($nights),
            'cents' => $cents,
        ];
    }

    public function reverse(Request $request, FolioEntry $entry, FolioService $folios): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
        ]);

        try {
            $folios->reverse($entry, $request->user(), $validated['reason']);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Entri dibalik dengan entri pembalik. Entri asal tetap tercatat.');
    }
}
