<?php

namespace Tests\Feature\Hms;

use App\Models\HardwareDevice;
use App\Models\InventoryItem;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\RfidCardIssuance;
use App\Models\Room;
use App\Models\Supplier;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Dashboard\DashboardMetrics;
use App\Services\Reservations\ReservationService;
use App\Services\Rfid\RfidCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class FormInputTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private User $admin;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->admin = $this->makeUserWithRole('Super Administrator');
        $this->room = $this->makeRoom($this->makeRoomType(), '801');
    }

    public function test_halaman_perangkat_tetap_terbuka_setelah_uji_koneksi(): void
    {
        $device = $this->makeEncoder();
        $this->actingAs($this->admin)->post(route('hardware.test', $device))->assertSessionHas('success');

        $this->get(route('hardware.index'))->assertOk()->assertSee($device->name.' — ', false);
    }

    public function test_tanggal_tidak_valid_pada_cek_ketersediaan_menampilkan_pesan(): void
    {
        $this->actingAs($this->admin)
            ->get('/reservasi/baru?check_in_date=bukan-tanggal&check_out_date=2027-01-02')
            ->assertRedirect()
            ->assertSessionHasErrors('check_in_date');
    }

    public function test_tanggal_masuk_kemarin_ditolak_pada_dini_hari_waktu_jakarta(): void
    {
        // 10 Maret 20.00 UTC adalah 11 Maret 03.00 WIB.
        $this->travelTo(Carbon::parse('2027-03-10 20:00:00', 'UTC'));

        $this->actingAs($this->admin)
            ->post(route('reservations.store'), $this->reservationInput(['check_in_date' => '2027-03-10', 'check_out_date' => '2027-03-12']))
            ->assertSessionHasErrors('check_in_date');

        $this->assertSame(0, Reservation::count());
    }

    public function test_tarif_di_luar_kapasitas_kolom_ditolak_validasi(): void
    {
        $this->actingAs($this->admin)
            ->post(route('reservations.store'), $this->reservationInput(['rate_per_night' => '99999999999999999']))
            ->assertSessionHasErrors('rate_per_night');
    }

    public function test_kode_barang_ganda_ditolak_dengan_pesan(): void
    {
        InventoryItem::factory()->create(['code' => 'SABUN']);

        $this->actingAs($this->admin)
            ->post(route('inventory.items.store'), ['code' => 'SABUN', 'name' => 'Sabun', 'unit' => 'pcs'])
            ->assertSessionHasErrors('code');
    }

    public function test_kode_pemasok_ganda_ditolak_dengan_pesan(): void
    {
        Supplier::factory()->create(['code' => 'PMS-01']);

        $this->actingAs($this->admin)
            ->post(route('suppliers.store'), ['code' => 'PMS-01', 'name' => 'Pemasok'])
            ->assertSessionHasErrors('code');
    }

    public function test_masa_berlaku_kartu_mengikuti_jam_hotel_setelah_dibaca_ulang(): void
    {
        $card = $this->issueCard();

        $this->assertSame('2027-05-01 14:00', $card->valid_from->timezone('Asia/Jakarta')->format('Y-m-d H:i'));
        $this->assertSame('2027-05-03 12:00', $card->valid_until->timezone('Asia/Jakarta')->format('Y-m-d H:i'));
    }

    public function test_kegagalan_kartu_dini_hari_dihitung_pada_hari_yang_benar_di_dasbor(): void
    {
        // 02.00 WIB tanggal 11, tersimpan sebagai 19.00 UTC tanggal 10.
        $this->travelTo(Carbon::parse('2027-03-11 02:00:00', 'Asia/Jakarta'));
        RfidCardIssuance::create([
            'room_id' => $this->room->id, 'action' => 'issue', 'status' => RfidCardIssuance::FAILED,
            'idempotency_key' => 'gagal-dini-hari', 'is_simulation' => true,
        ]);

        $this->assertSame(1, app(DashboardMetrics::class)->build()['rfid']['failed_issuances_today']);
    }

    public function test_kartu_dapat_dicabut_dengan_memilih_kunci_dari_halaman_rfid(): void
    {
        $card = $this->issueCard();
        $lock = $this->makeEncoder();
        $lock->update(['category' => 'rfid_lock']);

        $this->actingAs($this->admin)->get(route('rfid.index'))->assertOk()->assertSee('name="lock_device_id"', false);
        $this->revoke($card, $lock)->assertSessionHas('success');

        $this->assertSame(RfidCard::REVOKED, $card->refresh()->status);
    }

    public function test_kunci_simulasi_tidak_dapat_mencabut_kartu_fisik(): void
    {
        $card = $this->issueCard();
        $card->update(['is_simulation' => false]);
        $lock = $this->makeEncoder();
        $lock->update(['category' => 'rfid_lock']);

        $this->revoke($card, $lock)->assertSessionHas('error');

        $this->assertSame(RfidCard::ACTIVE, $card->refresh()->status);
    }

    public function test_pesan_check_in_tetap_tampil_bersama_pesan_kartu(): void
    {
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
        $this->makeEncoder();
        $reservation = $this->reservation(now('Asia/Jakarta')->toDateString(), now('Asia/Jakarta')->addDay()->toDateString());

        $response = $this->actingAs($this->admin)->post(route('reservations.checkin', $reservation));

        $this->assertStringContainsString('Check-in '.$reservation->code.' berhasil', $response->getSession()->get('success'));
        $this->assertStringContainsString('Kartu simulasi diterbitkan', $response->getSession()->get('success'));
    }

    private function revoke(RfidCard $card, HardwareDevice $lock)
    {
        return $this->actingAs($this->admin)->post(route('rfid.revoke', $card), [
            'reason' => 'Kartu hilang', 'lock_device_id' => $lock->id, 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function issueCard(): RfidCard
    {
        $issuance = app(RfidCardService::class)->issue(
            $this->reservation('2027-05-01', '2027-05-03'), $this->makeEncoder(), $this->admin, (string) Str::uuid(),
        );

        return RfidCard::findOrFail($issuance->rfid_card_id);
    }

    private function reservation(string $checkIn, string $checkOut): Reservation
    {
        return app(ReservationService::class)->create(
            ['guest_id' => $this->makeGuest()->id, 'room_id' => $this->room->id, 'check_in_date' => $checkIn, 'check_out_date' => $checkOut],
            $this->admin,
        );
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function reservationInput(array $overrides = []): array
    {
        return $overrides + [
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'check_in_date' => now('Asia/Jakarta')->addDay()->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'adults' => 1,
        ];
    }
}
