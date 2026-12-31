<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Folio;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Folio\CheckInService;
use App\Services\Reservations\ReservationService;
use App\Services\Reservations\SeasonalRateService;
use App\Services\Reservations\StayChangeService;
use App\Services\Rfid\AutomaticCardIssuance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class StayChangeTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private User $receptionist;

    private RoomType $type;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::HOTEL, '10');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '10');
        $this->receptionist = $this->makeUserWithRole('Receptionist');
        $this->type = $this->makeRoomType('STY', 1000000);
        $this->room = $this->makeRoom($this->type, '801');
    }

    public function test_malam_perpanjangan_dibukukan_per_malam_bukan_saat_diperpanjang(): void
    {
        $reservation = $this->checkedIn();

        $this->actingAs($this->receptionist)
            ->post(route('reservations.extend', $reservation), ['check_out_date' => $this->day(4)])
            ->assertSessionHas('success');

        $this->assertSame($this->day(4), $reservation->refresh()->check_out_date->toDateString());
        $this->assertSame('0.00', $this->balance($reservation));

        // 4 malam × 1.000.000, ditambah service 10%, lalu PBJT 10% atas keduanya.
        $this->postBookedNights($reservation, $this->receptionist);
        $this->assertSame('4840000.00', $this->balance($reservation));
    }

    public function test_perpanjangan_ditolak_jika_kamar_sudah_dipesan_tamu_berikutnya(): void
    {
        $reservation = $this->checkedIn();
        $this->reserve($this->room, 3, 5);
        $before = $this->balance($reservation);

        try {
            app(StayChangeService::class)->extend($reservation, $this->day(4), $this->receptionist);
            $this->fail('Perpanjangan yang bentrok seharusnya ditolak.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('sudah dipesan', $e->getMessage());
        }

        $this->assertSame($this->day(2), $reservation->refresh()->check_out_date->toDateString());
        $this->assertSame($before, $this->balance($reservation));
    }

    public function test_malam_tambahan_dengan_tarif_berbeda_memerlukan_hotel_manager(): void
    {
        $manager = $this->makeUserWithRole('Hotel Manager');
        app(SeasonalRateService::class)->createPeriod($this->type, 'Puncak', $this->day(2), $this->day(5), '1500000', $manager);
        $reservation = $this->checkedIn();

        $this->actingAs($this->receptionist)
            ->post(route('reservations.extend', $reservation), ['check_out_date' => $this->day(3)])
            ->assertSessionHas('error');
        $this->assertSame($this->day(2), $reservation->refresh()->check_out_date->toDateString());

        app(StayChangeService::class)->extend($reservation, $this->day(3), $manager);
        $this->assertSame($this->day(3), $reservation->refresh()->check_out_date->toDateString());
        $this->assertSame('1000000.00', $reservation->rate_per_night);
    }

    public function test_perpanjangan_tidak_dapat_memendekkan_menginap(): void
    {
        $reservation = $this->checkedIn();

        $this->expectException(BusinessRuleException::class);

        app(StayChangeService::class)->extend($reservation, $this->day(1), $this->receptionist);
    }

    public function test_tamu_yang_melewati_tanggal_keluar_dapat_diperpanjang(): void
    {
        $reservation = $this->checkedIn();
        $this->travel(3)->days();

        app(StayChangeService::class)->extend($reservation, $this->day(1), $this->receptionist);

        $this->assertSame($this->day(1), $reservation->refresh()->check_out_date->toDateString());
    }

    public function test_reservasi_terkonfirmasi_dapat_diubah_tanggalnya_tanpa_menyentuh_folio(): void
    {
        $reservation = $this->reserve($this->room, 1, 3);

        $this->actingAs($this->makeUserWithRole('Reservation Officer'))
            ->put(route('reservations.reschedule', $reservation), ['check_in_date' => $this->day(5), 'check_out_date' => $this->day(8)])
            ->assertSessionHas('success');

        $reservation->refresh();
        $this->assertSame([$this->day(5), 3], [$reservation->check_in_date->toDateString(), $reservation->nights()]);
        $this->assertSame(0, Folio::where('reservation_id', $reservation->id)->count());
    }

    public function test_ubah_tanggal_ditolak_untuk_tamu_yang_sudah_check_in(): void
    {
        $this->expectException(BusinessRuleException::class);

        app(StayChangeService::class)->reschedule($this->checkedIn(), $this->day(1), $this->day(3), $this->receptionist);
    }

    public function test_pindah_kamar_memperbarui_status_kedua_kamar_dan_mempertahankan_tagihan(): void
    {
        $reservation = $this->checkedIn();
        $target = $this->makeRoom($this->type, '802');
        $before = $this->balance($reservation);

        $this->actingAs($this->receptionist)
            ->post(route('reservations.move', $reservation), ['room_id' => $target->id, 'reason' => 'AC bocor'])
            ->assertSessionHas('success');

        $this->assertSame($target->id, $reservation->refresh()->room_id);
        $this->assertSame(Room::VACANT_DIRTY, $this->room->refresh()->status);
        $this->assertSame(Room::OCCUPIED, $target->refresh()->status);
        $this->assertSame($before, $this->balance($reservation));
    }

    public function test_pindah_ke_kamar_yang_belum_siap_ditolak(): void
    {
        $reservation = $this->checkedIn();
        $target = $this->makeRoom($this->type, '803', Room::VACANT_DIRTY);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('tidak tersedia');

        app(StayChangeService::class)->moveRoom($reservation, $target->id, 'Permintaan tamu', $this->receptionist);
    }

    public function test_pindah_ke_tipe_lain_memerlukan_hotel_manager(): void
    {
        $reservation = $this->checkedIn();
        $suite = $this->makeRoom($this->makeRoomType('STE', 3000000), '901');

        $this->actingAs($this->receptionist)
            ->post(route('reservations.move', $reservation), ['room_id' => $suite->id, 'reason' => 'Upgrade'])
            ->assertSessionHas('error');
        $this->assertSame($this->room->id, $reservation->refresh()->room_id);

        app(StayChangeService::class)->moveRoom($reservation, $suite->id, 'Upgrade', $this->makeUserWithRole('Hotel Manager'));
        $this->assertSame([$suite->id, '1000000.00'], [$reservation->refresh()->room_id, $reservation->rate_per_night]);
    }

    public function test_petugas_reservasi_tidak_dapat_memindahkan_tamu_yang_menginap(): void
    {
        $reservation = $this->checkedIn();
        $target = $this->makeRoom($this->type, '804');

        $this->actingAs($this->makeUserWithRole('Reservation Officer'))
            ->post(route('reservations.move', $reservation), ['room_id' => $target->id, 'reason' => 'x'])
            ->assertSessionHas('error');

        $this->assertSame($this->room->id, $reservation->refresh()->room_id);
    }

    public function test_kartu_lama_diganti_kartu_untuk_kamar_baru(): void
    {
        $this->makeEncoder();
        $reservation = $this->checkedIn();
        app(AutomaticCardIssuance::class)->issueAfterCheckIn($reservation, $this->receptionist);
        $target = $this->makeRoom($this->type, '805');

        $this->actingAs($this->receptionist)
            ->post(route('reservations.move', $reservation), ['room_id' => $target->id, 'reason' => 'Bising'])
            ->assertSessionMissing('warning');

        $active = RfidCard::where('reservation_id', $reservation->id)->where('status', RfidCard::ACTIVE)->get();
        $this->assertSame([$target->id], $active->pluck('room_id')->all());
        $this->assertSame(1, RfidCard::where('reservation_id', $reservation->id)->where('status', RfidCard::EXPIRED)->count());
    }

    public function test_halaman_ubah_menampilkan_pilihan_sesuai_status(): void
    {
        $this->actingAs($this->receptionist)->get(route('reservations.change', $this->reserve($this->room, 5, 6)))
            ->assertOk()->assertSee('Ubah Tanggal')->assertDontSee('Perpanjang Menginap');
        $this->actingAs($this->receptionist)->get(route('reservations.change', $this->checkedIn()))
            ->assertOk()->assertSee('Perpanjang Menginap')->assertDontSee('Ubah Tanggal');
        $this->actingAs($this->makeUserWithRole('Housekeeping Staff'))->get(route('reservations.change', Reservation::first()))
            ->assertForbidden();
    }

    private function day(int $offset): string
    {
        return now('Asia/Jakarta')->addDays($offset)->toDateString();
    }

    private function reserve(Room $room, int $from, int $to): Reservation
    {
        return app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => $this->day($from),
            'check_out_date' => $this->day($to),
        ], $this->receptionist);
    }

    private function checkedIn(): Reservation
    {
        return app(CheckInService::class)->checkIn($this->reserve($this->room, 0, 2), $this->receptionist);
    }

    private function balance(Reservation $reservation): string
    {
        return Folio::where('reservation_id', $reservation->id)->firstOrFail()->balance();
    }
}
