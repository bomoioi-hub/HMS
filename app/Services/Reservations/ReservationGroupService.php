<?php

namespace App\Services\Reservations;

use App\Models\Reservation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Menyusun ringkasan satu grup reservasi. Reservasi yang dibatalkan atau tidak datang tetap
 * ditampilkan sebagai daftar, tetapi tidak dihitung ke dalam total kamar dan malam.
 */
class ReservationGroupService
{
    /** Status yang tidak dihitung ke total kamar dan malam grup. */
    private const EXCLUDED_FROM_TOTALS = [Reservation::CANCELLED, Reservation::NO_SHOW];

    /**
     * @return array{reservations: Collection<int, Reservation>, totals: array{reservations: int, rooms: int, room_nights: int}}
     */
    public function summarize(string $groupCode): array
    {
        $reservations = Reservation::query()
            ->with(['guest', 'room', 'roomType'])
            ->where('group_code', $groupCode)
            ->orderBy('check_in_date')
            ->orderBy('code')
            ->get();

        $counted = $reservations->reject(
            fn (Reservation $reservation): bool => in_array($reservation->status, self::EXCLUDED_FROM_TOTALS, true)
        );

        return [
            'reservations' => $reservations,
            'totals' => [
                'reservations' => $counted->count(),
                'rooms' => $counted->whereNotNull('room_id')->pluck('room_id')->unique()->count(),
                'room_nights' => (int) $counted->sum(fn (Reservation $reservation): int => $reservation->nights()),
            ],
        ];
    }
}
