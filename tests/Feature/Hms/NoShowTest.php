<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Reservations\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class NoShowTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->room = $this->makeRoom($this->makeRoomType('NSW'), '601', Room::VACANT_CLEAN);
    }

    public function test_reservasi_terkonfirmasi_yang_lewat_tanggal_masuk_ditandai_tidak_datang(): void
    {
        $reservation = $this->reservation(daysFromToday: -2, status: Reservation::CONFIRMED);

        $this->artisan('reservasi:tandai-no-show')->assertExitCode(0);

        $this->assertSame(Reservation::NO_SHOW, $reservation->refresh()->status);
        $this->assertStringContainsString('Tidak datang', (string) $reservation->notes);
    }

    public function test_kamar_bebas_setelah_no_show_dan_dapat_dipesan_ulang(): void
    {
        $this->reservation(daysFromToday: -2, status: Reservation::CONFIRMED);
        $this->artisan('reservasi:tandai-no-show')->assertExitCode(0);

        // Pengganti menginap pada malam -1, yang juga ditempati reservasi lama sebelum ditandai.
        $pengganti = Reservation::create($this->attributes(daysFromToday: -1, status: Reservation::CONFIRMED));

        $this->assertTrue($pengganti->exists);
    }

    public function test_reservasi_yang_belum_lewat_tanggal_masuk_tidak_disentuh(): void
    {
        $hariIni = $this->reservation(daysFromToday: 0, status: Reservation::CONFIRMED);

        $this->artisan('reservasi:tandai-no-show')->assertExitCode(0);

        $this->assertSame(Reservation::CONFIRMED, $hariIni->refresh()->status);
    }

    public function test_tamu_yang_sudah_check_in_tidak_pernah_ditandai(): void
    {
        $reservation = $this->reservation(daysFromToday: -2, status: Reservation::CHECKED_IN);

        $this->artisan('reservasi:tandai-no-show')->assertExitCode(0);

        $this->assertSame(Reservation::CHECKED_IN, $reservation->refresh()->status);
    }

    public function test_layanan_menolak_penandaan_di_luar_aturan(): void
    {
        $belumLewat = $this->reservation(daysFromToday: 0, status: Reservation::CONFIRMED);

        $this->expectException(BusinessRuleException::class);
        app(ReservationService::class)->markNoShow($belumLewat);
    }

    public function test_mode_dry_run_tidak_menulis(): void
    {
        $reservation = $this->reservation(daysFromToday: -2, status: Reservation::CONFIRMED);

        $this->artisan('reservasi:tandai-no-show --dry-run')->assertExitCode(0);

        $this->assertSame(Reservation::CONFIRMED, $reservation->refresh()->status);
    }

    private function reservation(int $daysFromToday, string $status): Reservation
    {
        return Reservation::create($this->attributes($daysFromToday, $status));
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(int $daysFromToday, string $status): array
    {
        $checkIn = Carbon::now('Asia/Jakarta')->addDays($daysFromToday)->toDateString();

        return [
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'room_type_id' => $this->room->room_type_id,
            'check_in_date' => $checkIn,
            'check_out_date' => Carbon::parse($checkIn, 'Asia/Jakarta')->addDays(2)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'status' => $status,
            'source' => 'direct',
            'rate_per_night' => '950000.00',
            'code' => 'RSV-NS-'.random_int(100000, 999999),
        ];
    }
}
