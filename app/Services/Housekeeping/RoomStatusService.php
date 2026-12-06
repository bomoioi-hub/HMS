<?php

namespace App\Services\Housekeeping;

use App\Exceptions\BusinessRuleException;
use App\Models\Room;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class RoomStatusService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Memindahkan status kamar mengikuti tabel transisi di Room::TRANSITIONS.
     * Persetujuan kamar siap jual hanya boleh dilakukan oleh pengguna berwenang.
     */
    public function transition(Room $room, string $newStatus, User $actor, ?string $note = null): Room
    {
        $previous = $room->status;

        if ($previous === $newStatus) {
            throw new BusinessRuleException('Kamar '.$room->number.' sudah berstatus '.$room->statusLabel().'.');
        }

        if (! $room->canTransitionTo($newStatus)) {
            throw new BusinessRuleException(sprintf(
                'Perpindahan dari %s ke %s tidak diizinkan oleh alur kebersihan.',
                Room::STATUS_LABELS[$previous] ?? $previous,
                Room::STATUS_LABELS[$newStatus] ?? $newStatus,
            ));
        }

        // Kamar dari Sudah Diinspeksi ke Kosong Bersih berarti disetujui siap jual.
        if ($previous === Room::INSPECTED_READY && $newStatus === Room::VACANT_CLEAN
            && ! $actor->can('rooms.approve_ready')) {
            throw new BusinessRuleException('Hanya supervisor yang berwenang menyetujui kamar siap jual.');
        }

        return DB::transaction(function () use ($room, $newStatus, $previous, $actor, $note) {
            $room->update(['status' => $newStatus]);

            $this->audit->log('room.status_changed', $room, [
                'from' => $previous,
                'to' => $newStatus,
                'by' => $actor->name,
                'note' => $note,
            ]);

            return $room->refresh();
        });
    }
}
