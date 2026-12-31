<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\Room;
use App\Models\TaxCategory;
use App\Services\Folio\CheckInService;
use App\Services\Folio\CheckOutService;
use App\Services\Folio\FolioService;
use App\Services\Reservations\ReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class FrontOfficeFolioTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->receptionist = $this->makeUserWithRole('Receptionist');
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        // Tarif 0% menjaga angka folio uji tetap sederhana. Perhitungan 10% diuji di TaxTest.
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
    }

    /** Reservasi aktif untuk hari ini (2 malam, tarif 1.000.000). */
    private function todayReservation(string $roomNumber = '501', int $checkInOffset = 0): Reservation
    {
        $type = $this->makeRoomType('DLX', 1000000);
        $room = $this->makeRoom($type, $roomNumber);

        return app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->addDays($checkInOffset)->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays($checkInOffset + 2)->toDateString(),
            'rate_per_night' => 1000000,
        ], $this->receptionist);
    }

    public function test_check_in_mengubah_kamar_terisi_dan_membuka_folio_tanpa_biaya_kamar(): void
    {
        $reservation = $this->todayReservation('501');

        app(CheckInService::class)->checkIn($reservation, $this->receptionist);

        $reservation->refresh();
        $this->assertSame(Reservation::CHECKED_IN, $reservation->status);
        $this->assertSame(Room::OCCUPIED, $reservation->room->refresh()->status);

        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        $this->assertSame('0.00', $folio->balance());
        $this->assertSame(0, $folio->entries()->count());
    }

    public function test_check_in_ditolak_jika_kamar_belum_siap(): void
    {
        $reservation = $this->todayReservation('502');
        $reservation->room->update(['status' => Room::VACANT_DIRTY]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('belum siap');

        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
    }

    public function test_check_in_ditolak_sebelum_tanggal_masuk(): void
    {
        $reservation = $this->todayReservation('503', checkInOffset: 3);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('belum dapat dilakukan');

        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
    }

    public function test_check_out_ditolak_saat_tagihan_belum_lunas(): void
    {
        $reservation = $this->todayReservation('504');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Tagihan belum lunas');

        app(CheckOutService::class)->checkOut($reservation->refresh(), $this->receptionist);
    }

    public function test_check_out_ditolak_saat_kelebihan_bayar(): void
    {
        $reservation = $this->todayReservation('505');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();

        app(FolioService::class)->post($folio, 'payment', 'payment', 'Lunas', '2500000', $this->receptionist, 'cash');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('kelebihan bayar');

        app(CheckOutService::class)->checkOut($reservation->refresh(), $this->receptionist);
    }

    public function test_check_out_berhasil_setelah_lunas_dan_kamar_menjadi_kotor(): void
    {
        $reservation = $this->todayReservation('506');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();

        app(FolioService::class)->post($folio, 'payment', 'payment', 'Pelunasan', '2000000', $this->receptionist, 'card');

        // Kartu aktif tamu harus ditandai kedaluwarsa saat check-out.
        $card = RfidCard::create([
            'reference_hash' => hash('sha256', 'SIM-TEST-506'),
            'reference_encrypted' => 'SIM-TEST-506',
            'reference_masked' => '****0506',
            'status' => RfidCard::ACTIVE,
            'reservation_id' => $reservation->id,
            'room_id' => $reservation->room_id,
            'is_simulation' => true,
        ]);

        app(CheckOutService::class)->checkOut($reservation->refresh(), $this->receptionist);

        $this->assertSame(Reservation::CHECKED_OUT, $reservation->refresh()->status);
        $this->assertSame(Room::VACANT_DIRTY, $reservation->room->refresh()->status);
        $this->assertSame(Folio::CLOSED, $folio->refresh()->status);
        $this->assertSame(RfidCard::EXPIRED, $card->refresh()->status);
    }

    public function test_pembalikan_mengurangi_tagihan_tanpa_menghapus_entri_asal(): void
    {
        $reservation = $this->todayReservation('507');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();

        $charge = FolioEntry::where('folio_id', $folio->id)->where('type', 'charge')->firstOrFail();
        app(FolioService::class)->reverse($charge, $this->receptionist, 'Salah input malam');

        $this->assertSame('1000000.00', $folio->refresh()->balance());
        $this->assertSame(3, FolioEntry::where('folio_id', $folio->id)->count());
    }

    public function test_entri_tidak_dapat_dibalik_dua_kali(): void
    {
        $reservation = $this->todayReservation('508');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        $charge = FolioEntry::where('folio_id', $folio->id)->where('type', 'charge')->firstOrFail();

        $this->expectException(BusinessRuleException::class);

        app(FolioService::class)->reverse($charge, $this->receptionist, 'pertama');
        app(FolioService::class)->reverse($charge->refresh(), $this->receptionist, 'kedua');
    }

    public function test_database_menolak_perubahan_dan_penghapusan_entri_folio(): void
    {
        $reservation = $this->todayReservation('509');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        $entryId = FolioEntry::where('folio_id', $folio->id)->value('id');

        try {
            DB::table('folio_entries')->where('id', $entryId)->update(['amount' => 1]);
            $this->fail('Pembaruan langsung seharusnya ditolak oleh trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tidak boleh diubah', $e->getMessage());
        }
    }

    public function test_tidak_dapat_memposting_entri_setelah_folio_ditutup(): void
    {
        $reservation = $this->todayReservation('510');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        app(FolioService::class)->post($folio, 'payment', 'payment', 'Lunas', '2000000', $this->receptionist, 'cash');
        app(CheckOutService::class)->checkOut($reservation->refresh(), $this->receptionist);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('ditutup');

        app(FolioService::class)->post($folio->refresh(), 'charge', 'restaurant', 'Makan malam', '150000', $this->receptionist);
    }

    public function test_tagihan_belum_lunas_masuk_hitungan_folio_terbuka(): void
    {
        $reservation = $this->todayReservation('511');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        app(FolioService::class)->post($folio, 'payment', 'payment', 'Uang muka', '500000', $this->receptionist, 'cash');

        $this->assertSame('1500000.00', app(FolioService::class)->outstandingTotal());
    }

    public function test_pembayaran_wajib_menyebutkan_metode(): void
    {
        $reservation = $this->todayReservation('512');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Metode pembayaran');

        app(FolioService::class)->post($folio, 'payment', 'payment', 'Tanpa metode', '100000', $this->receptionist);
    }

    public function test_check_out_menyimpan_tanggal_keluar_aktual(): void
    {
        $reservation = $this->todayReservation('511');
        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        app(FolioService::class)->post($folio, 'payment', 'payment', 'Lunas', '2000000', $this->receptionist, 'cash');

        app(CheckOutService::class)->checkOut($reservation->refresh(), $this->receptionist);

        $this->assertSame(
            Carbon::now('Asia/Jakarta')->toDateString(),
            $reservation->refresh()->actual_check_out_date->toDateString(),
        );
    }
}
