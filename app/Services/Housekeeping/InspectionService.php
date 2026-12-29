<?php

namespace App\Services\Housekeeping;

use App\Exceptions\BusinessRuleException;
use App\Models\HousekeepingTask;
use App\Models\InspectionPhoto;
use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class InspectionService
{
    /** Disk privat tempat foto inspeksi disimpan. */
    public const DISK = 'local';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoomStatusService $rooms,
    ) {
    }

    /**
     * Mencatat hasil inspeksi. Setiap inspeksi wajib disertai foto sebagai bukti.
     * Inspektur tidak boleh memeriksa kamar yang dibersihkannya sendiri.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function record(HousekeepingTask $task, User $inspector, string $result, ?string $remarks, array $photos): RoomInspection
    {
        if (! $inspector->can('housekeeping.inspect')) {
            throw new BusinessRuleException('Anda tidak berwenang melakukan inspeksi kamar.');
        }

        if ($task->assigned_to === $inspector->id) {
            throw new BusinessRuleException('Inspeksi tidak boleh dilakukan oleh staf yang membersihkan kamar tersebut.');
        }

        if ($task->status !== HousekeepingTask::STATUS_AWAITING_INSPECTION) {
            throw new BusinessRuleException('Kamar belum ditandai selesai dibersihkan sehingga belum dapat diinspeksi.');
        }

        if (! in_array($result, [RoomInspection::RESULT_PASSED, RoomInspection::RESULT_FAILED], true)) {
            throw new BusinessRuleException('Hasil inspeksi tidak dikenal.');
        }

        if ($result === RoomInspection::RESULT_FAILED && blank($remarks)) {
            throw new BusinessRuleException('Inspeksi yang gagal wajib disertai catatan temuan.');
        }

        if (count($photos) === 0) {
            throw new BusinessRuleException('Inspeksi wajib disertai minimal satu foto kamar.');
        }

        $room = $task->room;
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($task, $room, $inspector, $result, $remarks, $photos, &$storedPaths) {
                $inspection = RoomInspection::create([
                    'housekeeping_task_id' => $task->id,
                    'room_id' => $room->id,
                    'inspector_id' => $inspector->id,
                    'result' => $result,
                    'remarks' => $remarks,
                    'inspected_at' => now(),
                ]);

                foreach ($photos as $file) {
                    $path = $file->storeAs(
                        'inspections/'.$task->id,
                        Str::uuid()->toString().'.'.$file->extension(),
                        self::DISK,
                    );
                    $storedPaths[] = $path;

                    InspectionPhoto::create([
                        'room_inspection_id' => $inspection->id,
                        'path' => $path,
                        'mime_type' => $file->getMimeType(),
                        'size_bytes' => $file->getSize(),
                        'uploaded_by' => $inspector->id,
                    ]);
                }

                if ($result === RoomInspection::RESULT_PASSED) {
                    $this->rooms->transition($room, Room::INSPECTED_READY, $inspector, 'Inspeksi lolos');
                    $task->update(['status' => HousekeepingTask::STATUS_COMPLETED, 'completed_at' => now()]);
                } else {
                    // Temuan dikembalikan ke staf. Kamar tetap Sedang Dibersihkan.
                    $task->update(['status' => HousekeepingTask::STATUS_IN_PROGRESS, 'cleaned_at' => null]);
                }

                $this->audit->log('housekeeping.inspection_recorded', $inspection, [
                    'room' => $room->number,
                    'result' => $result,
                    'photos' => count($photos),
                    'by' => $inspector->name,
                ]);

                return $inspection;
            });
        } catch (\Throwable $e) {
            // Bila transaksi gagal, foto yang sudah tersimpan dihapus agar tidak menjadi yatim.
            Storage::disk(self::DISK)->delete($storedPaths);

            throw $e;
        }
    }
}
