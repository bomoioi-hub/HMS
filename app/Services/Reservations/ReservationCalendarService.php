<?php

namespace App\Services\Reservations;

use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Support\Carbon;

/**
 * Menyusun papan kalender kamar: setiap baris kamar dan setiap kolom malam. Sebuah malam
 * dihitung ditempati jika reservasi menginap pada malam tersebut. Malam check-out tidak
 * dihitung, sesuai rentang [) yang dipakai pada basis data.
 */
class ReservationCalendarService
{
    /** Status yang tampil di kalender. Reservasi batal dan tidak datang tidak ditampilkan. */
    public const VISIBLE_STATUSES = [
        Reservation::CONFIRMED,
        Reservation::CHECKED_IN,
        Reservation::CHECKED_OUT,
    ];

    /**
     * @return array{dates: list<string>, rooms: list<array{number: string, type: string, nights: array<string, array{code: string, status: string}>}>}
     */
    public function forRange(Carbon $start, int $days): array
    {
        $first = $start->copy()->startOfDay();
        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $first->copy()->addDays($i)->toDateString();
        }

        $lastNight = $first->copy()->addDays($days - 1)->toDateString();
        $rangeEnd = $first->copy()->addDays($days)->toDateString();

        $reservations = Reservation::query()
            ->with('room')
            ->whereIn('status', self::VISIBLE_STATUSES)
            ->whereNotNull('room_id')
            ->whereDate('check_in_date', '<=', $lastNight)
            ->whereDate('check_out_date', '>', $first->toDateString())
            ->get();

        $rooms = Room::query()
            ->with('roomType')
            ->orderBy('number')
            ->get();

        $rows = [];
        foreach ($rooms as $room) {
            $rows[$room->id] = [
                'number' => $room->number,
                'type' => $room->roomType?->name ?? '-',
                'nights' => [],
            ];
        }

        foreach ($reservations as $reservation) {
            if (! isset($rows[$reservation->room_id])) {
                continue;
            }

            $checkIn = $reservation->check_in_date->toDateString();
            $checkOut = $reservation->check_out_date->toDateString();

            foreach ($dates as $date) {
                if ($date >= $checkIn && $date < $checkOut) {
                    $rows[$reservation->room_id]['nights'][$date] = [
                        'code' => $reservation->code,
                        'status' => $reservation->status,
                    ];
                }
            }
        }

        return ['dates' => $dates, 'rooms' => array_values($rows)];
    }
}
