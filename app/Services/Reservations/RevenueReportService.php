<?php

namespace App\Services\Reservations;

use App\Models\Account;
use App\Models\Reservation;
use App\Services\Accounting\Money;
use App\Services\Housekeeping\RoomAvailabilityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Metrik revenue kamar untuk rentang tanggal: okupansi, ADR, dan RevPAR.
 * Hanya malam yang sudah terjadi yang dihitung. Pendapatan kamar berasal dari reservasi, sedangkan
 * pendapatan makanan dan minuman dibaca dari jurnal akun 4102 pada rentang yang sama.
 * Seluruh nominal dihitung dalam sen, sehingga pembulatan hanya terjadi sekali pada hasil akhir.
 */
class RevenueReportService
{
    public function __construct(private readonly RoomAvailabilityService $availability) {}

    /**
     * @return array{days: int, rooms: int, available_room_nights: int, nights_sold: int, room_revenue_cents: int, fb_revenue_cents: int, total_revenue_cents: int, occupancy_percent: float, adr_cents: int, revpar_cents: int}
     */
    public function forPeriod(Carbon $start, Carbon $end): array
    {
        $first = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();
        $today = Carbon::now('Asia/Jakarta')->startOfDay();

        $days = (int) $first->diffInDays($last) + 1;
        $capacity = $this->availability->forPeriod($first, $last);
        $rooms = $capacity['rooms'];
        $availableRoomNights = $capacity['available_room_nights'];

        $nightsSold = 0;
        $roomRevenueCents = 0;

        $stays = Reservation::query()
            ->whereIn('status', [Reservation::CHECKED_IN, Reservation::CHECKED_OUT])
            ->whereDate('check_in_date', '<=', $last->toDateString())
            ->whereDate('check_out_date', '>', $first->toDateString())
            ->get(['status', 'check_in_date', 'check_out_date', 'actual_check_out_date', 'rate_per_night']);

        foreach ($stays as $stay) {
            // Kolom tanggal dibaca sebagai tengah malam UTC, sehingga dinormalkan ke zona Jakarta lebih dulu.
            $checkIn = Carbon::parse($stay->check_in_date->toDateString(), 'Asia/Jakarta')->startOfDay();
            $checkOut = Carbon::parse($stay->check_out_date->toDateString(), 'Asia/Jakarta')->startOfDay();

            // Kepulangan lebih awal mengurangi malam terjual, tetapi malam pertama selalu ditagih. Kepulangan lebih lambat tidak menambah malam,
            // karena tamu hanya membayar malam yang dipesan.
            if ($stay->status === Reservation::CHECKED_OUT && $stay->actual_check_out_date) {
                $actual = Carbon::parse($stay->actual_check_out_date->toDateString(), 'Asia/Jakarta')->startOfDay();
                $checkOut = $actual->min($checkOut)->max($checkIn->copy()->addDay());
            }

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

        $fbRevenueCents = $this->foodAndBeverageRevenueCents($first, $last);

        return [
            'days' => $days,
            'rooms' => $rooms,
            'available_room_nights' => $availableRoomNights,
            'nights_sold' => $nightsSold,
            'room_revenue_cents' => $roomRevenueCents,
            'fb_revenue_cents' => $fbRevenueCents,
            'total_revenue_cents' => $roomRevenueCents + $fbRevenueCents,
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

    /**
     * Pendapatan makanan dan minuman bersih (kredit dikurangi debit) pada akun 4102 dalam rentang tanggal jurnal.
     */
    public function foodAndBeverageRevenueCents(Carbon $first, Carbon $last): int
    {
        $totals = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', Account::FOOD_BEVERAGE_REVENUE)
            ->whereBetween('j.entry_date', [$first->toDateString(), $last->toDateString()])
            ->selectRaw('COALESCE(SUM(l.credit), 0) AS credit, COALESCE(SUM(l.debit), 0) AS debit')
            ->first();

        return Money::toCents((string) $totals->credit) - Money::toCents((string) $totals->debit);
    }
}
