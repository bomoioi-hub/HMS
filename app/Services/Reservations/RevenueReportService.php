<?php

namespace App\Services\Reservations;

use App\Models\Reservation;
use App\Models\Room;
use App\Services\Accounting\Money;
use Illuminate\Support\Carbon;

/**
 * Metrik revenue kamar untuk rentang tanggal: okupansi, ADR, dan RevPAR.
 * Hanya malam yang sudah terjadi yang dihitung. Pendapatan restoran dan layanan lain tidak termasuk.
 * Seluruh nominal dihitung dalam sen, sehingga pembulatan hanya terjadi sekali pada hasil akhir.
 */
class RevenueReportService
{
    /**
     * @return array{days: int, rooms: int, available_room_nights: int, nights_sold: int, room_revenue_cents: int, occupancy_percent: float, adr_cents: int, revpar_cents: int}
     */
    public function forPeriod(Carbon $start, Carbon $end): array
    {
        $first = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        $days = (int) $first->diffInDays($last) + 1;
        $rooms = Room::query()->where('is_active', true)->count();
        $availableRoomNights = $rooms * $days;

        $nightsSold = 0;
        $roomRevenueCents = 0;

        $stays = Reservation::query()
            ->whereIn('status', [Reservation::CHECKED_IN, Reservation::CHECKED_OUT])
            ->whereDate('check_in_date', '<=', $last->toDateString())
            ->whereDate('check_out_date', '>', $first->toDateString())
            ->get(['status', 'check_in_date', 'check_out_date', 'rate_per_night']);

        foreach ($stays as $stay) {
            // Kolom tanggal dibaca sebagai tengah malam UTC, sehingga dinormalkan ke zona Jakarta lebih dulu.
            $checkIn = Carbon::parse($stay->check_in_date->toDateString(), 'Asia/Jakarta')->startOfDay();
            $checkOut = Carbon::parse($stay->check_out_date->toDateString(), 'Asia/Jakarta')->startOfDay();

            $firstNight = $checkIn->max($first);
            $lastNight = $checkOut->copy()->subDay()->min($last);

            // Tamu yang masih menginap hanya dihitung sampai malam ini, karena malam berikutnya belum terjadi.
            if ($stay->status === Reservation::CHECKED_IN) {
                $lastNight = $lastNight->min($today);
            }

            $nights = max(0, (int) $firstNight->diffInDays($lastNight, false) + 1);
            if ($nights === 0) {
                continue;
            }

            $nightsSold += $nights;
            $roomRevenueCents += $nights * Money::toCents((string) $stay->rate_per_night);
        }

        return [
            'days' => $days,
            'rooms' => $rooms,
            'available_room_nights' => $availableRoomNights,
            'nights_sold' => $nightsSold,
            'room_revenue_cents' => $roomRevenueCents,
            'occupancy_percent' => $availableRoomNights > 0
                ? round($nightsSold / $availableRoomNights * 100, 2)
                : 0.0,
            // ADR dan RevPAR dibulatkan ke sen terdekat dengan pembagian bilangan bulat.
            'adr_cents' => $nightsSold > 0 ? intdiv(2 * $roomRevenueCents + $nightsSold, 2 * $nightsSold) : 0,
            'revpar_cents' => $availableRoomNights > 0
                ? intdiv(2 * $roomRevenueCents + $availableRoomNights, 2 * $availableRoomNights)
                : 0,
        ];
    }
}
