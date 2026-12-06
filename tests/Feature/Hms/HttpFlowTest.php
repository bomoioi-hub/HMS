<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\RfidCard;
use App\Services\Reservations\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class HttpFlowTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
    }

    public function test_pendaftaran_publik_sudah_dinonaktifkan(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_housekeeping_staff_tidak_dapat_membuka_modul_rfid(): void
    {
        $staff = $this->makeUserWithRole('Housekeeping Staff');

        $this->actingAs($staff)->get('/rfid')->assertForbidden();
        $this->actingAs($staff)->get('/kamar')->assertOk();
    }

    public function test_akun_nonaktif_diusir_dari_sesi(): void
    {
        $user = $this->makeUserWithRole('Receptionist');
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_staf_kebersihan_mengubah_status_melalui_formulir(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '401', Room::VACANT_DIRTY);
        $staff = $this->makeUserWithRole('Housekeeping Staff');

        $this->actingAs($staff)
            ->patch("/kamar/{$room->id}/status", ['status' => Room::CLEANING_IN_PROGRESS])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(Room::CLEANING_IN_PROGRESS, $room->refresh()->status);
    }

    public function test_perubahan_status_tidak_valid_menampilkan_pesan_kesalahan(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '402', Room::VACANT_DIRTY);
        $staff = $this->makeUserWithRole('Housekeeping Staff');

        $this->actingAs($staff)
            ->patch("/kamar/{$room->id}/status", ['status' => Room::VACANT_CLEAN])
            ->assertSessionHas('error');

        $this->assertSame(Room::VACANT_DIRTY, $room->refresh()->status);
    }

    public function test_reservasi_bentrok_melalui_formulir_ditolak_dengan_pesan(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '403');
        $receptionist = $this->makeUserWithRole('Receptionist');
        $guest = $this->makeGuest();

        app(ReservationService::class)->create([
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->addDays(10)->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(12)->toDateString(),
        ], $receptionist);

        $this->actingAs($receptionist)
            ->post('/reservasi', [
                'guest_id' => $guest->id,
                'room_id' => $room->id,
                'check_in_date' => now('Asia/Jakarta')->addDays(11)->toDateString(),
                'check_out_date' => now('Asia/Jakarta')->addDays(13)->toDateString(),
                'adults' => 2,
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, Reservation::count());
    }

    public function test_penerbitan_kartu_melalui_formulir_menggunakan_kunci_idempotensi(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '404');
        $receptionist = $this->makeUserWithRole('Receptionist');
        $guest = $this->makeGuest();

        $reservation = app(ReservationService::class)->create([
            'guest_id' => $guest->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->addDays(5)->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(7)->toDateString(),
        ], $receptionist);

        $encoder = $this->makeEncoder();
        $key = (string) \Illuminate\Support\Str::uuid();

        $payload = ['reservation_id' => $reservation->id, 'device_id' => $encoder->id, 'idempotency_key' => $key];

        $this->actingAs($receptionist)->post('/rfid/terbitkan', $payload)->assertRedirect('/rfid');
        // Pengiriman ganda dengan kunci yang sama tidak boleh membuat kartu kedua.
        $this->actingAs($receptionist)->post('/rfid/terbitkan', $payload);

        $this->assertSame(1, RfidCard::count());
    }

    public function test_pencabutan_kartu_hanya_untuk_peran_berwenang(): void
    {
        $receptionist = $this->makeUserWithRole('Receptionist');
        $card = RfidCard::create([
            'reference_hash' => str_repeat('a', 64),
            'reference_encrypted' => 'SIM-XYZ1234',
            'reference_masked' => '****1234',
            'status' => RfidCard::ACTIVE,
            'is_simulation' => true,
        ]);

        $this->actingAs($receptionist)
            ->post("/rfid/{$card->id}/cabut", ['reason' => 'uji', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()])
            ->assertForbidden();

        $this->assertSame(RfidCard::ACTIVE, $card->refresh()->status);
    }
}
