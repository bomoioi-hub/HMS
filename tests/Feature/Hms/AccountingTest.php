<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RestaurantTable;
use App\Models\TaxCategory;
use App\Services\Accounting\AccountingReportService;
use App\Services\Accounting\JournalService;
use App\Services\Folio\CheckInService;
use App\Services\Folio\FolioService;
use App\Services\Folio\RoomChargeService;
use App\Services\Reservations\ReservationService;
use App\Services\Restaurant\RestaurantOrderService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private $receptionist;

    private $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->receptionist = $this->makeUserWithRole('Receptionist');
        $this->accountant = $this->makeUserWithRole('Accountant');
        // Tarif 0% menjaga angka uji tetap sederhana. Perhitungan PBJT dan service charge diuji di TaxTest.
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
    }

    /** Reservasi hari ini selama satu malam dengan tarif 2.000.000 yang sudah dibukukan ke folio. */
    private function checkedInFolio(string $roomNumber = '601'): Folio
    {
        $type = $this->makeRoomType('DLX', 2000000);
        $room = $this->makeRoom($type, $roomNumber);

        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDay()->toDateString(),
            'rate_per_night' => 2000000,
        ], $this->receptionist);

        app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        app(RoomChargeService::class)->postDueNights($reservation, now('Asia/Jakarta')->toDateString(), $this->receptionist);

        return Folio::where('reservation_id', $reservation->id)->firstOrFail();
    }

    /** Baris jurnal suatu entri folio dalam bentuk kode akun => [debit, kredit]. */
    private function linesOfFolioEntry(int $folioEntryId): array
    {
        $entry = JournalEntry::where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)
            ->where('source_id', $folioEntryId)
            ->firstOrFail();

        return $entry->lines->mapWithKeys(fn (JournalLine $line) => [
            $line->account->code => [(float) $line->debit, (float) $line->credit],
        ])->all();
    }

    public function test_biaya_kamar_dijurnal_sebagai_piutang_dan_pendapatan_kamar(): void
    {
        $folio = $this->checkedInFolio('601');
        $roomCharge = FolioEntry::where('folio_id', $folio->id)->where('category', 'room')->firstOrFail();

        $this->assertSame(
            [Account::GUEST_RECEIVABLE => [2000000.0, 0.0], Account::ROOM_REVENUE => [0.0, 2000000.0]],
            $this->linesOfFolioEntry($roomCharge->id),
        );
    }

    public function test_pembayaran_tunai_mendebit_kas_dan_mengurangi_piutang(): void
    {
        $folio = $this->checkedInFolio('602');

        $payment = app(FolioService::class)->post($folio, 'payment', 'payment', 'Pelunasan sebagian', '500000', $this->receptionist, 'cash');

        $this->assertSame(
            [Account::CASH => [500000.0, 0.0], Account::GUEST_RECEIVABLE => [0.0, 500000.0]],
            $this->linesOfFolioEntry($payment->id),
        );
    }

    public function test_pembalikan_menghasilkan_jurnal_kebalikan_dan_merujuk_jurnal_asal(): void
    {
        $folio = $this->checkedInFolio('603');
        $roomCharge = FolioEntry::where('folio_id', $folio->id)->where('category', 'room')->firstOrFail();
        $original = JournalEntry::where('source_id', $roomCharge->id)->where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)->firstOrFail();

        $reversal = app(FolioService::class)->reverse($roomCharge, $this->receptionist, 'Salah kamar');

        $this->assertSame(
            [Account::GUEST_RECEIVABLE => [0.0, 2000000.0], Account::ROOM_REVENUE => [2000000.0, 0.0]],
            $this->linesOfFolioEntry($reversal->id),
        );

        $reversalJournal = JournalEntry::where('source_id', $reversal->id)->firstOrFail();
        $this->assertSame($original->id, $reversalJournal->reversal_of_id);

        $report = app(AccountingReportService::class)->profitAndLoss(now('Asia/Jakarta')->startOfDay(), now('Asia/Jakarta')->startOfDay());
        $this->assertSame('0.00', $report['netProfit']);
    }

    public function test_neraca_saldo_selalu_seimbang_setelah_check_in_dan_pembayaran(): void
    {
        $folio = $this->checkedInFolio('604');
        app(FolioService::class)->post($folio, 'payment', 'payment', 'Kartu', '750000', $this->receptionist, 'card');

        $report = app(AccountingReportService::class)->trialBalance(now('Asia/Jakarta')->startOfDay(), now('Asia/Jakarta')->startOfDay());

        $this->assertTrue($report['balanced']);
        $this->assertSame('2750000.00', $report['totalDebit']);
        $this->assertSame($report['totalDebit'], $report['totalCredit']);
    }

    public function test_jurnal_tidak_seimbang_ditolak_oleh_layanan(): void
    {
        $cash = Account::where('code', Account::CASH)->value('id');
        $revenue = Account::where('code', Account::ROOM_REVENUE)->value('id');

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('tidak seimbang');

        app(JournalService::class)->record('Uji', [
            ['account_id' => $cash, 'debit' => '100000.00', 'credit' => '0.00'],
            ['account_id' => $revenue, 'debit' => '0.00', 'credit' => '50000.00'],
        ], null, null, $this->accountant);
    }

    public function test_jurnal_dengan_satu_baris_ditolak_oleh_layanan(): void
    {
        $cash = Account::where('code', Account::CASH)->value('id');

        $this->expectException(BusinessRuleException::class);

        app(JournalService::class)->record('Uji', [
            ['account_id' => $cash, 'debit' => '100000.00', 'credit' => '0.00'],
        ], null, null, $this->accountant);
    }

    public function test_database_menolak_jurnal_yang_tidak_seimbang(): void
    {
        $cash = Account::where('code', Account::CASH)->value('id');

        try {
            DB::transaction(function () use ($cash) {
                $entry = JournalEntry::create([
                    'entry_date' => now('Asia/Jakarta')->toDateString(),
                    'description' => 'Jurnal satu sisi',
                ]);
                JournalLine::create(['journal_entry_id' => $entry->id, 'account_id' => $cash, 'debit' => '100000.00', 'credit' => '0.00']);
                // Memaksa pemeriksaan trigger tunda sekarang, karena transaksi uji tidak pernah di-commit.
                DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            });
            $this->fail('Jurnal tidak seimbang seharusnya ditolak oleh trigger basis data.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tidak seimbang', $e->getMessage());
        }
    }

    public function test_database_menolak_perubahan_baris_jurnal(): void
    {
        $this->checkedInFolio('605');
        $lineId = JournalLine::query()->value('id');

        try {
            DB::transaction(fn () => DB::table('journal_lines')->where('id', $lineId)->update(['debit' => 1]));
            $this->fail('Perubahan langsung pada jurnal seharusnya ditolak.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tidak boleh diubah', $e->getMessage());
        }
    }

    public function test_pembayaran_restoran_dijurnal_dengan_pendapatan_dan_utang_pbjt(): void
    {
        $this->makeTaxRate(TaxCategory::FOOD_BEVERAGE, '10');

        $category = MenuCategory::create(['name' => 'Uji '.uniqid(), 'sort_order' => 1, 'is_active' => true]);
        $item = MenuItem::create([
            'category_id' => $category->id, 'code' => 'J-'.uniqid(), 'name' => 'Nasi Goreng',
            'price' => 65000, 'station' => MenuItem::STATION_KITCHEN, 'is_available' => true, 'is_active' => true,
        ]);
        $table = RestaurantTable::create([
            'code' => 'J-'.uniqid(), 'name' => 'Meja uji', 'seats' => 2,
            'status' => RestaurantTable::AVAILABLE, 'is_active' => true,
        ]);

        $pos = app(RestaurantOrderService::class);
        $waiter = $this->makeUserWithRole('Restaurant Manager');
        $order = $pos->open($table, null, $waiter);
        $pos->addItem($order, $item, 1, null, $waiter);
        $pos->sendKot($order->refresh(), $waiter);
        $pos->pay($order->refresh(), 'qris', $this->makeUserWithRole('Restaurant Cashier'));

        $journal = JournalEntry::where('source_type', JournalEntry::SOURCE_RESTAURANT_ORDER)
            ->where('source_id', $order->id)
            ->firstOrFail();

        $balances = $journal->lines->mapWithKeys(fn (JournalLine $line) => [
            $line->account->code => [(float) $line->debit, (float) $line->credit],
        ])->all();

        $this->assertSame([
            Account::BANK => [71500.0, 0.0],
            Account::FOOD_BEVERAGE_REVENUE => [0.0, 65000.0],
            Account::PBJT_PAYABLE => [0.0, 6500.0],
        ], $balances);
    }

    public function test_akuntan_dapat_membuka_laporan_dan_resepsionis_tidak(): void
    {
        $this->actingAs($this->accountant)
            ->get(route('accounting.trial-balance'))
            ->assertOk();

        $this->actingAs($this->receptionist)
            ->get(route('accounting.journal'))
            ->assertForbidden();
    }

    public function test_buku_besar_dan_laba_rugi_dapat_dirender(): void
    {
        $this->checkedInFolio('607');
        $receivable = Account::where('code', Account::GUEST_RECEIVABLE)->firstOrFail();

        $this->actingAs($this->accountant)
            ->get(route('accounting.ledger', ['account' => $receivable]))
            ->assertOk()
            ->assertSee('Piutang Tamu');

        $this->actingAs($this->accountant)
            ->get(route('accounting.profit-loss'))
            ->assertOk()
            ->assertSee('Pendapatan Kamar');
    }

    public function test_tanggal_laporan_tidak_boleh_mundur_dari_awal(): void
    {
        $this->actingAs($this->accountant)
            ->get(route('accounting.profit-loss', ['from' => '2026-12-10', 'to' => '2026-12-01']))
            ->assertSessionHasErrors('to');
    }

    public function test_periode_laporan_menggunakan_tanggal_jurnal_zona_jakarta(): void
    {
        $this->checkedInFolio('606');
        $today = Carbon::now('Asia/Jakarta')->toDateString();

        $this->actingAs($this->accountant)
            ->get(route('accounting.journal', ['from' => $today, 'to' => $today]))
            ->assertOk()
            ->assertSee('Jurnal #')
            ->assertSee('malam');
    }
}
