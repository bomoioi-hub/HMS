<?php

namespace App\Services\Reservations;

use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Menghitung kamar yang bisa dijual untuk rentang tanggal tertentu.
 *
 * Status kebersihan (kotor, sedang dibersihkan) tidak menghalangi penjualan
 * untuk tanggal mendatang, sebab kamar masih bisa dibersihkan sebelum tamu tiba.
 * Hanya Rusak (Out of Order) dan Tidak Dipakai (Out of Service) yang diblokir.
 */
class AvailabilityService
{
    /**
     * @return Builder<Room>
     */
    public function availableRoomsQuery(Carbon $checkIn, Carbon $checkOut, ?int $roomTypeId = null): Builder
    {
        return Room::query()
            ->where('is_active', true)
            ->whereNotIn('status', [Room::OUT_OF_ORDER, Room::OUT_OF_SERVICE])
            ->when($roomTypeId, fn (Builder $q) => $q->where('room_type_id', $roomTypeId))
            ->whereDoesntHave('reservations', function (Builder $q) use ($checkIn, $checkOut) {
                $q->whereIn('status', Reservation::BLOCKING_STATUSES)
                    ->where('check_in_date', '<', $checkOut->toDateString())
                    ->where('check_out_date', '>', $checkIn->toDateString());
            });
    }

    public function countAvailable(Carbon $checkIn, Carbon $checkOut, ?int $roomTypeId = null): int
    {
        return $this->availableRoomsQuery($checkIn, $checkOut, $roomTypeId)->count();
    }
}
