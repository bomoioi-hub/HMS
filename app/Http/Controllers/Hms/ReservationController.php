<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Reservations\AvailabilityService;
use App\Services\Reservations\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        $reservations = Reservation::query()
            ->with(['guest', 'room', 'roomType'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('check_in_date')
            ->paginate(20)
            ->withQueryString();

        return view('hms.reservations.index', [
            'reservations' => $reservations,
            'statusLabels' => Reservation::STATUS_LABELS,
            'currentStatus' => $status,
        ]);
    }

    /**
     * Jika tanggal dipilih, halaman ini juga menampilkan jumlah kamar kosong per tipe
     * untuk rentang tersebut, sehingga staf melihat ketersediaan sebelum menyimpan.
     */
    public function create(Request $request, AvailabilityService $availability): View
    {
        $request->validate([
            'check_in_date' => ['nullable', 'date'],
            'check_out_date' => ['nullable', 'date'],
        ]);

        $availabilityByType = null;
        $checkIn = $request->query('check_in_date');
        $checkOut = $request->query('check_out_date');

        if ($checkIn && $checkOut && Carbon::parse($checkOut)->gt(Carbon::parse($checkIn))) {
            $in = Carbon::parse($checkIn, 'Asia/Jakarta');
            $out = Carbon::parse($checkOut, 'Asia/Jakarta');

            $availabilityByType = RoomType::query()
                ->where('is_active', true)
                ->get()
                ->mapWithKeys(fn (RoomType $type) => [
                    $type->id => [
                        'type' => $type,
                        'available' => $availability->countAvailable($in, $out, $type->id),
                    ],
                ]);
        }

        return view('hms.reservations.create', [
            'guests' => Guest::orderBy('full_name')->get(['id', 'full_name']),
            'companies' => Company::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'roomTypes' => RoomType::where('is_active', true)->orderBy('name')->get(),
            'rooms' => Room::where('is_active', true)->orderBy('number')->get(['id', 'number', 'room_type_id', 'status']),
            'availabilityByType' => $availabilityByType,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
        ]);
    }

    public function store(Request $request, ReservationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'guest_id' => ['required', 'integer', 'exists:guests,id'],
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')->where('is_active', true)],
            'room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'check_in_date' => ['required', 'date', 'after_or_equal:'.Carbon::now('Asia/Jakarta')->toDateString()],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:10'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'source' => ['nullable', 'in:direct,walk_in,phone,ota,corporate'],
            'group_code' => ['nullable', 'string', 'max:30', 'alpha_dash'],
            'rate_per_night' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($validated['group_code'])) {
            $validated['group_code'] = strtoupper($validated['group_code']);
        }

        if (empty($validated['room_id']) && empty($validated['room_type_id'])) {
            return back()->withInput()->with('error', 'Pilih tipe kamar atau kamar tertentu.');
        }

        try {
            $reservation = $service->create($validated, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('reservations.index')
            ->with('success', 'Reservasi '.$reservation->code.' untuk kamar '.$reservation->room->number.' berhasil dibuat.');
    }

    public function cancel(Request $request, Reservation $reservation, ReservationService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $service->cancel($reservation, $request->user(), $validated['reason']);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Reservasi '.$reservation->code.' dibatalkan.');
    }
}
