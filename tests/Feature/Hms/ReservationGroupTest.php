<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Reservations\ReservationGroupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class ReservationGroupTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->type = $this->makeRoomType('GRP');
    }

    public function test_total_hanya_menghitung_reservasi_aktif_dan_mengabaikan_batal_dan_tidak_datang(): void
    {
        $roomA = $this->makeRoom($this->type, '801', Room::VACANT_CLEAN);
        $roomB = $this->makeRoom($this->type, '802', Room::VACANT_CLEAN);
        $roomC = $this->makeRoom($this->type, '803', Room::VACANT_CLEAN);

        $this->reservation($roomA, '2030-05-01', '2030-05-03', Reservation::CONFIRMED, 'GRP-A', 'KELUARGA-2030');
        $this->reservation($roomB, '2030-05-01', '2030-05-04', Reservation::CHECKED_IN, 'GRP-B', 'KELUARGA-2030');
        $this->reservation($roomC, '2030-05-01', '2030-05-05', Reservation::CANCELLED, 'GRP-C', 'KELUARGA-2030');
        $this->reservation($roomC, '2030-05-10', '2030-05-11', Reservation::NO_SHOW, 'GRP-D', 'KELUARGA-2030');

        $summary = app(ReservationGroupService::class)->summarize('KELUARGA-2030');

        $this->assertCount(4, $summary['reservations']);
        $this->assertSame(
            ['reservations' => 2, 'rooms' => 2, 'room_nights' => 5],
            $summary['totals'],
        );
    }

    public function test_grup_tanpa_reservasi_menghasilkan_total_nol(): void
    {
        $summary = app(ReservationGroupService::class)->summarize('KOSONG-2030');

        $this->assertCount(0, $summary['reservations']);
        $this->assertSame(['reservations' => 0, 'rooms' => 0, 'room_nights' => 0], $summary['totals']);
    }

    public function test_halaman_grup_dapat_dibuka_dan_menampilkan_kode_reservasi(): void
    {
        $room = $this->makeRoom($this->type, '804', Room::VACANT_CLEAN);
        $this->reservation($room, '2030-06-01', '2030-06-02', Reservation::CONFIRMED, 'GRP-E', 'PESTA-2030');

        $this->actingAs($this->makeUserWithRole('Hotel Manager'))
            ->get(route('reservations.group', 'pesta-2030'))
            ->assertOk()
            ->assertSee('GRP-E')
            ->assertSee('PESTA-2030');
    }

    public function test_housekeeping_staff_tidak_dapat_membuka_halaman_grup(): void
    {
        $this->actingAs($this->makeUserWithRole('Housekeeping Staff'))
            ->get(route('reservations.group', 'PESTA-2030'))
            ->assertForbidden();
    }

    public function test_kode_grup_disimpan_huruf_besar_saat_reservasi_dibuat(): void
    {
        $this->makeRoom($this->type, '805', Room::VACANT_CLEAN);
        $guest = $this->makeGuest();
        $checkIn = Carbon::now('Asia/Jakarta')->addDays(10)->toDateString();

        $this->actingAs($this->makeUserWithRole('Hotel Manager'))
            ->post(route('reservations.store'), [
                'guest_id' => $guest->id,
                'room_type_id' => $this->type->id,
                'check_in_date' => $checkIn,
                'check_out_date' => Carbon::parse($checkIn, 'Asia/Jakarta')->addDays(2)->toDateString(),
                'adults' => 2,
                'group_code' => 'rombongan-2030',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', ['group_code' => 'ROMBONGAN-2030']);
    }

    public function test_kode_grup_dengan_karakter_spasi_ditolak(): void
    {
        $guest = $this->makeGuest();
        $checkIn = Carbon::now('Asia/Jakarta')->addDays(10)->toDateString();

        $this->actingAs($this->makeUserWithRole('Hotel Manager'))
            ->post(route('reservations.store'), [
                'guest_id' => $guest->id,
                'room_type_id' => $this->type->id,
                'check_in_date' => $checkIn,
                'check_out_date' => Carbon::parse($checkIn, 'Asia/Jakarta')->addDays(2)->toDateString(),
                'adults' => 2,
                'group_code' => 'rombongan 2030',
            ])
            ->assertSessionHasErrors('group_code');

        $this->assertDatabaseCount('reservations', 0);
    }

    private function reservation(Room $room, string $checkIn, string $checkOut, string $status, string $code, string $groupCode): Reservation
    {
        return Reservation::create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'room_type_id' => $room->room_type_id,
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'adults' => 2,
            'children' => 0,
            'status' => $status,
            'source' => 'corporate',
            'rate_per_night' => '950000.00',
            'code' => $code,
            'group_code' => $groupCode,
        ]);
    }
}
