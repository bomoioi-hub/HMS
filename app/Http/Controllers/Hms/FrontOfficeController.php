<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\Folio\CheckInService;
use App\Services\Folio\CheckOutService;
use App\Services\Rfid\AutomaticCardIssuance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FrontOfficeController extends Controller
{
    public function checkIn(Request $request, Reservation $reservation, CheckInService $service, AutomaticCardIssuance $cards): RedirectResponse
    {
        try {
            $checkedIn = $service->checkIn($reservation, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Penerbitan kartu dilakukan setelah check-in tercatat. Kegagalannya tidak membatalkan check-in.
        $card = $cards->issueAfterCheckIn($checkedIn, $request->user());

        $success = 'Check-in '.$reservation->code.' berhasil. Kamar ditandai Terisi dan folio telah dibuka.';
        $redirect = redirect()->route('folio.show', $reservation);

        return $card['issued']
            ? $redirect->with('success', $success.' '.$card['message'])
            : $redirect->with('success', $success)->with('warning', $card['message']);
    }

    public function checkOut(Request $request, Reservation $reservation, CheckOutService $service): RedirectResponse
    {
        try {
            $service->checkOut($reservation, $request->user());
        } catch (BusinessRuleException $e) {
            return redirect()->route('folio.show', $reservation)->with('error', $e->getMessage());
        }

        return redirect()->route('reservations.index')
            ->with('success', 'Check-out '.$reservation->code.' selesai. Kamar menunggu housekeeping.');
    }
}
