<?php

namespace Tests\Feature\Hms;

use App\Models\Folio;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\TaxCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

/**
 * Alur menginap lengkap lewat rute HTTP asli: reservasi, check-in, pembayaran, dan check-out.
 * Tes ini tidak menjalankan browser. Pengujian tampilan di browser belum dibangun.
 */
class EndToEndStayTest extends TestCase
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
        $this->makeTaxRate(TaxCategory::HOTEL, '10');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');

        $this->room = $this->makeRoom($this->makeRoomType('E2E'), '501', Room::VACANT_CLEAN);
    }

    public function test_alur_menginap_dari_reservasi_sampai_check_out(): void
    {
        $receptionist = $this->makeUserWithRole('Receptionist');
        $this->actingAs($receptionist);

        $this->post(route('reservations.store'), [
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'check_in_date' => Carbon::now('Asia/Jakarta')->toDateString(),
            'check_out_date' => Carbon::now('Asia/Jakarta')->addDays(2)->toDateString(),
            'adults' => 2,
            'source' => 'direct',
        ])->assertSessionHasNoErrors();

        $reservation = Reservation::latest('id')->firstOrFail();

        $this->post(route('reservations.checkin', $reservation))->assertSessionHasNoErrors();
        $this->assertSame(Reservation::CHECKED_IN, $reservation->refresh()->status);
        $this->assertSame(Room::OCCUPIED, $this->room->refresh()->status);

        // Tamu keluar pada hari yang sama, sehingga satu malam dibukukan sebelum dibayar.
        $this->post(route('folio.post-nights', $reservation))->assertSessionHas('success');
        $balance = Folio::where('reservation_id', $reservation->id)->firstOrFail()->balance();
        $this->assertGreaterThan(0, (float) $balance, 'Tagihan kamar dan PBJT seharusnya sudah masuk folio.');

        $this->post(route('folio.post', $reservation), [
            'kind' => 'payment',
            'description' => 'Pelunasan',
            'amount' => $balance,
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->post(route('reservations.checkout', $reservation))->assertSessionHasNoErrors();

        $this->assertSame(Reservation::CHECKED_OUT, $reservation->refresh()->status);
        $this->assertSame(Room::VACANT_DIRTY, $this->room->refresh()->status);
        $this->assertNotNull($reservation->actual_check_out_date);
    }

    public function test_check_out_ditolak_sebelum_tagihan_lunas(): void
    {
        $this->actingAs($this->makeUserWithRole('Receptionist'));

        $reservation = $this->checkedInReservation();

        $this->post(route('reservations.checkout', $reservation))
            ->assertSessionHas('error');

        $this->assertSame(Reservation::CHECKED_IN, $reservation->refresh()->status);
        $this->assertSame(Room::OCCUPIED, $this->room->refresh()->status);
    }

    private function checkedInReservation(): Reservation
    {
        $reservation = Reservation::create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'room_type_id' => $this->room->room_type_id,
            'check_in_date' => Carbon::now('Asia/Jakarta')->toDateString(),
            'check_out_date' => Carbon::now('Asia/Jakarta')->addDays(2)->toDateString(),
            'adults' => 2,
            'children' => 0,
            'status' => Reservation::CONFIRMED,
            'source' => 'direct',
            'rate_per_night' => '950000.00',
            'code' => 'RSV-E2E-'.random_int(1000, 9999),
        ]);

        $this->post(route('reservations.checkin', $reservation))->assertSessionHasNoErrors();

        return $reservation->refresh();
    }
}
