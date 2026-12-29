<?php

namespace App\Services\Housekeeping;

use App\Exceptions\BusinessRuleException;
use App\Models\LostItem;
use App\Models\Room;
use App\Models\RoomIssue;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Pemeliharaan, selisih kamar, dan barang temuan. Pencatatan tidak mengubah status kamar
 * secara otomatis; supervisor memutuskan apakah kamar perlu ditandai Out of Order.
 */
class RoomIssueService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function reportIssue(Room $room, string $type, string $description, User $reporter): RoomIssue
    {
        if (! array_key_exists($type, RoomIssue::TYPE_LABELS)) {
            throw new BusinessRuleException('Jenis masalah kamar tidak dikenal.');
        }

        return DB::transaction(function () use ($room, $type, $description, $reporter) {
            $issue = RoomIssue::create([
                'room_id' => $room->id,
                'issue_type' => $type,
                'description' => $description,
                'status' => RoomIssue::STATUS_OPEN,
                'reported_by' => $reporter->id,
            ]);

            $this->audit->log('room_issue.reported', $issue, [
                'room' => $room->number,
                'type' => $type,
                'by' => $reporter->name,
            ]);

            return $issue;
        });
    }

    public function resolveIssue(RoomIssue $issue, User $actor, ?string $note): RoomIssue
    {
        if (! $actor->can('housekeeping.assign')) {
            throw new BusinessRuleException('Hanya supervisor yang dapat menutup masalah kamar.');
        }

        if ($issue->status !== RoomIssue::STATUS_OPEN) {
            throw new BusinessRuleException('Masalah ini sudah ditutup.');
        }

        return DB::transaction(function () use ($issue, $actor, $note) {
            $issue->update([
                'status' => RoomIssue::STATUS_RESOLVED,
                'resolved_by' => $actor->id,
                'resolution_note' => $note,
                'resolved_at' => now(),
            ]);

            $this->audit->log('room_issue.resolved', $issue, ['by' => $actor->name]);

            return $issue->refresh();
        });
    }

    public function registerLostItem(?Room $room, string $description, ?string $locationNote, User $finder): LostItem
    {
        return DB::transaction(function () use ($room, $description, $locationNote, $finder) {
            $item = LostItem::create([
                'room_id' => $room?->id,
                'description' => $description,
                'location_note' => $locationNote,
                'status' => LostItem::STATUS_STORED,
                'found_by' => $finder->id,
                'found_at' => now(),
            ]);

            $this->audit->log('lost_item.registered', $item, ['by' => $finder->name]);

            return $item;
        });
    }

    /**
     * Barang hanya boleh diserahkan kepada pengambil yang namanya dicatat, dan hanya oleh supervisor.
     */
    public function releaseLostItem(LostItem $item, string $claimantName, User $actor): LostItem
    {
        if (! $actor->can('housekeeping.assign')) {
            throw new BusinessRuleException('Hanya supervisor yang dapat menyerahkan barang temuan.');
        }

        if ($item->status !== LostItem::STATUS_STORED) {
            throw new BusinessRuleException('Barang ini sudah diserahkan atau dimusnahkan.');
        }

        return DB::transaction(function () use ($item, $claimantName, $actor) {
            $item->update([
                'status' => LostItem::STATUS_RELEASED,
                'claimed_by_name' => $claimantName,
                'released_by' => $actor->id,
                'released_at' => now(),
            ]);

            $this->audit->log('lost_item.released', $item, ['by' => $actor->name]);

            return $item->refresh();
        });
    }
}
