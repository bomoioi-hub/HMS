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
        $validated = $request->validate(['room_type_id' => ['required', 'integer', 'exists:room_types,id']]) + $this->validatePeriod($request);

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

    public function update(Request $request, SeasonalRate $period, SeasonalRateService $service): RedirectResponse
    {
        $validated = $this->validatePeriod($request);

        try {
            $updated = $service->updatePeriod(
                $period,
                $validated['name'],
                $validated['start_date'],
                $validated['end_date'],
                (string) $validated['rate_per_night'],
                $request->user(),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Periode tarif "'.$updated->name.'" diperbarui.');
    }

    public function destroy(SeasonalRate $period, SeasonalRateService $service): RedirectResponse
    {
        $name = $period->name;
        $service->deletePeriod($period);

        return back()->with('success', 'Periode tarif "'.$name.'" dihapus. Reservasi yang sudah dibuat tidak berubah.');
    }

    /**
     * @return array{name: string, start_date: string, end_date: string, rate_per_night: float|int|string}
     */
    private function validatePeriod(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'rate_per_night' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
        ]);
    }
}
