<?php

namespace App\Services\Housekeeping;

use App\Exceptions\BusinessRuleException;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class HousekeepingTaskService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoomStatusService $rooms,
    ) {
    }

    /**
     * Menugaskan pembersihan kamar kotor kepada seorang staf kebersihan.
     */
    public function assign(Room $room, User $employee, User $actor, ?string $notes = null): HousekeepingTask
    {
        if (! $actor->can('housekeeping.assign')) {
            throw new BusinessRuleException('Anda tidak berwenang menugaskan tugas housekeeping.');
        }

        if ($room->status !== Room::VACANT_DIRTY) {
            throw new BusinessRuleException('Hanya kamar Kosong Kotor yang dapat ditugaskan untuk dibersihkan.');
        }

        if (! $employee->is_active || ! $employee->can('rooms.update_status')) {
            throw new BusinessRuleException('Pengguna yang dipilih tidak memiliki wewenang kebersihan.');
        }

        try {
            return DB::transaction(function () use ($room, $employee, $actor, $notes) {
                $task = HousekeepingTask::create([
                    'room_id' => $room->id,
                    'assigned_to' => $employee->id,
                    'created_by' => $actor->id,
                    'task_type' => 'cleaning',
                    'status' => HousekeepingTask::STATUS_PENDING,
                    'notes' => $notes,
                ]);

                $this->audit->log('housekeeping.task_assigned', $task, [
                    'room' => $room->number,
                    'assignee' => $employee->name,
                    'by' => $actor->name,
                ]);

                return $task;
            });
        } catch (QueryException $e) {
            // 23505: indeks unik tugas terbuka per kamar.
            if ($e->getCode() === '23505') {
                throw new BusinessRuleException('Kamar '.$room->number.' sudah memiliki tugas yang masih terbuka.');
            }

            throw $e;
        }
    }

    /**
     * Staf yang ditugaskan (atau supervisor) memulai pembersihan. Kamar berpindah ke Sedang Dibersihkan.
     */
    public function start(HousekeepingTask $task, User $actor): HousekeepingTask
    {
        $this->authorizeActor($task, $actor);

        if ($task->status !== HousekeepingTask::STATUS_PENDING) {
            throw new BusinessRuleException('Tugas ini tidak dapat dimulai dari status '.$task->statusLabel().'.');
        }

        return DB::transaction(function () use ($task, $actor) {
            $room = $task->room;
            $this->rooms->transition($room, Room::CLEANING_IN_PROGRESS, $actor, 'Pembersihan dimulai');

            $task->update([
                'status' => HousekeepingTask::STATUS_IN_PROGRESS,
                'started_at' => now(),
            ]);

            $this->audit->log('housekeeping.task_started', $task, ['by' => $actor->name]);

            return $task->refresh();
        });
    }

    /**
     * Staf menandai pembersihan selesai. Kamar tetap Sedang Dibersihkan sampai inspeksi lolos.
     */
    public function finishCleaning(HousekeepingTask $task, User $actor): HousekeepingTask
    {
        $this->authorizeActor($task, $actor);

        if ($task->status !== HousekeepingTask::STATUS_IN_PROGRESS) {
            throw new BusinessRuleException('Hanya tugas yang sedang dikerjakan yang dapat ditandai selesai.');
        }

        return DB::transaction(function () use ($task, $actor) {
            $task->update([
                'status' => HousekeepingTask::STATUS_AWAITING_INSPECTION,
                'cleaned_at' => now(),
            ]);

            $this->audit->log('housekeeping.cleaning_finished', $task, ['by' => $actor->name]);

            return $task->refresh();
        });
    }

    private function authorizeActor(HousekeepingTask $task, User $actor): void
    {
        $isAssignee = $task->assigned_to === $actor->id;

        if (! $isAssignee && ! $actor->can('housekeeping.assign')) {
            throw new BusinessRuleException('Tugas ini hanya dapat dikerjakan oleh staf yang ditugaskan.');
        }
    }
}
