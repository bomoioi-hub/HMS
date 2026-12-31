<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Folio;
use App\Models\Reservation;
use App\Models\RoomNightCharge;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Folio\CheckInService;
use App\Services\Folio\CheckOutService;
use App\Services\Folio\FolioService;
use App\Services\Folio\RoomChargeService;
use App\Services\NightAudit\NightAuditService;
use App\Services\Reservations\ReservationService;
use App\Services\Reservations\StayChangeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RoomNightChargeTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 15:00', 'Asia/Jakarta'));
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
        $this->manager = $this->makeUserWithRole('Front Office Manager');
    }

    public function test_night_audit_membukukan_satu_malam_pada_tanggal_malam_itu(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '10');
        $reservation = $this->checkedIn('101', 3);
        $this->assertSame('0.00', $this->balance($reservation));

        $this->travelTo(Carbon::parse('2027-03-11 02:00', 'Asia/Jakarta'));
        $this->close('2027-03-10');
        $this->assertSame('1100000.00', $this->balance($reservation));

        $this->travelTo(Carbon::parse('2027-03-12 02:00', 'Asia/Jakarta'));
        $this->close('2027-03-11');
        $this->assertSame('2200000.00', $this->balance($reservation));
        $this->assertSame(['2027-03-10' => 1000000.0, '2027-03-11' => 1000000.0], $this->roomRevenueByDate());
    }

    public function test_malam_yang_sama_tidak_pernah_dibukukan_dua_kali(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $reservation = $this->checkedIn('102', 3);
        $this->travel(2)->days();
        $charges = app(RoomChargeService::class);

        $this->assertSame(2, $charges->postDueNights($reservation, '2027-03-11', $this->manager));
        $this->assertSame(0, $charges->postDueNights($reservation, '2027-03-11', $this->manager));

        $this->close('2027-03-11');
        $this->assertSame('2000000.00', $this->balance($reservation));
    }

    public function test_malam_mendatang_tidak_dapat_dibukukan(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $reservation = $this->checkedIn('103', 3);

        $this->assertSame(1, app(RoomChargeService::class)->postDueNights($reservation, '2027-03-12', $this->manager));
    }

    public function test_tarif_pajak_mengikuti_tanggal_setiap_malam(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '10', '2020-01-01', '2027-03-10');
        $this->makeTaxRate(TaxCategory::HOTEL, '5', '2027-03-11');
        $reservation = $this->checkedIn('104', 2);

        $this->postBookedNights($reservation, $this->manager);

        $this->assertSame(['100000.00', '50000.00'], $this->folio($reservation)->entries()->where('category', TaxCategory::HOTEL)->pluck('amount')->all());
    }

    public function test_keluar_lebih_awal_hanya_menagih_malam_yang_sudah_lewat(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $reservation = $this->checkedIn('105', 5);
        $this->travel(2)->days();
        $this->actingAs($this->manager);

        $this->post(route('reservations.checkout', $reservation))->assertSessionHas('error');
        // Tagihan tetap tercatat walaupun check-out ditolak, agar dapat langsung dibayar.
        $this->assertSame('2000000.00', $this->balance($reservation));

        $this->pay($reservation, '2000000');
        $this->post(route('reservations.checkout', $reservation))->assertSessionHasNoErrors();
        $this->assertSame(Reservation::CHECKED_OUT, $reservation->refresh()->status);
    }

    public function test_masuk_dan_keluar_pada_hari_yang_sama_membayar_satu_malam(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $reservation = $this->checkedIn('106', 2);

        $this->actingAs($this->manager)->post(route('folio.post-nights', $reservation))->assertSessionHas('success');

        $this->assertSame('1000000.00', $this->balance($reservation));
        $this->pay($reservation, '1000000');
        $this->assertSame(Reservation::CHECKED_OUT, app(CheckOutService::class)->checkOut($reservation, $this->manager)->status);
    }

    public function test_kelebihan_bayar_dikembalikan_tanpa_menyentuh_deposit(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $reservation = $this->checkedIn('107', 3, deposit: '500000');
        $this->pay($reservation, '3000000');
        $this->travel(1)->days();
        $this->actingAs($this->manager)->post(route('folio.post-nights', $reservation));
        $refund = fn (string $amount) => $this->post(route('folio.post', $reservation), [
            'kind' => 'refund', 'description' => 'Pulang lebih awal', 'amount' => $amount, 'payment_method' => 'cash',
        ]);

        $this->get(route('folio.show', $reservation))->assertOk()->assertSee('Kembalikan Kelebihan Bayar');
        $refund('2000001')->assertSessionHas('error');
        $refund('2000000')->assertSessionHas('success');

        $this->assertSame('-500000.00', $this->balance($reservation));
        $this->assertSame(50000000, app(FolioService::class)->heldDepositCents($this->folio($reservation)));
    }

    public function test_pindah_kamar_membukukan_malam_lewat_dengan_nomor_kamar_lama(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $reservation = $this->checkedIn('108', 3);
        $target = $this->makeRoom($reservation->roomType, '109');
        $this->travel(1)->days();

        app(StayChangeService::class)->moveRoom($reservation, $target->id, 'AC bocor', $this->manager);
        $this->postBookedNights($reservation->refresh(), $this->manager);

        $descriptions = $this->folio($reservation)->entries()->where('category', 'room')->pluck('description');
        $this->assertStringContainsString('Kamar 108', $descriptions[0]);
        $this->assertStringContainsString('Kamar 109', $descriptions[1]);
        $this->assertCount(3, $descriptions);
    }

    public function test_night_audit_batal_seluruhnya_jika_tarif_pajak_malam_itu_tidak_ada(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0', '2020-01-01', '2027-03-10');
        $reservation = $this->checkedIn('110', 3);
        $this->travel(2)->days();
        $this->actingAs($this->manager)->get(route('folio.show', $reservation))->assertOk()->assertSee('belum dikonfigurasi');

        try {
            $this->close('2027-03-11');
            $this->fail('Penutupan tanpa tarif pajak seharusnya ditolak.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('11-03-2027', $e->getMessage());
        }

        $this->assertDatabaseCount('daily_closings', 0);
        $this->assertSame('0.00', $this->balance($reservation));
    }

    public function test_halaman_night_audit_menampilkan_malam_yang_akan_dibukukan(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '10');
        $this->checkedIn('111', 2);
        $this->travel(1)->days();

        $this->actingAs($this->manager)->get(route('night-audit.index'))
            ->assertOk()->assertSee('membukukan 1 malam kamar')->assertSee('1.100.000');
    }

    public function test_tamu_yang_sudah_dibebankan_penuh_tidak_ditagih_lagi_setelah_migrasi(): void
    {
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $legacy = $this->checkedIn('112', 2);
        $fresh = $this->checkedIn('113', 2);
        app(FolioService::class)->post($this->folio($legacy), 'charge', 'room', 'Kamar 112 — 2 malam', '2000000', $this->manager);

        Schema::drop('room_night_charges');
        (require database_path('migrations/2026_12_31_050000_create_room_night_charges_table.php'))->up();

        $this->assertSame(2, RoomNightCharge::where('reservation_id', $legacy->id)->count());
        app(StayChangeService::class)->extend($legacy, '2027-03-13', $this->manager);
        $this->postBookedNights($legacy->refresh(), $this->manager);
        $this->postBookedNights($fresh, $this->manager);

        // Tamu lama hanya ditagih malam perpanjangannya, sedangkan tamu baru ditagih kedua malamnya.
        $this->assertSame('3000000.00', $this->balance($legacy));
        $this->assertSame('2000000.00', $this->balance($fresh));
    }

    private function checkedIn(string $room, int $nights, string $deposit = '0'): Reservation
    {
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->makeRoom($this->makeRoomType('MLM', 1000000), $room)->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays($nights)->toDateString(),
            'deposit_amount' => $deposit,
        ], $this->manager);

        return app(CheckInService::class)->checkIn($reservation, $this->manager);
    }

    private function close(string $date): void
    {
        app(NightAuditService::class)->close($date, null, $this->manager);
    }

    private function pay(Reservation $reservation, string $amount): void
    {
        app(FolioService::class)->post($this->folio($reservation), 'payment', 'payment', 'Pembayaran', $amount, $this->manager, 'cash');
    }

    private function folio(Reservation $reservation): Folio
    {
        return Folio::where('reservation_id', $reservation->id)->firstOrFail();
    }

    private function balance(Reservation $reservation): string
    {
        return $this->folio($reservation)->balance();
    }

    /** @return array<string, float> */
    private function roomRevenueByDate(): array
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.code', Account::ROOM_REVENUE)
            ->groupBy('j.entry_date')->orderBy('j.entry_date')
            ->selectRaw('j.entry_date, SUM(l.credit) - SUM(l.debit) AS net')
            ->pluck('net', 'entry_date')->map(fn ($net): float => (float) $net)->all();
    }
}
