<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Services\Folio\FolioService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FolioController extends Controller
{
    public function show(Reservation $reservation, FolioService $folios): View
    {
        $reservation->load(['guest', 'company', 'room.roomType']);
        $folio = $folios->openFor($reservation);
        $folio->load('entries.reversal');

        return view('hms.folio.show', [
            'reservation' => $reservation,
            'folio' => $folio,
            'balance' => $folio->balance(),
            'companies' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'typeLabels' => FolioEntry::TYPE_LABELS,
            'chargeCategories' => FolioService::CHARGE_CATEGORIES,
        ]);
    }

    public function post(Request $request, Reservation $reservation, FolioService $folios): RedirectResponse
    {
        $validated = $request->validate([
            'kind' => ['required', 'in:charge,payment,deposit_refund'],
            'category' => ['required_if:kind,charge', 'nullable', 'in:'.implode(',', FolioService::CHARGE_CATEGORIES)],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'payment_method' => ['required_if:kind,payment,deposit_refund', 'nullable', 'in:cash,card,transfer,qris'],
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
