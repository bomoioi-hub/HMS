<?php

namespace App\Http\Controllers\Hms;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\Reservations\ReservationGroupService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservationGroupController extends Controller
{
    public function show(Request $request, string $groupCode, ReservationGroupService $groups): View
    {
        $normalized = strtoupper($groupCode);

        return view('hms.reservations.group', [
            'groupCode' => $normalized,
            'summary' => $groups->summarize($normalized),
            'statusLabels' => Reservation::STATUS_LABELS,
        ]);
    }
}
