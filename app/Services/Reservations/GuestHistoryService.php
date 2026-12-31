<?php

namespace App\Services\Reservations;

use App\Models\Guest;
use App\Models\Reservation;
use App\Services\Accounting\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan riwayat menginap satu tamu, dihitung langsung dari reservasi dan folio.
 */
class GuestHistoryService
{
    /**
     * @return array{stays: int, nights: int, cancelled: int, no_shows: int, last_check_in: ?Carbon, spending_cents: int}
     */
    public function summarize(Guest $guest): array
    {
        $reservations = $guest->reservations()->get(['status', 'check_in_date', 'check_out_date', 'actual_check_out_date']);
        $stays = $reservations->whereIn('status', [Reservation::CHECKED_IN, Reservation::CHECKED_OUT]);

        return [
            'stays' => $stays->count(),
            'nights' => (int) $stays->sum(fn (Reservation $stay): int => $this->nights($stay)),
            'cancelled' => $reservations->where('status', Reservation::CANCELLED)->count(),
            'no_shows' => $reservations->where('status', Reservation::NO_SHOW)->count(),
            'last_check_in' => $stays->max('check_in_date'),
            'spending_cents' => $this->spendingCents($guest),
        ];
    }

    /** Kepulangan lebih awal mengurangi malam sampai minimal satu, sama seperti pada laporan revenue. */
    private function nights(Reservation $stay): int
    {
        $end = $stay->actual_check_out_date?->min($stay->check_out_date) ?? $stay->check_out_date;

        return max(1, (int) $stay->check_in_date->diffInDays($end));
    }

    /** Seluruh biaya pada folio tamu, termasuk service charge dan PBJT, dikurangi nota kredit. */
    private function spendingCents(Guest $guest): int
    {
        $total = DB::table('folio_entries as e')
            ->join('folios as f', 'f.id', '=', 'e.folio_id')
            ->join('reservations as r', 'r.id', '=', 'f.reservation_id')
            ->where('r.guest_id', $guest->id)
            ->selectRaw("COALESCE(SUM(CASE e.type WHEN 'charge' THEN e.amount WHEN 'credit_note' THEN -e.amount ELSE 0 END), 0) AS total")
            ->value('total');

        return Money::toCents($total);
    }
}
