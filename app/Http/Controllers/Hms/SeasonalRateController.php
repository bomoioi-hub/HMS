<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Services\Reservations\SeasonalRateService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SeasonalRateController extends Controller
{
    public function index(): View
    {
        return view('hms.rates.index', [
            'roomTypes' => RoomType::where('is_active', true)->orderBy('name')->get(),
            'periods' => SeasonalRate::with(['roomType', 'creator'])
                ->orderByDesc('start_date')
                ->limit(100)
                ->get(),
        ]);
    }

    public function store(Request $request, SeasonalRateService $service): RedirectResponse
    {
        $validated = $request->validate([
            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'rate_per_night' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ]);

        try {
            $period = $service->createPeriod(
                RoomType::findOrFail($validated['room_type_id']),
                $validated['name'],
                $validated['start_date'],
                $validated['end_date'],
                (string) $validated['rate_per_night'],
                $request->user(),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Periode tarif "'.$period->name.'" disimpan.');
    }
}
