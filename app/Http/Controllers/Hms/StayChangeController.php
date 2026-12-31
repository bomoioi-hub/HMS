<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\Reservations\StayChangeService;
use App\Services\Rfid\AutomaticCardIssuance;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StayChangeController extends Controller
{
    public function __construct(
        private readonly StayChangeService $stays,
        private readonly AutomaticCardIssuance $cards,
    ) {}

    public function edit(Request $request, Reservation $reservation): View
    {
        $reservation->load(['guest', 'room', 'roomType']);

        return view('hms.reservations.change', [
            'reservation' => $reservation,
            'rooms' => $this->stays->candidateRooms($reservation, $request->user()),
        ]);
    }

    public function reschedule(Request $request, Reservation $reservation): RedirectResponse
    {
        $validated = $request->validate([
            'check_in_date' => ['required', 'date'],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
        ]);

        return $this->apply($request, $reservation, 'Tanggal reservasi '.$reservation->code.' diubah.', fn (): Reservation => $this->stays->reschedule(
            $reservation, $validated['check_in_date'], $validated['check_out_date'], $request->user(),
        ));
    }

    public function extend(Request $request, Reservation $reservation): RedirectResponse
    {
        $validated = $request->validate(['check_out_date' => ['required', 'date']]);

        return $this->apply($request, $reservation, 'Menginap diperpanjang dan malam tambahan dibebankan ke folio.', fn (): Reservation => $this->stays->extend(
            $reservation, $validated['check_out_date'], $request->user(),
        ));
    }

    public function moveRoom(Request $request, Reservation $reservation): RedirectResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        return $this->apply($request, $reservation, 'Kamar '.$reservation->code.' berhasil dipindahkan.', fn (): Reservation => $this->stays->moveRoom(
            $reservation, (int) $validated['room_id'], $validated['reason'], $request->user(),
        ));
    }

    /**
     * Kartu yang sudah terbit diganti setelah perubahan tersimpan. Kegagalan kartu tidak membatalkan perubahan.
     *
     * @param  Closure(): Reservation  $change
     */
    private function apply(Request $request, Reservation $reservation, string $success, Closure $change): RedirectResponse
    {
        $previousCardIds = $this->stays->activeCardIds($reservation);

        try {
            $changed = $change();
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $redirect = redirect()->route('reservations.change', $changed)->with('success', $success);

        if ($previousCardIds === []) {
            return $redirect;
        }

        $card = $this->cards->replaceAfterStayChange($changed, $request->user(), $previousCardIds);

        return $card['issued'] ? $redirect : $redirect->with('warning', $card['message'].' Kartu lama masih tercatat aktif dan perlu dicabut.');
    }
}
