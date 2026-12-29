<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\HardwareDevice;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\RfidCardIssuance;
use App\Services\Rfid\RfidCardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RfidController extends Controller
{
    public function index(): View
    {
        return view('hms.rfid.index', [
            'cards' => RfidCard::with(['reservation.guest', 'room'])->latest()->limit(50)->get(),
            'issuances' => RfidCardIssuance::with(['room', 'device'])->latest()->limit(30)->get(),
            'counts' => [
                'active' => RfidCard::where('status', RfidCard::ACTIVE)->count(),
                'pending' => RfidCard::where('status', RfidCard::PENDING)->count(),
                'revoked' => RfidCard::where('status', RfidCard::REVOKED)->count(),
                'failed' => RfidCardIssuance::where('status', RfidCardIssuance::FAILED)->count(),
            ],
            'statusLabels' => RfidCard::STATUS_LABELS,
            'lockDevices' => HardwareDevice::query()
                ->where('category', 'rfid_lock')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('hms.rfid.create', [
            'reservations' => Reservation::query()
                ->whereIn('status', Reservation::BLOCKING_STATUSES)
                ->whereNotNull('room_id')
                ->with(['guest', 'room'])
                ->orderBy('check_in_date')
                ->get(),
            'encoders' => HardwareDevice::query()
                ->where('category', 'rfid_encoder')
                ->where('is_active', true)
                ->get(),
            // Kunci idempotensi dibuat sekali per formulir. Pengiriman ganda tidak akan mengodekan dua kali.
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, RfidCardService $cards): RedirectResponse
    {
        $validated = $request->validate([
            'reservation_id' => ['required', 'exists:reservations,id'],
            'device_id' => ['required', 'exists:hardware_devices,id'],
            'idempotency_key' => ['required', 'uuid'],
            'simulate_failure' => ['nullable', 'boolean'],
        ]);

        $reservation = Reservation::findOrFail($validated['reservation_id']);
        $device = HardwareDevice::findOrFail($validated['device_id']);

        // Pengujian kegagalan hanya diizinkan pada perangkat simulasi.
        $simulateFailure = (bool) ($validated['simulate_failure'] ?? false) && $device->isSimulation();

        try {
            $issuance = $cards->issue(
                $reservation,
                $device,
                $request->user(),
                $validated['idempotency_key'],
                $simulateFailure,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($issuance->status === RfidCardIssuance::FAILED) {
            return back()->with('error', 'Penerbitan kartu gagal: '.$issuance->failure_reason
                .'. Kartu TIDAK dianggap berhasil diterbitkan. Ikuti prosedur manual di panduan RFID.');
        }

        if ($issuance->status === RfidCardIssuance::PENDING) {
            return back()->with('error', 'Status penerbitan belum pasti. Periksa kartu fisik sebelum mengulang. Jangan menerbitkan ulang tanpa verifikasi.');
        }

        $prefix = $issuance->is_simulation ? '[SIMULASI] ' : '';

        return redirect()->route('rfid.index')
            ->with('success', $prefix.'Kartu untuk reservasi '.$reservation->code.' berhasil diterbitkan.');
    }

    public function revoke(Request $request, RfidCard $card, RfidCardService $cards): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
            'lock_device_id' => [
                'nullable',
                'integer',
                Rule::exists('hardware_devices', 'id')->where('category', 'rfid_lock')->where('is_active', true),
            ],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $lock = ! empty($validated['lock_device_id'])
            ? HardwareDevice::findOrFail($validated['lock_device_id'])
            : null;

        try {
            $updated = $cards->revoke($card, $lock, $request->user(), $validated['reason'], $validated['idempotency_key']);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $updated->status === RfidCard::REVOKED
            ? 'Kartu '.$updated->reference_masked.' berhasil dicabut.'
            : 'Kartu '.$updated->reference_masked.' belum dapat dicabut otomatis. Status: Menunggu Verifikasi. Lakukan pencabutan manual sesuai prosedur vendor.';

        return redirect()->route('rfid.index')->with($updated->status === RfidCard::REVOKED ? 'success' : 'error', $message);
    }
}
