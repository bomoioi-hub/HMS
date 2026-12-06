<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\Accounting\AccountingReportService;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private InventoryService $inventory;

    private $storekeeper;

    private $accountant;

    private $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedChartOfAccounts();
        $this->inventory = app(InventoryService::class);
        $this->storekeeper = $this->makeUserWithRole('Storekeeper');
        $this->accountant = $this->makeUserWithRole('Accountant');
        $this->receptionist = $this->makeUserWithRole('Receptionist');
    }

    private function item(string $code = 'SAB-001'): InventoryItem
    {
        return $this->inventory->createItem($code, 'Sabun cair', 'botol', $this->storekeeper);
    }

    /** Kode akun dan nilai jurnal milik suatu pergerakan, dikunci dengan kode akun. */
    private function journalOf(int $movementId): array
    {
        return JournalEntry::where('source_type', JournalEntry::SOURCE_STOCK_MOVEMENT)
            ->where('source_id', $movementId)
            ->firstOrFail()
            ->lines->mapWithKeys(fn (JournalLine $line) => [
                $line->account->code => [(float) $line->debit, (float) $line->credit],
            ])->all();
    }

    public function test_penerimaan_menambah_saldo_dan_dijurnal_ke_persediaan(): void
    {
        $item = $this->item();

        $movement = $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);

        $item->refresh();
        $this->assertSame('10.000', $item->on_hand);
        $this->assertSame('100000.00', $item->stock_value);
        $this->assertSame([
            Account::INVENTORY => [100000.0, 0.0],
            Account::CASH => [0.0, 100000.0],
        ], $this->journalOf($movement->id));
    }

    public function test_pemakaian_memakai_biaya_rata_rata_dan_mengurangi_persediaan(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);

        $movement = $this->inventory->issue($item->refresh(), '4', $this->storekeeper);

        $item->refresh();
        $this->assertSame('6.000', $item->on_hand);
        $this->assertSame('60000.00', $item->stock_value);
        $this->assertSame('40000.00', $movement->amount);
        $this->assertSame([
            Account::INVENTORY_EXPENSE => [40000.0, 0.0],
            Account::INVENTORY => [0.0, 40000.0],
        ], $this->journalOf($movement->id));
    }

    public function test_biaya_rata_rata_bergerak_setelah_penerimaan_kedua(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);
        $this->inventory->receive($item->refresh(), '5', '75000', 'qris', $this->storekeeper);

        // Saldo 15 unit bernilai 175.000. Pemakaian 2 unit membebani 2 × 175.000 / 15 = 23.333,33.
        $movement = $this->inventory->issue($item->refresh(), '2', $this->storekeeper);

        $this->assertSame('23333.33', $movement->amount);
        $item->refresh();
        $this->assertSame('13.000', $item->on_hand);
        $this->assertSame('151666.67', $item->stock_value);
    }

    public function test_pemakaian_seluruh_saldo_tidak_menyisakan_nilai_akibat_pembulatan(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '3', '100000', 'cash', $this->storekeeper);

        // Tiga kali pemakaian satu unit: pembulatan tidak boleh membuat nilai sisa atau negatif.
        $this->inventory->issue($item->refresh(), '1', $this->storekeeper);
        $this->inventory->issue($item->refresh(), '1', $this->storekeeper);
        $last = $this->inventory->issue($item->refresh(), '1', $this->storekeeper);

        $item->refresh();
        $this->assertSame('0.000', $item->on_hand);
        $this->assertSame('0.00', $item->stock_value);
        $this->assertSame('33333.33', $last->amount);

        $issued = '0.00';
        foreach ($item->movements()->where('type', 'issue')->get() as $movement) {
            $issued = number_format((float) $issued + (float) $movement->amount, 2, '.', '');
        }
        $this->assertSame('100000.00', $issued);
    }

    public function test_pemakaian_melebihi_saldo_ditolak(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '2', '20000', 'cash', $this->storekeeper);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('tidak cukup');

        $this->inventory->issue($item->refresh(), '2.5', $this->storekeeper);
    }

    public function test_pengguna_tanpa_izin_tidak_dapat_mencatat_pergerakan(): void
    {
        $item = $this->item();

        $this->expectException(BusinessRuleException::class);

        $this->inventory->receive($item, '1', '1000', 'cash', $this->accountant);
    }

    public function test_kode_barang_harus_mengikuti_format(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->inventory->createItem('sabun cair!', 'Sabun', 'botol', $this->storekeeper);
    }

    public function test_jurnal_persediaan_seimbang_dan_tampil_di_laba_rugi(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'transfer', $this->storekeeper);
        $this->inventory->issue($item->refresh(), '4', $this->storekeeper);

        $today = now('Asia/Jakarta')->startOfDay();
        $trial = app(AccountingReportService::class)->trialBalance($today, $today);
        $profit = app(AccountingReportService::class)->profitAndLoss($today, $today);

        $this->assertTrue($trial['balanced']);
        $this->assertSame('140000.00', $trial['totalDebit']);
        $this->assertSame('40000.00', $profit['totalExpense']);
        $this->assertSame('-40000.00', $profit['netProfit']);
    }

    public function test_stock_opname_selisih_kurang_dibebankan_dengan_biaya_rata_rata(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);

        $movement = $this->inventory->count($item->refresh(), '7', null, $this->storekeeper);

        $this->assertSame('adjustment_out', $movement->type);
        $this->assertSame('30000.00', $movement->amount);
        $item->refresh();
        $this->assertSame('7.000', $item->on_hand);
        $this->assertSame('70000.00', $item->stock_value);
        $this->assertSame([
            Account::INVENTORY_ADJUSTMENT => [30000.0, 0.0],
            Account::INVENTORY => [0.0, 30000.0],
        ], $this->journalOf($movement->id));
    }

    public function test_stock_opname_selisih_lebih_dinilai_dengan_biaya_rata_rata(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);

        $movement = $this->inventory->count($item->refresh(), '12', null, $this->storekeeper);

        $this->assertSame('adjustment_in', $movement->type);
        $this->assertSame('20000.00', $movement->amount);
        $item->refresh();
        $this->assertSame('12.000', $item->on_hand);
        $this->assertSame('120000.00', $item->stock_value);
        $this->assertSame([
            Account::INVENTORY => [20000.0, 0.0],
            Account::INVENTORY_ADJUSTMENT => [0.0, 20000.0],
        ], $this->journalOf($movement->id));
    }

    public function test_stock_opname_pada_saldo_kosong_memakai_biaya_satuan_yang_diisi(): void
    {
        $item = $this->item();

        $movement = $this->inventory->count($item->refresh(), '5', '2500', $this->storekeeper);

        $this->assertSame('12500.00', $movement->amount);
        $this->assertSame('12500.00', $item->refresh()->stock_value);
    }

    public function test_stock_opname_pada_saldo_kosong_tanpa_biaya_satuan_ditolak(): void
    {
        $item = $this->item();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Saldo sistem kosong');

        $this->inventory->count($item, '5', null, $this->storekeeper);
    }

    public function test_stock_opname_tanpa_selisih_tidak_membuat_pergerakan(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '4', '40000', 'cash', $this->storekeeper);

        $this->assertNull($this->inventory->count($item->refresh(), '4', null, $this->storekeeper));
        $this->assertSame(1, $item->movements()->count());
    }

    public function test_stock_opname_nol_menghapus_seluruh_nilai_dan_jurnal_tetap_seimbang(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '3', '100000', 'cash', $this->storekeeper);

        $movement = $this->inventory->count($item->refresh(), '0', null, $this->storekeeper);

        $this->assertSame('100000.00', $movement->amount);
        $item->refresh();
        $this->assertSame('0.000', $item->on_hand);
        $this->assertSame('0.00', $item->stock_value);

        $today = now('Asia/Jakarta')->startOfDay();
        $this->assertTrue(app(AccountingReportService::class)->trialBalance($today, $today)['balanced']);
    }

    public function test_halaman_persediaan_mengikuti_izin_peran(): void
    {
        $this->actingAs($this->accountant)->get(route('inventory.index'))->assertOk();
        $this->actingAs($this->receptionist)->get(route('inventory.index'))->assertForbidden();
    }

    public function test_pemakaian_untuk_kamar_dicatat_dan_jurnalnya_menyebut_nomor_kamar(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);
        $room = $this->makeRoom($this->makeRoomType(), '301');

        $movement = $this->inventory->issue($item->refresh(), '2', $this->storekeeper, null, $room);

        $this->assertSame($room->id, $movement->room_id);
        $this->assertSame(
            'Pemakaian Sabun cair 2.000 botol untuk kamar 301',
            JournalEntry::where('source_type', JournalEntry::SOURCE_STOCK_MOVEMENT)
                ->where('source_id', $movement->id)
                ->firstOrFail()
                ->description,
        );
    }

    public function test_pemakaian_tanpa_kamar_tidak_menyimpan_kamar(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);

        $movement = $this->inventory->issue($item->refresh(), '2', $this->storekeeper);

        $this->assertNull($movement->room_id);
    }

    public function test_formulir_pemakaian_menyimpan_kamar_dan_riwayat_menampilkannya(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);
        $room = $this->makeRoom($this->makeRoomType(), '305');

        $this->actingAs($this->storekeeper)
            ->post(route('inventory.issue', $item), ['quantity' => '1', 'room_id' => $room->id])
            ->assertRedirect();

        $this->assertDatabaseHas('stock_movements', [
            'inventory_item_id' => $item->id,
            'type' => 'issue',
            'room_id' => $room->id,
        ]);

        $this->actingAs($this->accountant)
            ->get(route('inventory.show', $item))
            ->assertOk()
            ->assertSee('Kamar 305');
    }

    public function test_kamar_yang_tidak_terdaftar_ditolak_pada_formulir_pemakaian(): void
    {
        $item = $this->item();
        $this->inventory->receive($item, '10', '100000', 'cash', $this->storekeeper);

        $this->actingAs($this->storekeeper)
            ->post(route('inventory.issue', $item), ['quantity' => '1', 'room_id' => 999999])
            ->assertSessionHasErrors('room_id');

        $this->assertDatabaseCount('stock_movements', 1);
    }
}
