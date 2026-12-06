<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\RfidCard;
use App\Models\RfidCardIssuance;
use App\Services\Reservations\ReservationService;
use App\Services\Rfid\RfidCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RfidReconciliationTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private RfidCardService $cards;

    private Reservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->cards = app(RfidCardService::class);

        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '302');
        $actor = $this->makeUserWithRole('Receptionist');

        $this->reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => '2027-08-10',
            'check_out_date' => '2027-08-12',
        ], $actor);
    }

    public function test_referensi_kartu_tersimpan_terenkripsi_setelah_encoder_berhasil(): void
    {
        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-rekon-simpan-1',
        );

        $raw = DB::table('rfid_card_issuances')->where('id', $issuance->id)->value('card_reference_encrypted');

        $this->assertNotNull($issuance->card_reference_encrypted);
        $this->assertNotSame($issuance->card_reference_encrypted, $raw, 'Nilai mentah di database tidak boleh berupa teks biasa.');
        $this->assertArrayNotHasKey('card_reference_encrypted', $issuance->toArray());
    }

    public function test_penerbitan_pending_dengan_referensi_diselesaikan_rekonsiliasi(): void
    {
        $issuance = $this->makePendingIssuance('idem-rekon-1', 'SIM-REF-1111');

        $result = $this->cards->reconcilePending();

        $this->assertSame([$issuance->id], $result['completed']);
        $this->assertSame([], $result['manual']);

        $issuance->refresh();
        $this->assertSame(RfidCardIssuance::SUCCESS, $issuance->status);
        $this->assertNotNull($issuance->rfid_card_id);

        $card = RfidCard::findOrFail($issuance->rfid_card_id);
        $this->assertSame(RfidCard::ACTIVE, $card->status);
        $this->assertSame('****1111', $card->reference_masked);
    }

    public function test_rekonsiliasi_dan_pemanggilan_ulang_tidak_membuat_kartu_ganda(): void
    {
        $this->makePendingIssuance('idem-rekon-ganda-1', 'SIM-REF-2222');

        $this->cards->reconcilePending();
        $second = $this->cards->reconcilePending();

        $this->assertSame([], $second['completed']);
        $this->assertSame(1, RfidCard::count());

        $retried = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-rekon-ganda-1',
        );

        $this->assertSame(RfidCardIssuance::SUCCESS, $retried->status);
        $this->assertSame(1, RfidCard::count());
    }

    public function test_pemanggilan_ulang_dengan_kunci_yang_sama_menyelesaikan_penerbitan_tanpa_mengodekan_ulang(): void
    {
        $pending = $this->makePendingIssuance('idem-rekon-ulang-1', 'SIM-REF-3333');

        $issuance = $this->cards->issue(
            $this->reservation,
            $this->makeEncoder(),
            $this->makeUserWithRole('Receptionist'),
            'idem-rekon-ulang-1',
        );

        $this->assertSame($pending->id, $issuance->id);
        $this->assertSame(RfidCardIssuance::SUCCESS, $issuance->status);
        $this->assertSame(1, RfidCard::count());
    }

    public function test_rekonsiliasi_menyelesaikan_seluruh_antrean_melewati_batas_potongan(): void
    {
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 101; $i++) {
            $rows[] = [
                'reservation_id' => $this->reservation->id,
                'room_id' => $this->reservation->room_id,
                'device_id' => null,
                'action' => 'issue',
                'status' => RfidCardIssuance::PENDING,
                'idempotency_key' => 'idem-rekon-batch-'.$i,
                'is_simulation' => true,
                'performed_by' => null,
                'card_reference_encrypted' => Crypt::encryptString('SIM-BATCH-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('rfid_card_issuances')->insert($rows);

        $result = $this->cards->reconcilePending();

        $this->assertCount(101, $result['completed']);
        $this->assertSame([], $result['manual']);
        $this->assertSame(101, RfidCard::count());
        $this->assertSame(0, RfidCardIssuance::where('status', RfidCardIssuance::PENDING)->count());
    }

    public function test_penerbitan_pending_tanpa_referensi_tidak_disentuh(): void
    {
        $issuance = $this->makePendingIssuance('idem-rekon-manual-1', null);

        $result = $this->cards->reconcilePending();

        $this->assertSame([], $result['completed']);
        $this->assertSame([$issuance->id], $result['manual']);
        $this->assertSame(RfidCardIssuance::PENDING, $issuance->fresh()->status);
        $this->assertSame(0, RfidCard::count());
    }

    public function test_referensi_dengan_reservasi_yang_sudah_batal_dilaporkan_untuk_verifikasi_manual(): void
    {
        $issuance = $this->makePendingIssuance('idem-rekon-batal-1', 'SIM-REF-4444');
        $this->reservation->update(['status' => Reservation::CANCELLED]);

        $result = $this->cards->reconcilePending();

        $this->assertSame([], $result['completed']);
        $this->assertSame([$issuance->id], $result['manual']);
        $this->assertSame(RfidCardIssuance::PENDING, $issuance->fresh()->status);
        $this->assertSame(0, RfidCard::count());
    }

    public function test_mode_dry_run_tidak_menulis_apa_pun(): void
    {
        $issuance = $this->makePendingIssuance('idem-rekon-dry-1', 'SIM-REF-5555');

        $result = $this->cards->reconcilePending(dryRun: true);

        $this->assertSame([$issuance->id], $result['completed']);
        $this->assertSame(RfidCardIssuance::PENDING, $issuance->fresh()->status);
        $this->assertSame(0, RfidCard::count());
    }

    public function test_perintah_rekonsiliasi_gagal_jika_masih_ada_penerbitan_manual(): void
    {
        $this->makePendingIssuance('idem-rekon-cmd-1', null);

        $this->artisan('rfid:rekonsiliasi')->assertExitCode(1);
    }

    public function test_perintah_rekonsiliasi_berhasil_jika_semua_penerbitan_dapat_diselesaikan(): void
    {
        $this->makePendingIssuance('idem-rekon-cmd-2', 'SIM-REF-6666');

        $this->artisan('rfid:rekonsiliasi')->assertExitCode(0);

        $this->assertSame(1, RfidCard::count());
    }

    private function makePendingIssuance(string $key, ?string $reference): RfidCardIssuance
    {
        return RfidCardIssuance::create([
            'reservation_id' => $this->reservation->id,
            'room_id' => $this->reservation->room_id,
            'device_id' => $this->makeEncoder()->id,
            'action' => 'issue',
            'status' => RfidCardIssuance::PENDING,
            'idempotency_key' => $key,
            'is_simulation' => true,
            'performed_by' => $this->makeUserWithRole('Receptionist')->id,
            'card_reference_encrypted' => $reference,
        ]);
    }
}
