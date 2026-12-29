<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\HardwareDevice;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\RfidCardIssuance;
use App\Models\Room;
use App\Services\Folio\FolioService;
use App\Services\Reservations\AvailabilityService;
use App\Services\Reservations\RevenueReportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Seluruh angka dashboard dihitung langsung dari basis data.
 *
 * Catatan kejujuran data: pendapatan kamar malam ini dihitung dari tarif reservasi
 * tamu yang sedang menginap, bukan dari transaksi pembayaran. Pendapatan restoran
 * dibaca dari jurnal. Setiap angka diberi label sesuai sumbernya di tampilan.
 */
class DashboardMetrics
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly RevenueReportService $revenue,
    ) {}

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

        // Satu agregasi menggantikan pemuatan seluruh baris tamu yang menginap.
        $inHouseStats = Reservation::query()
            ->where('status', Reservation::CHECKED_IN)
            ->selectRaw('COUNT(*) AS guests, COALESCE(SUM(rate_per_night), 0) AS revenue')
            ->first();

        $inHouseCount = (int) $inHouseStats->guests;
        $roomRevenueTonight = (float) $inHouseStats->revenue;

        $rfidCounts = RfidCard::query()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $deviceStats = HardwareDevice::query()
            ->where('is_active', true)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE mode = ?) AS simulation', [HardwareDevice::MODE_SIMULATION])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS offline', [HardwareDevice::STATUS_OFFLINE])
            ->selectRaw('COUNT(*) FILTER (WHERE status = ?) AS warning', [HardwareDevice::STATUS_WARNING])
            ->first();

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
                ->where('check_in_date', $today->toDateString())->count(),
            'departures' => Reservation::query()
                ->where('status', Reservation::CHECKED_IN)
                ->where('check_out_date', $today->toDateString())->count(),
            'current_guests' => $inHouseCount,
            'outstanding' => app(FolioService::class)->outstandingTotal(),
            'restaurant_revenue_today' => $this->revenue->foodAndBeverageRevenueCents($today, $today) / 100,
            'restaurant_revenue_month' => $this->revenue->foodAndBeverageRevenueCents($today->copy()->startOfMonth(), $today) / 100,
            // Sumber: tarif reservasi tamu yang sedang menginap.
            'room_revenue_tonight' => round($roomRevenueTonight, 2),
            'adr' => $inHouseCount > 0 ? round($roomRevenueTonight / $inHouseCount, 2) : 0.0,
            'revpar' => $sellableRooms > 0 ? round($roomRevenueTonight / $sellableRooms, 2) : 0.0,
            'rfid' => [
                'active_cards' => (int) ($rfidCounts[RfidCard::ACTIVE] ?? 0),
                'pending_cards' => (int) ($rfidCounts[RfidCard::PENDING] ?? 0),
                'revoked_cards' => (int) ($rfidCounts[RfidCard::REVOKED] ?? 0),
                'failed_issuances_today' => RfidCardIssuance::where('status', RfidCardIssuance::FAILED)
                    ->where('created_at', '>=', $today->copy()->utc())
                    ->where('created_at', '<', $today->copy()->addDay()->utc())->count(),
            ],
            'devices' => [
                'total' => (int) $deviceStats->total,
                'simulation' => (int) $deviceStats->simulation,
                'offline' => (int) $deviceStats->offline,
                'warning' => (int) $deviceStats->warning,
            ],
            'recent_activity' => AuditLog::query()
                ->latest('created_at')->limit(8)->get(),
        ];
    }
}
