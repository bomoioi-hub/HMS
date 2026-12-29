<?php

namespace App\Services\Housekeeping;

use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class RoomStatusService
{
    public function __construct(private readonly AuditLogger $audit) {}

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

        if ($this->requiresReadyApproval($previous, $newStatus) && ! $actor->can('rooms.approve_ready')) {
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

    /**
     * Perubahan status dari Peta Kamar. Status Terisi hanya boleh diatur oleh check-in dan check-out,
     * agar status kamar tidak bertentangan dengan reservasi dan folio.
     */
    public function changeManually(Room $room, string $newStatus, User $actor, ?string $note = null): Room
    {
        return DB::transaction(function () use ($room, $newStatus, $actor, $note) {
            Room::whereKey($room->id)->lockForUpdate()->firstOrFail();
            $room->refresh();

            if ($newStatus === Room::OCCUPIED) {
                throw new BusinessRuleException('Status Terisi hanya diatur melalui proses check-in.');
            }

            $hasInHouseGuest = $room->reservations()->where('status', Reservation::CHECKED_IN)->exists();

            if ($hasInHouseGuest && $newStatus !== Room::OUT_OF_ORDER) {
                throw new BusinessRuleException('Kamar '.$room->number.' masih dihuni tamu. Lakukan check-out terlebih dahulu.');
            }

            return $this->transition($room, $newStatus, $actor, $note);
        });
    }

    /**
     * Pilihan status yang dapat dipilih pengguna di Peta Kamar, dengan aturan yang sama seperti changeManually().
     *
     * @return list<string>
     */
    public function manualOptions(Room $room, User $actor, bool $hasInHouseGuest): array
    {
        return array_values(array_filter(
            Room::TRANSITIONS[$room->status] ?? [],
            fn (string $next): bool => $next !== Room::OCCUPIED
                && (! $hasInHouseGuest || $next === Room::OUT_OF_ORDER)
                && (! $this->requiresReadyApproval($room->status, $next) || $actor->can('rooms.approve_ready')),
        ));
    }

    /** Kamar yang diinspeksi atau rusak menjadi siap jual hanya dengan persetujuan supervisor. */
    private function requiresReadyApproval(string $previous, string $newStatus): bool
    {
        return $newStatus === Room::VACANT_CLEAN
            && in_array($previous, [Room::INSPECTED_READY, Room::OUT_OF_ORDER], true);
    }
}
