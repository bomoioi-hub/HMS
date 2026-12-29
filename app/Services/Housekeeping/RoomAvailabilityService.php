<?php

namespace App\Services\Housekeeping;

use App\Models\AuditLog;
use App\Models\Room;
use Illuminate\Support\Carbon;

/**
 * Menghitung malam kamar yang tersedia untuk dijual dari riwayat status kamar.
 * Setiap perubahan status tercatat di jejak audit sebagai room.status_changed, dan seluruh
 * perubahan lewat RoomStatusService. Sebuah hari dianggap tidak tersedia jika kamar berstatus
 * Rusak atau Tidak Dipakai pada awal hari (00:00 Asia/Jakarta).
 */
class RoomAvailabilityService
{
    /** @var list<string> */
    private const UNAVAILABLE_STATUSES = [Room::OUT_OF_ORDER, Room::OUT_OF_SERVICE];

    /**
     * Kamar yang dihitung adalah kamar yang sudah ada pada hari terakhir rentang.
     * Kamar tanpa riwayat perubahan dianggap memakai status saat ini sepanjang rentang.
     *
     * @return array{rooms: int, available_room_nights: int}
     */
    public function forPeriod(Carbon $first, Carbon $last): array
    {
        $firstDay = $first->copy()->startOfDay();
        $lastDay = $last->copy()->startOfDay();
        $endOfRange = $lastDay->copy()->addDay()->utc();

        $rooms = Room::query()
            ->where('created_at', '<', $endOfRange)
            ->get(['id', 'status']);

        $historyByRoom = AuditLog::query()
            ->where('action', 'room.status_changed')
            ->where('subject_type', (new Room)->getMorphClass())
            ->whereIn('subject_id', $rooms->pluck('id'))
            ->where('created_at', '<', $endOfRange)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['subject_id', 'created_at', 'context'])
            ->groupBy('subject_id');

        $days = (int) $firstDay->diffInDays($lastDay) + 1;
        $availableNights = 0;

        foreach ($rooms as $room) {
            $history = $historyByRoom->get($room->id, collect());

            // Sebelum perubahan pertama, kamar dianggap berada pada status dari perubahan pertama itu.
            $status = $history->isEmpty()
                ? $room->status
                : ($history->first()->context['from'] ?? $room->status);

            $events = $history->map(fn (AuditLog $log): array => [
                'at' => $log->created_at->getTimestamp(),
                'to' => $log->context['to'] ?? $status,
            ])->values();

            $nextEvent = 0;
            $unavailableNights = 0;

            for ($day = 0; $day < $days; $day++) {
                $dayStart = $firstDay->copy()->addDays($day)->getTimestamp();

                while ($nextEvent < $events->count() && $events[$nextEvent]['at'] < $dayStart) {
                    $status = $events[$nextEvent]['to'];
                    $nextEvent++;
                }

                if (in_array($status, self::UNAVAILABLE_STATUSES, true)) {
                    $unavailableNights++;
                }
            }

            $availableNights += $days - $unavailableNights;
        }

        return [
            'rooms' => $rooms->count(),
            'available_room_nights' => $availableNights,
        ];
    }
}
