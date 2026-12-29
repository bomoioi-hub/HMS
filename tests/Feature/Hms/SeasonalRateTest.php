<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\SeasonalRate;
use App\Services\Reservations\ReservationService;
use App\Services\Reservations\SeasonalRateService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class SeasonalRateTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private SeasonalRateService $rates;

    private ReservationService $reservations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->rates = app(SeasonalRateService::class);
        $this->reservations = app(ReservationService::class);
    }

    public function test_hotel_manager_dapat_membuka_kalender_tarif_sedangkan_resepsionis_tidak(): void
    {
        $this->actingAs($this->makeUserWithRole('Hotel Manager'))
            ->get(route('rates.index'))
            ->assertOk();

        $this->actingAs($this->makeUserWithRole('Receptionist'))
            ->get(route('rates.index'))
            ->assertForbidden();
    }

    public function test_periode_yang_bertabrakan_ditolak_oleh_layanan(): void
    {
        $type = $this->makeRoomType();
        $manager = $this->makeUserWithRole('Hotel Manager');

        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('bertabrakan');

        $this->rates->createPeriod($type, 'Tahun baru', '2027-12-31', '2028-01-02', '1800000', $manager);
    }

    public function test_database_menolak_periode_bertabrakan_walaupun_lapisan_aplikasi_dilewati(): void
    {
        $type = $this->makeRoomType();
        $manager = $this->makeUserWithRole('Hotel Manager');

        SeasonalRate::create([
            'room_type_id' => $type->id,
            'name' => 'Libur',
            'start_date' => '2027-12-20',
            'end_date' => '2027-12-31',
            'rate_per_night' => 1500000,
            'created_by' => $manager->id,
        ]);

        $this->expectException(QueryException::class);

        SeasonalRate::create([
            'room_type_id' => $type->id,
            'name' => 'Tumpang tindih',
            'start_date' => '2027-12-25',
            'end_date' => '2028-01-05',
            'rate_per_night' => 1800000,
            'created_by' => $manager->id,
        ]);
    }

    public function test_reservasi_memakai_tarif_musiman_bila_seluruh_malam_berada_dalam_periode(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '201');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $reservation = $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-12-27',
            'check_out_date' => '2027-12-30',
        ], $this->makeUserWithRole('Receptionist'));

        $this->assertSame('1500000.00', $reservation->fresh()->rate_per_night);
        $this->assertSame('4500000.00', $reservation->fresh()->totalRoomCharge());
    }

    public function test_reservasi_di_luar_musim_memakai_tarif_dasar_tipe_kamar(): void
    {
        $type = $this->makeRoomType('DLX', 950000);
        $room = $this->makeRoom($type, '202');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $reservation = $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-06-01',
            'check_out_date' => '2027-06-03',
        ], $this->makeUserWithRole('Receptionist'));

        $this->assertSame('950000.00', $reservation->fresh()->rate_per_night);
    }

    public function test_menginap_yang_melewati_batas_musim_ditolak_tanpa_tarif_manual(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '203');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Tarif menginap berbeda antar malam');

        // Malam 31 Desember bertarif musiman, malam 1 Januari bertarif dasar.
        $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-12-30',
            'check_out_date' => '2028-01-02',
        ], $this->makeUserWithRole('Hotel Manager'));
    }

    public function test_petugas_tidak_dapat_mengetik_tarif_yang_berbeda_dari_kalender(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '204');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('hanya dapat diubah oleh Hotel Manager');

        $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-12-27',
            'check_out_date' => '2027-12-29',
            'rate_per_night' => 500000,
        ], $this->makeUserWithRole('Receptionist'));
    }

    public function test_petugas_boleh_mengisi_tarif_yang_sama_dengan_kalender(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '205');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $reservation = $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-12-27',
            'check_out_date' => '2027-12-29',
            'rate_per_night' => 1500000,
        ], $this->makeUserWithRole('Receptionist'));

        $this->assertSame('1500000.00', $reservation->fresh()->rate_per_night);
    }

    public function test_hotel_manager_dapat_menetapkan_tarif_manual_untuk_menginap_lintas_musim(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '206');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $reservation = $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-12-30',
            'check_out_date' => '2028-01-02',
            'rate_per_night' => 1200000,
        ], $manager);

        $this->assertSame('1200000.00', $reservation->fresh()->rate_per_night);
    }

    public function test_periode_terbalik_ditolak_pada_formulir(): void
    {
        $type = $this->makeRoomType();
        $manager = $this->makeUserWithRole('Hotel Manager');

        $this->actingAs($manager)
            ->post(route('rates.store'), [
                'room_type_id' => $type->id,
                'name' => 'Salah',
                'start_date' => '2027-12-31',
                'end_date' => '2027-12-20',
                'rate_per_night' => 1500000,
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, SeasonalRate::count());
    }

    public function test_manajer_dapat_memberi_diskon_hingga_50_persen_dari_tarif_kalender(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '207');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $reservation = $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-12-27',
            'check_out_date' => '2027-12-29',
            'discount_percent' => 50,
        ], $manager);

        $this->assertSame('750000.00', $reservation->fresh()->rate_per_night);
        $this->assertSame('50.00', $reservation->fresh()->discount_percent);
    }

    public function test_diskon_di_atas_50_persen_ditolak_oleh_layanan(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '208');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('maksimal 50 persen');

        $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-06-01',
            'check_out_date' => '2027-06-03',
            'discount_percent' => 51,
        ], $this->makeUserWithRole('Hotel Manager'));
    }

    public function test_petugas_tidak_dapat_memberi_diskon(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '209');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('hanya dapat diberikan oleh Hotel Manager');

        $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-06-01',
            'check_out_date' => '2027-06-03',
            'discount_percent' => 10,
        ], $this->makeUserWithRole('Receptionist'));
    }

    public function test_diskon_dan_tarif_manual_tidak_dapat_dipakai_bersamaan(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '210');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('tidak dapat dipakai bersamaan');

        $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-06-01',
            'check_out_date' => '2027-06-03',
            'rate_per_night' => 800000,
            'discount_percent' => 10,
        ], $this->makeUserWithRole('Hotel Manager'));
    }

    public function test_mengubah_periode_tidak_mengubah_tarif_reservasi_yang_sudah_ada(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '211');
        $manager = $this->makeUserWithRole('Hotel Manager');
        $period = $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $reservation = $this->reservations->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-12-27',
            'check_out_date' => '2027-12-29',
        ], $manager);

        $this->rates->updatePeriod($period, 'Libur', '2027-12-20', '2027-12-31', '2000000', $manager);

        $this->assertSame('2000000.00', $period->fresh()->rate_per_night);
        $this->assertSame('1500000.00', $reservation->fresh()->rate_per_night);
    }

    public function test_mengubah_periode_hingga_bertabrakan_ditolak(): void
    {
        $type = $this->makeRoomType();
        $manager = $this->makeUserWithRole('Hotel Manager');
        $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);
        $period = $this->rates->createPeriod($type, 'Awal tahun', '2028-01-05', '2028-01-10', '1100000', $manager);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('bertabrakan');

        $this->rates->updatePeriod($period, 'Awal tahun', '2027-12-25', '2028-01-10', '1100000', $manager);
    }

    public function test_hotel_manager_dapat_menghapus_periode_dan_resepsionis_tidak(): void
    {
        $type = $this->makeRoomType();
        $manager = $this->makeUserWithRole('Hotel Manager');
        $period = $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $this->actingAs($this->makeUserWithRole('Receptionist'))
            ->delete(route('rates.destroy', $period))
            ->assertForbidden();
        $this->assertDatabaseHas('seasonal_rates', ['id' => $period->id]);

        $this->actingAs($manager)
            ->delete(route('rates.destroy', $period))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('seasonal_rates', ['id' => $period->id]);
    }

    public function test_hotel_manager_dapat_mengubah_periode_melalui_formulir(): void
    {
        $type = $this->makeRoomType();
        $manager = $this->makeUserWithRole('Hotel Manager');
        $period = $this->rates->createPeriod($type, 'Libur', '2027-12-20', '2027-12-31', '1500000', $manager);

        $this->actingAs($manager)
            ->put(route('rates.update', $period), [
                'name' => 'Libur akhir tahun',
                'start_date' => '2027-12-20',
                'end_date' => '2027-12-31',
                'rate_per_night' => 1700000,
            ])
            ->assertSessionHas('success');

        $this->assertSame('Libur akhir tahun', $period->fresh()->name);
        $this->assertSame('1700000.00', $period->fresh()->rate_per_night);
    }
}
