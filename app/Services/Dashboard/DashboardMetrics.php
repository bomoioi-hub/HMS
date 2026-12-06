<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\HardwareDevice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RfidCard;
use App\Models\RfidCardIssuance;
use App\Services\Reservations\AvailabilityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Seluruh angka dashboard dihitung langsung dari basis data.
 *
 * Catatan kejujuran data: modul folio dan pembayaran (Fase 3) belum ada, sehingga
 * pendapatan dihitung dari tarif reservasi yang sedang menginap, bukan dari
 * transaksi pembayaran. Angka ini diberi label sesuai sumbernya di tampilan.
 */
class DashboardMetrics
{
    public function __construct(private readonly AvailabilityService $availability)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $today = Carbon::today('Asia/Jakarta');

        $roomCounts = Room::query()
            ->where('is_active', true)
            ->select('status', DB::raw('COUNT(*) AS total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalRooms = (int) $roomCounts->sum();
        $unsellable = (int) ($roomCounts[Room::OUT_OF_ORDER] ?? 0) + (int) ($roomCounts[Room::OUT_OF_SERVICE] ?? 0);
        $sellableRooms = max($totalRooms - $unsellable, 0);
        $occupied = (int) ($roomCounts[Room::OCCUPIED] ?? 0);

        $inHouse = Reservation::query()
            ->where('status', Reservation::CHECKED_IN)
            ->get(['rate_per_night']);

        $roomRevenueTonight = $inHouse->sum(fn ($r) => (float) $r->rate_per_night);
        $inHouseCount = $inHouse->count();

        return [
            'date' => $today,
            'rooms' => [
                'total' => $totalRooms,
                'sellable' => $sellableRooms,
                'available' => $this->availability->countAvailable($today, $today->copy()->addDay()),
                'occupied' => $occupied,
                'reserved' => (int) ($roomCounts[Room::RESERVED] ?? 0),
                'vacant_dirty' => (int) ($roomCounts[Room::VACANT_DIRTY] ?? 0),
                'cleaning' => (int) ($roomCounts[Room::CLEANING_IN_PROGRESS] ?? 0),
                'out_of_order' => (int) ($roomCounts[Room::OUT_OF_ORDER] ?? 0),
                'out_of_service' => (int) ($roomCounts[Room::OUT_OF_SERVICE] ?? 0),
            ],
            'occupancy_rate' => $sellableRooms > 0 ? round($occupied / $sellableRooms * 100, 1) : 0.0,
            'arrivals' => Reservation::query()
                ->where('status', Reservation::CONFIRMED)
                ->whereDate('check_in_date', $today)->count(),
            'departures' => Reservation::query()
                ->where('status', Reservation::CHECKED_IN)
                ->whereDate('check_out_date', $today)->count(),
            'current_guests' => $inHouseCount,
            'outstanding' => app(\App\Services\Folio\FolioService::class)->outstandingTotal(),
            // Sumber: tarif reservasi tamu yang sedang menginap (belum ada folio).
            'room_revenue_tonight' => round($roomRevenueTonight, 2),
            'adr' => $inHouseCount > 0 ? round($roomRevenueTonight / $inHouseCount, 2) : 0.0,
            'revpar' => $sellableRooms > 0 ? round($roomRevenueTonight / $sellableRooms, 2) : 0.0,
            'rfid' => [
                'active_cards' => RfidCard::where('status', RfidCard::ACTIVE)->count(),
                'pending_cards' => RfidCard::where('status', RfidCard::PENDING)->count(),
                'revoked_cards' => RfidCard::where('status', RfidCard::REVOKED)->count(),
                'failed_issuances_today' => RfidCardIssuance::where('status', RfidCardIssuance::FAILED)
                    ->whereDate('created_at', $today)->count(),
            ],
            'devices' => [
                'total' => HardwareDevice::where('is_active', true)->count(),
                'simulation' => HardwareDevice::where('mode', HardwareDevice::MODE_SIMULATION)->count(),
                'offline' => HardwareDevice::where('status', HardwareDevice::STATUS_OFFLINE)->count(),
                'warning' => HardwareDevice::where('status', HardwareDevice::STATUS_WARNING)->count(),
            ],
            'recent_activity' => AuditLog::query()
                ->latest('created_at')->limit(8)->get(),
        ];
    }
}
