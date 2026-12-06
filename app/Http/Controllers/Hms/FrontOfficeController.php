<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\Folio\CheckInService;
use App\Services\Folio\CheckOutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FrontOfficeController extends Controller
{
    public function checkIn(Request $request, Reservation $reservation, CheckInService $service): RedirectResponse
    {
        try {
            $service->checkIn($reservation, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('folio.show', $reservation)
            ->with('success', 'Check-in '.$reservation->code.' berhasil. Kamar ditandai Terisi dan folio telah dibuka.');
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
