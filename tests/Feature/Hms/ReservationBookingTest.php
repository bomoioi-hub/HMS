<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Reservations\ReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class ReservationBookingTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->service = app(ReservationService::class);
    }

    public function test_reservasi_yang_bentrok_ditolak_oleh_layanan(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '101');
        $actor = $this->makeUserWithRole('Receptionist');

        $this->service->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-01-10',
            'check_out_date' => '2027-01-12',
        ], $actor);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('sudah dipesan');

        $this->service->create([
            'guest_id' => $this->makeGuest('Siti')->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-01-11',
            'check_out_date' => '2027-01-13',
        ], $actor);
    }

    public function test_database_menolak_reservasi_bentrok_walaupun_lapisan_aplikasi_dilewati(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '102');
        $guest = $this->makeGuest();

        Reservation::create([
            'code' => 'RSV-TEST-A',
            'guest_id' => $guest->id,
            'room_type_id' => $type->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-02-01',
            'check_out_date' => '2027-02-05',
            'status' => Reservation::CONFIRMED,
            'rate_per_night' => 950000,
        ]);

        // Insert langsung tanpa layanan: constraint PostgreSQL harus tetap menolak.
        $this->expectException(QueryException::class);

        Reservation::create([
            'code' => 'RSV-TEST-B',
            'guest_id' => $guest->id,
            'room_type_id' => $type->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-02-03',
            'check_out_date' => '2027-02-06',
            'status' => Reservation::CONFIRMED,
            'rate_per_night' => 950000,
        ]);
    }

    public function test_tamu_keluar_dan_tamu_masuk_pada_hari_sama_tidak_dianggap_bentrok(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '103');
        $actor = $this->makeUserWithRole('Receptionist');

        $this->service->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-03-01',
            'check_out_date' => '2027-03-03',
        ], $actor);

        $second = $this->service->create([
            'guest_id' => $this->makeGuest('Andi')->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-03-03',
            'check_out_date' => '2027-03-05',
        ], $actor);

        $this->assertSame('2027-03-03', $second->check_in_date->toDateString());
    }

    public function test_sistem_memilih_kamar_kosong_dari_tipe_yang_diminta(): void
    {
        $type = $this->makeRoomType();
        $this->makeRoom($type, '104');
        $this->makeRoom($type, '105');
        $actor = $this->makeUserWithRole('Receptionist');

        $reservation = $this->service->create([
            'guest_id' => $this->makeGuest()->id,
            'room_type_id' => $type->id,
            'check_in_date' => '2027-04-01',
            'check_out_date' => '2027-04-02',
        ], $actor);

        $this->assertSame('104', $reservation->room->number);
        $this->assertSame(1, $reservation->nights());
    }

    public function test_kamar_out_of_order_tidak_dapat_dijual(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '106', Room::OUT_OF_ORDER);
        $actor = $this->makeUserWithRole('Receptionist');

        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-05-01',
            'check_out_date' => '2027-05-02',
        ], $actor);
    }

    public function test_reservasi_yang_sudah_check_in_tidak_bisa_dibatalkan(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '107');
        $actor = $this->makeUserWithRole('Receptionist');

        $reservation = $this->service->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-06-01',
            'check_out_date' => '2027-06-02',
        ], $actor);

        $reservation->update(['status' => Reservation::CHECKED_IN]);

        $this->expectException(BusinessRuleException::class);
        $this->service->cancel($reservation->refresh(), $actor, 'uji');
    }

    public function test_tanggal_check_out_harus_setelah_check_in(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '108');
        $actor = $this->makeUserWithRole('Receptionist');

        $this->expectException(BusinessRuleException::class);

        $this->service->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-07-05',
            'check_out_date' => '2027-07-05',
        ], $actor);
    }
}
