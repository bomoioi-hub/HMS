<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\Room;
use App\Services\Reservations\ReservationCalendarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class ReservationCalendarTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private Room $room;

    private Carbon $start;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->room = $this->makeRoom($this->makeRoomType('KAL'), '701', Room::VACANT_CLEAN);
        $this->start = Carbon::parse('2030-03-01', 'Asia/Jakarta');
    }

    public function test_reservasi_menempati_malam_mulai_sampai_sebelum_check_out(): void
    {
        $this->reservation('2030-03-02', '2030-03-04', Reservation::CONFIRMED, 'RSV-A');

        $nights = $this->boardNights();

        $this->assertSame(['2030-03-02', '2030-03-03'], array_keys($nights));
        $this->assertSame('RSV-A', $nights['2030-03-02']['code']);
    }

    public function test_malam_check_out_tidak_ditandai_terisi(): void
    {
        $this->reservation('2030-03-01', '2030-03-03', Reservation::CHECKED_IN, 'RSV-B');

        $nights = $this->boardNights();

        $this->assertArrayNotHasKey('2030-03-03', $nights);
        $this->assertArrayHasKey('2030-03-02', $nights);
    }

    public function test_reservasi_yang_check_out_pada_hari_pertama_tidak_tampil(): void
    {
        $this->reservation('2029-12-30', '2030-03-01', Reservation::CHECKED_OUT, 'RSV-C');

        $this->assertSame([], $this->boardNights());
    }

    public function test_reservasi_batal_tidak_tampil(): void
    {
        $this->reservation('2030-03-02', '2030-03-04', Reservation::CANCELLED, 'RSV-D');

        $this->assertSame([], $this->boardNights());
    }

    public function test_reservasi_berstatus_sudah_check_out_tetap_tampil(): void
    {
        $this->reservation('2030-03-02', '2030-03-03', Reservation::CHECKED_OUT, 'RSV-E');

        $this->assertSame('RSV-E', $this->boardNights()['2030-03-02']['code']);
    }

    public function test_halaman_kalender_dapat_dibuka_manajer_hotel(): void
    {
        $this->reservation('2030-03-02', '2030-03-04', Reservation::CONFIRMED, 'RSV-F');

        $this->actingAs($this->makeUserWithRole('Hotel Manager'))
            ->get(route('reservations.calendar', ['tanggal' => '2030-03-01']))
            ->assertOk()
            ->assertSee('RSV-F')
            ->assertSee('701');
    }

    public function test_housekeeping_staff_tidak_dapat_membuka_kalender(): void
    {
        $this->actingAs($this->makeUserWithRole('Housekeeping Staff'))
            ->get(route('reservations.calendar'))
            ->assertForbidden();
    }

    /**
     * @return array<string, array{code: string, status: string}>
     */
    private function boardNights(): array
    {
        $board = app(ReservationCalendarService::class)->forRange($this->start, 7);

        return $board['rooms'][0]['nights'];
    }

    private function reservation(string $checkIn, string $checkOut, string $status, string $code): Reservation
    {
        return Reservation::create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'room_type_id' => $this->room->room_type_id,
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'adults' => 2,
            'children' => 0,
            'status' => $status,
            'source' => 'direct',
            'rate_per_night' => '950000.00',
            'code' => $code,
        ]);
    }
}
