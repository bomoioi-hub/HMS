<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\DailyClosing;
use App\Models\Folio;
use App\Models\Reservation;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Folio\CheckInService;
use App\Services\Folio\FolioService;
use App\Services\NightAudit\NightAuditService;
use App\Services\Reservations\ReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class NightAuditTest extends TestCase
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
        $this->makeTaxRate(TaxCategory::HOTEL, '10');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
        $this->manager = $this->makeUserWithRole('Front Office Manager');
    }

    public function test_laporan_harian_membekukan_hunian_penerimaan_dan_saldo(): void
    {
        $reservation = $this->reserve('101', nights: 2);
        app(CheckInService::class)->checkIn($reservation, $this->manager);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        app(FolioService::class)->post($folio, 'payment', 'payment', 'Bayar sebagian', '500000', $this->manager, 'qris');
        $this->makeRoom($reservation->roomType, '102');
        $this->travelTo(Carbon::parse('2027-03-11 01:00', 'Asia/Jakarta'));

        $this->actingAs($this->manager)
            ->post(route('night-audit.store'), ['business_date' => '2027-03-10', 'notes' => 'Aman'])
            ->assertSessionHas('success');
        // Transaksi setelah penutupan tidak mengubah laporan yang sudah dibekukan.
        app(FolioService::class)->post($folio, 'payment', 'payment', 'Bayar lagi', '600000', $this->manager, 'cash');

        $summary = DailyClosing::sole()->summary;
        $this->assertSame([1, 2], [$summary['occupancy']['sold'], $summary['occupancy']['available']]);
        $this->assertSame(100000000, $summary['occupancy']['room_revenue_cents']);
        $this->assertSame(1, $summary['movement']['arrivals']);
        $this->assertSame(['card' => 0, 'cash' => 0, 'qris' => 50000000, 'transfer' => 0], collect($summary['receipts'])->sortKeys()->all());
        // Hanya malam yang ditutup yang dibukukan: 1.000.000 ditambah PBJT 10%, dikurangi pembayaran 500.000.
        $this->assertSame(60000000, collect($summary['balances'])->firstWhere('code', Account::GUEST_RECEIVABLE)['cents']);
        $this->assertSame(100000000, collect($summary['posted'])->firstWhere('code', Account::ROOM_REVENUE)['cents']);
        $this->assertSame(10000000, collect($summary['posted'])->firstWhere('code', Account::PBJT_PAYABLE)['cents']);
    }

    public function test_hari_yang_belum_berakhir_tidak_dapat_ditutup(): void
    {
        $this->close('2027-03-09');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('belum berakhir');

        $this->close('2027-03-10');
    }

    public function test_tanggal_ditutup_berurutan_dan_kiriman_ganda_ditolak(): void
    {
        $this->close('2027-03-09');
        $this->travel(3)->days();

        try {
            $this->close('2027-03-09');
            $this->fail('Kiriman ganda seharusnya ditolak.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('10-03-2027', $e->getMessage());
        }

        $this->close('2027-03-10');
        $this->assertSame('2027-03-10', DailyClosing::lastClosedDate());
    }

    public function test_kedatangan_tertunda_menahan_penutupan_sampai_ditandai_tidak_datang(): void
    {
        $reservation = $this->reserve('103', nights: 3);
        $this->travel(1)->days();
        $this->actingAs($this->manager);

        $this->post(route('night-audit.store'), ['business_date' => '2027-03-10'])->assertSessionHas('error');
        $this->get(route('night-audit.index'))->assertOk()->assertSee($reservation->code);
        $this->assertSame(0, DailyClosing::count());

        $this->post(route('night-audit.no-show', $reservation))->assertSessionHas('success');
        $this->post(route('night-audit.store'), ['business_date' => '2027-03-10'])->assertSessionHas('success');
        $this->assertSame(1, DailyClosing::sole()->summary['movement']['no_shows']);
    }

    public function test_tamu_yang_lewat_tanggal_keluar_menahan_penutupan(): void
    {
        app(CheckInService::class)->checkIn($this->reserve('104', nights: 1), $this->manager);
        $this->close('2027-03-09');
        $this->travel(1)->days();
        $this->close('2027-03-10');
        $this->travel(1)->days();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Selesaikan dahulu');

        $this->close('2027-03-11');
    }

    public function test_jurnal_mundur_ke_tanggal_tertutup_ditolak_sedangkan_hari_terbuka_diterima(): void
    {
        $this->close('2027-03-09');
        $journal = app(JournalService::class);
        $lines = [
            ['account_id' => $journal->accountId(Account::CASH), 'debit' => '1000.00', 'credit' => '0.00'],
            ['account_id' => $journal->accountId(Account::OTHER_REVENUE), 'debit' => '0.00', 'credit' => '1000.00'],
        ];

        $journal->record('Hari terbuka', $lines, null, null, $this->manager, null, '2027-03-10');
        $this->assertDatabaseHas('journal_entries', ['description' => 'Hari terbuka']);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('sudah ditutup');
        $journal->record('Hari tertutup', $lines, null, null, $this->manager, null, '2027-03-09');
    }

    public function test_basis_data_menolak_perubahan_laporan_yang_sudah_ditutup(): void
    {
        $this->close('2027-03-09');

        $this->expectException(QueryException::class);

        DB::table('daily_closings')->update(['notes' => 'diubah']);
    }

    public function test_hanya_pemegang_izin_yang_dapat_menutup_hari(): void
    {
        $this->actingAs($this->makeUserWithRole('Internal Auditor'))->get(route('night-audit.index'))->assertOk();
        $this->post(route('night-audit.store'), ['business_date' => '2027-03-09'])->assertForbidden();
        $this->actingAs($this->makeUserWithRole('Receptionist'))->get(route('night-audit.index'))->assertForbidden();

        $closing = $this->close('2027-03-09');
        $this->actingAs($this->manager)->get(route('night-audit.show', $closing))->assertOk()->assertSee('09-03-2027');
        $this->get(route('night-audit.index'))->assertOk()->assertSee('telah ditutup');
    }

    private function close(string $date): DailyClosing
    {
        return app(NightAuditService::class)->close($date, null, $this->manager);
    }

    private function reserve(string $room, int $nights): Reservation
    {
        return app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->makeRoom($this->makeRoomType('NAU', 1000000), $room)->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays($nights)->toDateString(),
        ], $this->manager);
    }
}
