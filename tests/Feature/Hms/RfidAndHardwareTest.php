<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\HardwareVendor;
use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\RfidCardIssuance;
use App\Services\Hardware\Exceptions\HardwareException;
use App\Services\Hardware\HardwareManager;
use App\Services\Reservations\ReservationService;
use App\Services\Rfid\RfidCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RfidAndHardwareTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private RfidCardService $cards;

    private HardwareManager $hardware;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->cards = app(RfidCardService::class);
        $this->hardware = app(HardwareManager::class);

        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '301');
        $actor = $this->makeUserWithRole('Receptionist');

        $this->reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-08-10',
            'check_out_date' => '2027-08-12',
        ], $actor);
    }

    public function test_penerbitan_simulasi_berhasil_dan_ditandai_simulasi(): void
    {
        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(simulation: true),
            $this->makeUserWithRole('Receptionist'),
            'idem-sukses-1',
        );

        $this->assertSame(RfidCardIssuance::SUCCESS, $issuance->status);
        $this->assertTrue($issuance->is_simulation);

        $card = RfidCard::findOrFail($issuance->rfid_card_id);
        $this->assertSame(RfidCard::ACTIVE, $card->status);
        $this->assertTrue($card->is_simulation);
        $this->assertStringStartsWith('****', $card->reference_masked);
    }

    public function test_referensi_kartu_tersimpan_terenkripsi_di_database(): void
    {
        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-enkripsi-1',
        );

        $card = RfidCard::findOrFail($issuance->rfid_card_id);
        $raw = \DB::table('rfid_cards')->where('id', $card->id)->value('reference_encrypted');

        $this->assertNotSame($card->reference_encrypted, $raw, 'Nilai mentah di database tidak boleh berupa teks biasa.');
        $this->assertStringNotContainsString('SIM-', (string) $raw);
    }

    public function test_kegagalan_encoding_tidak_membuat_kartu_aktif(): void
    {
        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-gagal-1',
            simulateFailure: true,
        );

        $this->assertSame(RfidCardIssuance::FAILED, $issuance->status);
        $this->assertNull($issuance->rfid_card_id);
        $this->assertSame(0, RfidCard::count());
    }

    public function test_kunci_idempotensi_mencegah_pengodean_ganda(): void
    {
        $encoder = $this->makeEncoder();
        $actor = $this->makeUserWithRole('Receptionist');

        $first = $this->cards->issue($this->reservation, $encoder, $actor, 'idem-ganda-1');
        $second = $this->cards->issue($this->reservation, $encoder, $actor, 'idem-ganda-1');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, RfidCard::count());
    }

    public function test_pencabutan_simulasi_mengubah_status_menjadi_dicabut(): void
    {
        $actor = $this->makeUserWithRole('Security Manager');
        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-cabut-1',
        );
        $card = RfidCard::findOrFail($issuance->rfid_card_id);

        $lock = $this->makeEncoder();
        $lock->update(['category' => 'rfid_lock']);

        $card = $this->cards->revoke($card, $lock, $actor, 'Tamu check-out', 'cabut-1');

        $this->assertSame(RfidCard::REVOKED, $card->status);
        $this->assertNotNull($card->revoked_at);
    }

    public function test_kartu_yang_sudah_dicabut_tidak_dapat_dicabut_lagi(): void
    {
        $actor = $this->makeUserWithRole('Security Manager');
        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-cabut-2',
        );
        $card = RfidCard::findOrFail($issuance->rfid_card_id);
        $card->update(['status' => RfidCard::REVOKED]);

        $this->expectException(BusinessRuleException::class);
        $this->cards->revoke($card, null, $actor, 'Ulang', 'cabut-2');
    }

    public function test_pencabutan_tanpa_perangkat_kunci_menjadi_menunggu_verifikasi(): void
    {
        $actor = $this->makeUserWithRole('Security Manager');
        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-cabut-3',
        );
        $card = RfidCard::findOrFail($issuance->rfid_card_id);

        $card = $this->cards->revoke($card, null, $actor, 'Kartu hilang', 'cabut-3');

        $this->assertSame(RfidCard::PENDING, $card->status);
        $this->assertNull($card->revoked_at);
    }

    public function test_perangkat_live_tidak_boleh_memakai_adapter_simulasi(): void
    {
        $live = $this->makeEncoder(simulation: false);
        $live->update(['vendor_id' => HardwareVendor::where('code', 'simulation')->firstOrCreate([
            'code' => 'simulation',
        ], ['name' => 'Simulasi', 'adapter_key' => 'simulation', 'is_active' => true])->id]);

        $this->expectException(HardwareException::class);
        $this->expectExceptionMessage('Ketidakcocokan mode');

        $this->hardware->adapterFor($live->refresh());
    }

    public function test_perangkat_vendor_tanpa_sdk_menolak_perintah_dengan_jelas(): void
    {
        $live = $this->makeEncoder(simulation: false);

        $issuance = $this->cards->issue(
            $this->reservation,
            $live,
            $this->makeUserWithRole('Receptionist'),
            'idem-vendor-1',
        );

        $this->assertSame(RfidCardIssuance::FAILED, $issuance->status);
        $this->assertStringContainsString('belum terpasang', (string) $issuance->failure_reason);
        $this->assertSame(0, RfidCard::count());
    }

    public function test_penerbitan_ditolak_untuk_reservasi_yang_dibatalkan(): void
    {
        $this->reservation->update(['status' => Reservation::CANCELLED]);

        $this->expectException(BusinessRuleException::class);

        $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-batal-1',
        );
    }

    public function test_uji_koneksi_perangkat_dibatasi_frekuensinya(): void
    {
        $device = $this->makeEncoder(true);
        $manager = $this->makeUserWithRole('Hardware Administrator');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($manager)
                ->post(route('hardware.test', $device))
                ->assertRedirect();
        }

        $this->actingAs($manager)
            ->post(route('hardware.test', $device))
            ->assertStatus(429);
    }
}
