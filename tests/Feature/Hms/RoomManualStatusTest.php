<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\TaxCategory;
use App\Services\Folio\CheckInService;
use App\Services\Folio\CheckOutService;
use App\Services\Reservations\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RoomManualStatusTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
        $this->room = $this->makeRoom($this->makeRoomType(), '501');
    }

    public function test_staf_tidak_dapat_melewati_persetujuan_supervisor_lewat_status_rusak(): void
    {
        $staff = $this->makeUserWithRole('Housekeeping Staff');
        $this->room->update(['status' => Room::OUT_OF_ORDER]);

        $this->changeStatus($staff, Room::VACANT_CLEAN)->assertSessionHas('error');
        $this->assertSame(Room::OUT_OF_ORDER, $this->room->refresh()->status);

        $this->changeStatus($this->makeUserWithRole('Housekeeping Manager'), Room::VACANT_CLEAN)->assertSessionHas('success');
        $this->assertSame(Room::VACANT_CLEAN, $this->room->refresh()->status);
    }

    public function test_kamar_tidak_dapat_ditandai_terisi_tanpa_check_in(): void
    {
        $this->changeStatus($this->makeUserWithRole('Housekeeping Staff'), Room::OCCUPIED)->assertSessionHas('error');

        $this->assertSame(Room::VACANT_CLEAN, $this->room->refresh()->status);
    }

    public function test_kamar_yang_masih_dihuni_tidak_dapat_ditandai_kosong(): void
    {
        $this->checkedInReservation();

        $this->changeStatus($this->makeUserWithRole('Housekeeping Staff'), Room::VACANT_DIRTY)->assertSessionHas('error');

        $this->assertSame(Room::OCCUPIED, $this->room->refresh()->status);
    }

    public function test_kamar_berpenghuni_yang_rusak_tetap_dapat_check_out(): void
    {
        $reservation = $this->checkedInReservation();
        $staff = $this->makeUserWithRole('Housekeeping Staff');

        $this->changeStatus($staff, Room::OUT_OF_ORDER)->assertSessionHas('success');
        $this->changeStatus($staff, Room::VACANT_DIRTY)->assertSessionHas('error');

        app(CheckOutService::class)->checkOut($reservation, $this->makeUserWithRole('Receptionist'));

        $this->assertSame(Room::VACANT_DIRTY, $this->room->refresh()->status);
    }

    public function test_check_out_tetap_berhasil_jika_kamar_sudah_terlanjur_berstatus_kotor(): void
    {
        $reservation = $this->checkedInReservation();
        $this->room->update(['status' => Room::VACANT_DIRTY]);

        $reservation = app(CheckOutService::class)->checkOut($reservation, $this->makeUserWithRole('Receptionist'));

        $this->assertSame(Reservation::CHECKED_OUT, $reservation->status);
        $this->assertSame(Room::VACANT_DIRTY, $this->room->refresh()->status);
    }

    private function changeStatus($user, string $status)
    {
        return $this->actingAs($user)->patch(route('rooms.status', $this->room), ['status' => $status]);
    }

    /** Tarif nol membuat saldo folio nol, sehingga check-out tidak memerlukan pembayaran. */
    private function checkedInReservation(): Reservation
    {
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDay()->toDateString(),
            'rate_per_night' => 0,
        ], $this->makeUserWithRole('Hotel Manager'));

        return app(CheckInService::class)->checkIn($reservation, $this->makeUserWithRole('Receptionist'));
    }
}
