<?php

namespace App\Services\Housekeeping;

use App\Exceptions\BusinessRuleException;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\RoomTypeSupply;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * Mencatat pemakaian linen dan perlengkapan standar saat satu tugas pembersihan dikerjakan.
 * Kebutuhan per tipe kamar disimpan sebagai data dan dapat diubah tanpa mengubah kode.
 */
class RoomSupplyService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Semua barang dicatat dalam satu transaksi: jika satu barang stoknya tidak cukup,
     * seluruh pencatatan dibatalkan dan tidak ada pemakaian yang tertinggal setengah jalan.
     *
     * @return int jumlah jenis barang yang dicatat
     *
     * @throws BusinessRuleException
     */
    public function recordCleaningSupplies(HousekeepingTask $task, User $actor): int
    {
        $isAssignee = $task->assigned_to === $actor->id;

        if (! $isAssignee && ! $actor->can('housekeeping.assign')) {
            throw new BusinessRuleException('Linen hanya dapat dicatat oleh staf yang ditugaskan.');
        }

        if ($task->status !== HousekeepingTask::STATUS_IN_PROGRESS) {
            throw new BusinessRuleException('Linen hanya dapat dicatat saat tugas sedang dikerjakan.');
        }

        return DB::transaction(function () use ($task, $actor) {
            $locked = HousekeepingTask::whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($locked->supplies_recorded_at !== null) {
                throw new BusinessRuleException('Pemakaian linen untuk tugas ini sudah tercatat.');
            }

            $room = Room::findOrFail($locked->room_id);
            $supplies = RoomTypeSupply::with('item')
                ->where('room_type_id', $room->room_type_id)
                ->get();

            if ($supplies->isEmpty()) {
                throw new BusinessRuleException('Belum ada kebutuhan linen yang ditetapkan untuk tipe kamar '.$room->number.'.');
            }

            foreach ($supplies as $supply) {
                $this->inventory->issueForCleaning(
                    $supply->item,
                    $supply->quantity_per_clean,
                    $actor,
                    $room,
                    'Pembersihan kamar '.$room->number,
                );
            }

            $locked->update(['supplies_recorded_at' => now()]);

            $this->audit->log('housekeeping.supplies_recorded', $locked, [
                'room' => $room->number,
                'lines' => $supplies->count(),
            ]);

            return $supplies->count();
        });
    }
}
