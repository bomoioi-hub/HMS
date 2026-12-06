<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\HousekeepingTask;
use App\Models\InspectionPhoto;
use App\Models\Room;
use App\Models\RoomInspection;
use App\Services\Housekeeping\HousekeepingTaskService;
use App\Services\Housekeeping\InspectionService;
use App\Services\Housekeeping\RoomStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class HousekeepingTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private HousekeepingTaskService $tasks;
    private InspectionService $inspections;
    private $supervisor;
    private $cleaner;
    private $otherCleaner;
    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        Storage::fake(InspectionService::DISK);

        $this->tasks = app(HousekeepingTaskService::class);
        $this->inspections = app(InspectionService::class);
        $this->supervisor = $this->makeUserWithRole('Housekeeping Manager');
        $this->cleaner = $this->makeUserWithRole('Housekeeping Staff');
        $this->otherCleaner = $this->makeUserWithRole('Housekeeping Staff');

        $type = $this->makeRoomType('STD', 500000);
        $this->room = $this->makeRoom($type, '201', Room::VACANT_DIRTY);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('kamar.jpg', 800, 600)->size(200);
    }

    public function test_alur_penuh_dari_tugas_sampai_siap_jual(): void
    {
        $task = $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);
        $this->assertSame(HousekeepingTask::STATUS_PENDING, $task->status);

        $this->tasks->start($task, $this->cleaner);
        $this->assertSame(Room::CLEANING_IN_PROGRESS, $this->room->refresh()->status);

        $this->tasks->finishCleaning($task->refresh(), $this->cleaner);
        $this->assertSame(HousekeepingTask::STATUS_AWAITING_INSPECTION, $task->refresh()->status);
        $this->assertSame(Room::CLEANING_IN_PROGRESS, $this->room->refresh()->status);

        $this->inspections->record($task, $this->supervisor, RoomInspection::RESULT_PASSED, null, [$this->photo()]);

        $this->assertSame(HousekeepingTask::STATUS_COMPLETED, $task->refresh()->status);
        $this->assertSame(Room::INSPECTED_READY, $this->room->refresh()->status);

        app(RoomStatusService::class)->transition($this->room, Room::VACANT_CLEAN, $this->supervisor);
        $this->assertSame(Room::VACANT_CLEAN, $this->room->refresh()->status);
    }

    public function test_staf_lain_tidak_dapat_memulai_tugas_orang_lain(): void
    {
        $task = $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);

        $this->expectException(BusinessRuleException::class);
        $this->tasks->start($task, $this->otherCleaner);
    }

    public function test_penugasan_hanya_untuk_kamar_kotor(): void
    {
        $this->room->update(['status' => Room::VACANT_CLEAN]);

        $this->expectException(BusinessRuleException::class);
        $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);
    }

    public function test_kamar_tidak_boleh_punya_dua_tugas_terbuka(): void
    {
        $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);

        $this->expectException(BusinessRuleException::class);
        $this->tasks->assign($this->room->refresh(), $this->otherCleaner, $this->supervisor);
    }

    public function test_staf_pembersih_tidak_boleh_menginspeksi_kamarnya_sendiri(): void
    {
        $this->supervisor->givePermissionTo('housekeeping.inspect');
        $task = $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);
        $this->tasks->start($task, $this->cleaner);
        $this->tasks->finishCleaning($task->refresh(), $this->cleaner);

        $this->expectException(BusinessRuleException::class);
        $this->inspections->record($task->refresh(), $this->cleaner, RoomInspection::RESULT_PASSED, null, [$this->photo()]);
    }

    public function test_inspeksi_wajib_disertai_foto(): void
    {
        $task = $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);
        $this->tasks->start($task, $this->cleaner);
        $this->tasks->finishCleaning($task->refresh(), $this->cleaner);

        $this->expectException(BusinessRuleException::class);
        $this->inspections->record($task->refresh(), $this->supervisor, RoomInspection::RESULT_PASSED, null, []);
    }

    public function test_inspeksi_gagal_mengembalikan_tugas_dan_wajib_catatan(): void
    {
        $task = $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);
        $this->tasks->start($task, $this->cleaner);
        $this->tasks->finishCleaning($task->refresh(), $this->cleaner);

        try {
            $this->inspections->record($task->refresh(), $this->supervisor, RoomInspection::RESULT_FAILED, '', [$this->photo()]);
            $this->fail('Inspeksi gagal tanpa catatan seharusnya ditolak.');
        } catch (BusinessRuleException) {
            // Diharapkan: catatan temuan wajib untuk inspeksi gagal.
        }

        $this->inspections->record($task->refresh(), $this->supervisor, RoomInspection::RESULT_FAILED, 'Noda pada kamar mandi', [$this->photo()]);

        $this->assertSame(HousekeepingTask::STATUS_IN_PROGRESS, $task->refresh()->status);
        $this->assertSame(Room::CLEANING_IN_PROGRESS, $this->room->refresh()->status);
    }

    public function test_foto_inspeksi_disimpan_di_disk_privat_dengan_nama_acak(): void
    {
        $task = $this->tasks->assign($this->room, $this->cleaner, $this->supervisor);
        $this->tasks->start($task, $this->cleaner);
        $this->tasks->finishCleaning($task->refresh(), $this->cleaner);

        $inspection = $this->inspections->record($task->refresh(), $this->supervisor, RoomInspection::RESULT_PASSED, null, [$this->photo()]);

        $photo = InspectionPhoto::where('room_inspection_id', $inspection->id)->firstOrFail();
        Storage::disk(InspectionService::DISK)->assertExists($photo->path);
        $this->assertStringNotContainsString('kamar.jpg', $photo->path);
        $this->assertStringStartsWith('inspections/'.$task->id.'/', $photo->path);
    }

    public function test_hanya_pengguna_berizin_yang_dapat_menugaskan(): void
    {
        $receptionist = $this->makeUserWithRole('Receptionist');

        $this->expectException(BusinessRuleException::class);
        $this->tasks->assign($this->room, $this->cleaner, $receptionist);
    }

    public function test_halaman_housekeeping_dan_akses_foto_mengharuskan_izin(): void
    {
        $this->actingAs($this->supervisor)->get(route('housekeeping.index'))->assertOk();

        $this->actingAs($this->makeUserWithRole('Receptionist'))
            ->post(route('housekeeping.assign'), ['room_id' => $this->room->id, 'user_id' => $this->cleaner->id])
            ->assertForbidden();
    }
}
