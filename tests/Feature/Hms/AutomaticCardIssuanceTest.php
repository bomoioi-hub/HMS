<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\RfidCardIssuance;
use App\Models\Room;
use App\Models\TaxCategory;
use App\Services\Reservations\ReservationService;
use App\Services\Rfid\AutomaticCardIssuance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class AutomaticCardIssuanceTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->receptionist = $this->makeUserWithRole('Receptionist');
        // Tarif 0% menjaga fokus pengujian pada penerbitan kartu, bukan pada perhitungan pajak.
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
    }

    private function confirmedReservation(string $roomNumber = '701'): Reservation
    {
        $type = $this->makeRoomType('DLX', 1000000);
        $room = $this->makeRoom($type, $roomNumber);

        return app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'rate_per_night' => 1000000,
        ], $this->receptionist);
    }

    public function test_check_in_menerbitkan_kartu_simulasi_secara_otomatis(): void
    {
        $this->makeEncoder(true);
        $reservation = $this->confirmedReservation();

        $this->actingAs($this->receptionist)
            ->post(route('reservations.checkin', $reservation))
            ->assertRedirect(route('folio.show', $reservation))
            ->assertSessionHas('success', 'Check-in '.$reservation->code.' berhasil. Kamar ditandai Terisi dan folio telah dibuka. Kartu simulasi diterbitkan otomatis.')
            ->assertSessionMissing('warning');

        $this->assertSame(Reservation::CHECKED_IN, $reservation->refresh()->status);
        $issuance = RfidCardIssuance::where('reservation_id', $reservation->id)->firstOrFail();
        $this->assertSame(RfidCardIssuance::SUCCESS, $issuance->status);
        $this->assertTrue($issuance->is_simulation);
    }

    public function test_tanpa_encoder_check_in_tetap_berhasil_dan_staf_diberi_peringatan(): void
    {
        $reservation = $this->confirmedReservation();

        $this->actingAs($this->receptionist)
            ->post(route('reservations.checkin', $reservation))
            ->assertRedirect()
            ->assertSessionHas('warning')
            ->assertSessionHas('success');

        $this->assertSame(Reservation::CHECKED_IN, $reservation->refresh()->status);
        $this->assertSame(Room::OCCUPIED, $reservation->room->refresh()->status);
        $this->assertDatabaseCount('rfid_card_issuances', 0);
    }

    public function test_encoder_fisik_tidak_pernah_dipakai_otomatis(): void
    {
        $this->makeEncoder(false);
        $reservation = $this->confirmedReservation();

        $result = app(AutomaticCardIssuance::class)->issueAfterCheckIn($reservation, $this->receptionist);

        $this->assertFalse($result['issued']);
        $this->assertStringContainsString('encoder simulasi', $result['message']);
        $this->assertDatabaseCount('rfid_card_issuances', 0);
    }

    public function test_pengguna_tanpa_izin_kartu_tidak_menerbitkan_otomatis(): void
    {
        $this->makeEncoder(true);
        $reservation = $this->confirmedReservation();
        $housekeeper = $this->makeUserWithRole('Housekeeping Staff');

        $result = app(AutomaticCardIssuance::class)->issueAfterCheckIn($reservation, $housekeeper);

        $this->assertFalse($result['issued']);
        $this->assertStringContainsString('tidak berwenang', $result['message']);
        $this->assertDatabaseCount('rfid_card_issuances', 0);
    }
}
