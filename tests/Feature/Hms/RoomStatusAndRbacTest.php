<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Room;
use App\Services\Housekeeping\RoomStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RoomStatusAndRbacTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private RoomStatusService $status;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->status = app(RoomStatusService::class);
    }

    public function test_alur_kebersihan_berjalan_sesuai_urutan(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '201', Room::VACANT_DIRTY);
        $housekeeper = $this->makeUserWithRole('Housekeeping Staff');
        $supervisor = $this->makeUserWithRole('Housekeeping Manager');

        $room = $this->status->transition($room, Room::CLEANING_IN_PROGRESS, $housekeeper);
        $room = $this->status->transition($room, Room::INSPECTED_READY, $housekeeper);
        $room = $this->status->transition($room, Room::VACANT_CLEAN, $supervisor, 'Disetujui untuk dijual');

        $this->assertSame(Room::VACANT_CLEAN, $room->status);
    }

    public function test_kamar_kotor_tidak_boleh_langsung_menjadi_bersih(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '202', Room::VACANT_DIRTY);
        $housekeeper = $this->makeUserWithRole('Housekeeping Staff');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('tidak diizinkan');

        $this->status->transition($room, Room::VACANT_CLEAN, $housekeeper);
    }

    public function test_staf_kebersihan_tidak_dapat_menyetujui_kamar_siap_jual(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '203', Room::INSPECTED_READY);
        $housekeeper = $this->makeUserWithRole('Housekeeping Staff');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('supervisor');

        $this->status->transition($room, Room::VACANT_CLEAN, $housekeeper);
    }

    public function test_izin_per_peran_dibatasi_sesuai_sop(): void
    {
        $receptionist = $this->makeUserWithRole('Receptionist');
        $auditor = $this->makeUserWithRole('Internal Auditor');
        $security = $this->makeUserWithRole('Security Manager');

        $this->assertTrue($receptionist->can('rfid.issue'));
        $this->assertFalse($receptionist->can('rfid.revoke'));
        $this->assertFalse($receptionist->can('hardware.configure'));
        $this->assertFalse($receptionist->can('rooms.approve_ready'));

        $this->assertTrue($auditor->can('audit.view'));
        $this->assertFalse($auditor->can('rfid.issue'));

        $this->assertTrue($security->can('rfid.revoke'));
        $this->assertFalse($security->can('rfid.issue'));
    }

    public function test_super_administrator_memiliki_seluruh_izin(): void
    {
        $admin = $this->makeUserWithRole('Super Administrator');

        $this->assertTrue($admin->can('users.manage'));
        $this->assertTrue($admin->can('hardware.configure'));
        $this->assertTrue($admin->can('rfid.revoke'));
    }

    public function test_akun_nonaktif_tidak_dapat_masuk(): void
    {
        $user = $this->makeUserWithRole('Receptionist');
        $user->update(['is_active' => false]);

        $this->assertFalse($user->canLogin());
    }

    public function test_halaman_dashboard_mengharuskan_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }
}
