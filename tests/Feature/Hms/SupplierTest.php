<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Accounting\AccountingReportService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\SupplierService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private InventoryService $inventory;

    private SupplierService $suppliers;

    private $storekeeper;

    private $accountant;

    private InventoryItem $item;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedChartOfAccounts();
        $this->inventory = app(InventoryService::class);
        $this->suppliers = app(SupplierService::class);
        $this->storekeeper = $this->makeUserWithRole('Storekeeper');
        $this->accountant = $this->makeUserWithRole('Accountant');
        $this->item = $this->inventory->createItem('KERTAS-A4', 'Kertas A4', 'rim', $this->storekeeper);
        $this->supplier = $this->suppliers->create('PMS-001', 'CV Sumber Jaya', $this->storekeeper);
    }

    /** Kode akun dan nilai jurnal milik sumber tertentu, dikunci dengan kode akun. */
    private function journalOf(string $sourceType, int $sourceId): array
    {
        return JournalEntry::where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->firstOrFail()
            ->lines->mapWithKeys(fn (JournalLine $line) => [
                $line->account->code => [(float) $line->debit, (float) $line->credit],
            ])->all();
    }

    public function test_pembelian_kredit_menambah_utang_dan_dijurnal_ke_utang_usaha(): void
    {
        $movement = $this->inventory->receive($this->item, '10', '100000', null, $this->storekeeper, null, $this->supplier);

        $this->assertSame('100000.00', $this->suppliers->outstanding($this->supplier));
        $this->assertSame('10.000', $this->item->refresh()->on_hand);
        $this->assertSame([
            Account::INVENTORY => [100000.0, 0.0],
            Account::ACCOUNTS_PAYABLE => [0.0, 100000.0],
        ], $this->journalOf(JournalEntry::SOURCE_STOCK_MOVEMENT, $movement->id));
    }

    public function test_pembayaran_mengurangi_utang_dan_mendebit_utang_usaha(): void
    {
        $this->inventory->receive($this->item, '10', '100000', null, $this->storekeeper, null, $this->supplier);

        $payment = $this->suppliers->pay($this->supplier, '40000', 'cash', $this->accountant);

        $this->assertSame('60000.00', $this->suppliers->outstanding($this->supplier));
        $this->assertSame([
            Account::ACCOUNTS_PAYABLE => [40000.0, 0.0],
            Account::CASH => [0.0, 40000.0],
        ], $this->journalOf(JournalEntry::SOURCE_SUPPLIER_PAYMENT, $payment->id));
    }

    public function test_gudang_tidak_dapat_membayar_utang_pemasok(): void
    {
        $this->inventory->receive($this->item, '1', '20000', null, $this->storekeeper, null, $this->supplier);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('tidak berwenang membayar');

        $this->suppliers->pay($this->supplier, '5000', 'cash', $this->storekeeper);
    }

    public function test_pembayaran_melebihi_utang_ditolak(): void
    {
        $this->inventory->receive($this->item, '1', '20000', null, $this->storekeeper, null, $this->supplier);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('melebihi utang');

        $this->suppliers->pay($this->supplier, '20000.01', 'transfer', $this->accountant);
    }

    public function test_pembelian_kredit_tanpa_pemasok_ditolak(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('wajib memilih pemasok');

        $this->inventory->receive($this->item, '1', '20000', null, $this->storekeeper);
    }

    public function test_pembelian_tunai_dengan_pemasok_ditolak(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->inventory->receive($this->item, '1', '20000', 'cash', $this->storekeeper, null, $this->supplier);
    }

    public function test_neraca_saldo_seimbang_dengan_campuran_pembelian_dan_pembayaran(): void
    {
        $this->inventory->receive($this->item, '5', '50000', 'qris', $this->storekeeper);
        $this->inventory->receive($this->item->refresh(), '5', '75000', null, $this->storekeeper, null, $this->supplier);
        $this->suppliers->pay($this->supplier, '30000', 'card', $this->accountant);
        $this->inventory->issue($this->item->refresh(), '3', $this->storekeeper);

        $today = now('Asia/Jakarta')->startOfDay();
        $trial = app(AccountingReportService::class)->trialBalance($today, $today);

        $this->assertTrue($trial['balanced']);
        $this->assertSame($trial['totalDebit'], $trial['totalCredit']);
        $this->assertSame('45000.00', $this->suppliers->outstanding($this->supplier));
    }

    public function test_database_menolak_perubahan_riwayat_pembayaran(): void
    {
        $this->inventory->receive($this->item, '1', '20000', null, $this->storekeeper, null, $this->supplier);
        $payment = $this->suppliers->pay($this->supplier, '5000', 'cash', $this->accountant);

        try {
            DB::transaction(fn () => DB::table('supplier_payments')->where('id', $payment->id)->update(['amount' => 1]));
            $this->fail('Perubahan pembayaran utang seharusnya ditolak oleh trigger.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('tidak boleh diubah', $e->getMessage());
        }

        $this->assertSame('15000.00', $this->suppliers->outstanding($this->supplier));
        $this->assertSame(1, SupplierPayment::where('supplier_id', $this->supplier->id)->count());
    }

    public function test_utang_seluruh_pemasok_sama_dengan_hitungan_per_pemasok(): void
    {
        $second = $this->suppliers->create('PMS-002', 'CV Baru Makmur', $this->storekeeper);
        $idle = $this->suppliers->create('PMS-003', 'CV Tanpa Transaksi', $this->storekeeper);

        $this->inventory->receive($this->item, '10', '150000', null, $this->storekeeper, null, $this->supplier);
        $this->inventory->receive($this->item, '5', '90000', null, $this->storekeeper, null, $second);
        $this->suppliers->pay($this->supplier, '50000', 'transfer', $this->accountant);

        $byIds = $this->suppliers->outstandingCentsByIds();

        $this->assertSame($this->suppliers->outstandingCents($this->supplier), $byIds[$this->supplier->id]);
        $this->assertSame($this->suppliers->outstandingCents($second), $byIds[$second->id]);
        $this->assertSame(10000000, $byIds[$this->supplier->id]);
        $this->assertSame(9000000, $byIds[$second->id]);
        $this->assertArrayNotHasKey($idle->id, $byIds);
    }

    public function test_halaman_pemasok_menampilkan_utang_yang_benar(): void
    {
        $this->inventory->receive($this->item, '10', '150000', null, $this->storekeeper, null, $this->supplier);

        $this->actingAs($this->accountant)
            ->get(route('suppliers.index'))
            ->assertOk()
            ->assertSee('150.000,00');
    }
}
