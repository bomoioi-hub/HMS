<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PurchaseOrderService;
use App\Services\Inventory\SupplierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private PurchaseOrderService $orders;

    private InventoryService $inventory;

    private $storekeeper;

    private $manager;

    private $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedChartOfAccounts();
        $this->orders = app(PurchaseOrderService::class);
        $this->inventory = app(InventoryService::class);
        $this->storekeeper = $this->makeUserWithRole('Storekeeper');
        $this->manager = $this->makeUserWithRole('Accounting Manager');
        $this->receptionist = $this->makeUserWithRole('Receptionist');
    }

    private function item(string $code): InventoryItem
    {
        return $this->inventory->createItem($code, 'Sabun cair', 'botol', $this->storekeeper);
    }

    private function supplier(): Supplier
    {
        return Supplier::factory()->create();
    }

    /** Pesanan yang masih menunggu persetujuan. */
    private function pendingOrder(Supplier $supplier, array $quantities): PurchaseOrder
    {
        $lines = [];
        foreach ($quantities as $code => $quantity) {
            $lines[] = ['item' => $this->item($code), 'quantity' => $quantity];
        }

        return $this->orders->create($supplier, $lines, $this->storekeeper, 'Stok bulanan');
    }

    /** Pesanan yang sudah disetujui oleh pemberi persetujuan, sehingga siap diterima. */
    private function order(Supplier $supplier, array $quantities): PurchaseOrder
    {
        return $this->orders->approve($this->pendingOrder($supplier, $quantities), $this->manager);
    }

    public function test_pesanan_baru_menunggu_persetujuan_dengan_nomor_dan_baris(): void
    {
        $order = $this->pendingOrder($this->supplier(), ['SAB-001' => '10', 'SAB-002' => '4']);

        $this->assertSame(PurchaseOrder::PENDING_APPROVAL, $order->status);
        $this->assertMatchesRegularExpression('/^PO-\d{8}-[A-Z0-9]{5}$/', $order->number);
        $this->assertCount(2, $order->lines);
        $this->assertSame('10.000', $order->lines->first()->ordered_quantity);
        $this->assertSame('0.000', $order->lines->first()->received_quantity);
    }

    public function test_barang_ganda_dalam_satu_pesanan_ditolak(): void
    {
        $item = $this->item('SAB-001');

        $this->expectException(BusinessRuleException::class);
        $this->orders->create($this->supplier(), [
            ['item' => $item, 'quantity' => '2'],
            ['item' => $item, 'quantity' => '3'],
        ], $this->storekeeper);
    }

    public function test_penerimaan_sebagian_menambah_utang_dan_menjurnal_persediaan(): void
    {
        $supplier = $this->supplier();
        $order = $this->order($supplier, ['SAB-001' => '10']);
        $line = $order->lines->first();

        $movement = $this->orders->receiveLine($line, '4', '40000', $this->storekeeper);

        $line->refresh();
        $this->assertSame('4.000', $line->received_quantity);
        $this->assertSame(PurchaseOrder::OPEN, $order->refresh()->status);
        $this->assertSame('40000.00', app(SupplierService::class)->outstanding($supplier));
        $this->assertSame($supplier->id, $movement->supplier_id);

        $entry = JournalEntry::where('source_type', JournalEntry::SOURCE_STOCK_MOVEMENT)
            ->where('source_id', $movement->id)
            ->firstOrFail();
        $sides = $entry->lines->mapWithKeys(fn (JournalLine $journalLine) => [
            $journalLine->account->code => [(float) $journalLine->debit, (float) $journalLine->credit],
        ])->all();
        $this->assertSame([
            Account::INVENTORY => [40000.0, 0.0],
            Account::ACCOUNTS_PAYABLE => [0.0, 40000.0],
        ], $sides);
    }

    public function test_penerimaan_seluruh_pesanan_menutup_pesanan_sebagai_diterima(): void
    {
        $order = $this->order($this->supplier(), ['SAB-001' => '10', 'SAB-002' => '2']);

        foreach ($order->lines as $line) {
            $this->orders->receiveLine($line, $line->ordered_quantity, '10000', $this->storekeeper);
        }

        $this->assertSame(PurchaseOrder::RECEIVED, $order->refresh()->status);
    }

    public function test_penerimaan_melebihi_sisa_pesanan_ditolak(): void
    {
        $order = $this->order($this->supplier(), ['SAB-001' => '10']);
        $line = $order->lines->first();
        $this->orders->receiveLine($line, '7', '70000', $this->storekeeper);

        try {
            $this->orders->receiveLine($line->refresh(), '4', '40000', $this->storekeeper);
            $this->fail('Penerimaan yang melebihi sisa seharusnya ditolak.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('Jumlah melebihi sisa pesanan: 3.000.', $e->getMessage());
        }

        $this->assertSame('7.000', $line->refresh()->received_quantity);
    }

    public function test_pesanan_yang_sudah_diterima_sebagian_tidak_dapat_dibatalkan(): void
    {
        $order = $this->order($this->supplier(), ['SAB-001' => '10']);
        $this->orders->receiveLine($order->lines->first(), '2', '20000', $this->storekeeper);

        $this->expectException(BusinessRuleException::class);
        $this->orders->cancel($order->refresh(), $this->storekeeper);
    }

    public function test_pesanan_kosong_dapat_dibatalkan_dan_tidak_dapat_diterima_lagi(): void
    {
        $order = $this->order($this->supplier(), ['SAB-001' => '10']);
        $line = $order->lines->first();

        $this->orders->cancel($order, $this->storekeeper);
        $this->assertSame(PurchaseOrder::CANCELLED, $order->refresh()->status);

        $this->expectException(BusinessRuleException::class);
        $this->orders->receiveLine($line, '1', '10000', $this->storekeeper);
    }

    public function test_pengguna_tanpa_izin_tidak_dapat_membuat_pesanan(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->orders->create($this->supplier(), [['item' => $this->item('SAB-001'), 'quantity' => '1']], $this->receptionist);
    }

    public function test_formulir_pesanan_menyimpan_baris_yang_diisi(): void
    {
        $supplier = $this->supplier();
        $item = $this->item('SAB-001');
        $other = $this->item('SAB-002');

        $this->actingAs($this->storekeeper)
            ->post(route('purchase-orders.store'), [
                'supplier_id' => $supplier->id,
                'lines' => [
                    ['item_id' => $item->id, 'quantity' => '6'],
                    ['item_id' => '', 'quantity' => ''],
                    ['item_id' => $other->id, 'quantity' => ''],
                ],
            ])
            ->assertRedirect();

        $order = PurchaseOrder::firstOrFail();
        $this->assertCount(1, $order->lines);
        $this->assertSame($item->id, $order->lines->first()->inventory_item_id);
    }

    public function test_formulir_penerimaan_melalui_http_mencatat_utang(): void
    {
        $supplier = $this->supplier();
        $order = $this->order($supplier, ['SAB-001' => '5']);
        $line = $order->lines->first();

        $this->actingAs($this->storekeeper)
            ->post(route('purchase-orders.receive', $line), ['quantity' => '5', 'total_cost' => '50000'])
            ->assertRedirect();

        $this->assertSame(PurchaseOrder::RECEIVED, $order->refresh()->status);
        $this->assertSame('50000.00', app(SupplierService::class)->outstanding($supplier));
    }

    public function test_halaman_pesanan_mengikuti_izin_peran(): void
    {
        $order = $this->order($this->supplier(), ['SAB-001' => '5']);

        $this->actingAs($this->storekeeper)->get(route('purchase-orders.show', $order))->assertOk()->assertSee($order->number);
        $this->actingAs($this->receptionist)->get(route('purchase-orders.index'))->assertForbidden();
    }

    public function test_persetujuan_mencatat_pemberi_dan_waktu_lalu_pesanan_terbuka(): void
    {
        $order = $this->orders->approve($this->pendingOrder($this->supplier(), ['SAB-001' => '10']), $this->manager);

        $this->assertSame(PurchaseOrder::OPEN, $order->status);
        $this->assertSame($this->manager->id, $order->approved_by);
        $this->assertNotNull($order->approved_at);
    }

    public function test_pembuat_pesanan_tidak_dapat_menyetujui_pesanannya_sendiri(): void
    {
        $generalManager = $this->makeUserWithRole('General Manager');
        $order = $this->orders->create($this->supplier(), [['item' => $this->item('SAB-001'), 'quantity' => '2']], $generalManager);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('tidak dapat disetujui atau ditolak oleh pembuatnya sendiri');
        $this->orders->approve($order, $generalManager);
    }

    public function test_pengguna_tanpa_izin_persetujuan_tidak_dapat_menyetujui(): void
    {
        $order = $this->pendingOrder($this->supplier(), ['SAB-001' => '2']);

        $this->expectException(BusinessRuleException::class);
        $this->orders->approve($order, $this->storekeeper);
    }

    public function test_pesanan_yang_belum_disetujui_tidak_dapat_diterima(): void
    {
        $order = $this->pendingOrder($this->supplier(), ['SAB-001' => '2']);

        $this->expectException(BusinessRuleException::class);
        $this->orders->receiveLine($order->lines->first(), '1', '10000', $this->storekeeper);
    }

    public function test_penolakan_wajib_beralasan_dan_menutup_penerimaan(): void
    {
        $order = $this->pendingOrder($this->supplier(), ['SAB-001' => '2']);

        try {
            $this->orders->reject($order, $this->manager, '   ');
            $this->fail('Penolakan tanpa alasan seharusnya ditolak.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('Alasan penolakan pesanan wajib diisi.', $e->getMessage());
        }

        $rejected = $this->orders->reject($order, $this->manager, 'Harga melebihi anggaran');
        $this->assertSame(PurchaseOrder::REJECTED, $rejected->status);
        $this->assertSame('Harga melebihi anggaran', $rejected->decision_note);

        $this->expectException(BusinessRuleException::class);
        $this->orders->receiveLine($rejected->lines->first(), '1', '10000', $this->storekeeper);
    }

    public function test_pesanan_yang_menunggu_persetujuan_dapat_dibatalkan(): void
    {
        $order = $this->pendingOrder($this->supplier(), ['SAB-001' => '2']);

        $this->orders->cancel($order, $this->storekeeper);

        $this->assertSame(PurchaseOrder::CANCELLED, $order->refresh()->status);
    }

    public function test_http_persetujuan_hanya_untuk_pemegang_izin(): void
    {
        $order = $this->pendingOrder($this->supplier(), ['SAB-001' => '5']);

        $this->actingAs($this->storekeeper)
            ->post(route('purchase-orders.approve', $order))
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->post(route('purchase-orders.approve', $order))
            ->assertRedirect();

        $this->assertSame(PurchaseOrder::OPEN, $order->refresh()->status);
    }

    public function test_http_penolakan_memerlukan_alasan(): void
    {
        $order = $this->pendingOrder($this->supplier(), ['SAB-001' => '5']);

        $this->actingAs($this->manager)
            ->post(route('purchase-orders.reject', $order), ['decision_note' => ''])
            ->assertSessionHasErrors('decision_note');

        $this->assertSame(PurchaseOrder::PENDING_APPROVAL, $order->refresh()->status);
    }

    /** Pesanan dengan estimasi harga per barang, untuk menguji ambang persetujuan tingkat kedua. */
    private function pricedOrder(string $quantity, string $unitCost, ?User $creator = null): PurchaseOrder
    {
        return $this->orders->create(
            $this->supplier(),
            [['item' => $this->item('SAB-'.strtoupper(uniqid())), 'quantity' => $quantity, 'unit_cost' => $unitCost]],
            $creator ?? $this->storekeeper,
        );
    }

    public function test_estimasi_nilai_dihitung_dari_jumlah_dan_harga_per_barang(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);

        $order = $this->orders->create($this->supplier(), [
            ['item' => $this->item('SAB-001'), 'quantity' => '2.5', 'unit_cost' => '40000'],
            ['item' => $this->item('SAB-002'), 'quantity' => '3', 'unit_cost' => '10000.50'],
        ], $this->storekeeper);

        $this->assertSame('130001.50', $order->estimated_total);
    }

    public function test_ambang_aktif_mewajibkan_harga_estimasi_pada_setiap_baris(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);

        $this->expectException(BusinessRuleException::class);
        $this->orders->create($this->supplier(), [['item' => $this->item('SAB-001'), 'quantity' => '2']], $this->storekeeper);
    }

    public function test_pesanan_di_bawah_ambang_cukup_satu_tingkat_persetujuan(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);
        $order = $this->pricedOrder('2', '100000');

        $approved = $this->orders->approve($order, $this->manager);

        $this->assertSame(PurchaseOrder::OPEN, $approved->status);
    }

    public function test_pesanan_di_atas_ambang_menunggu_persetujuan_tingkat_kedua(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);
        $order = $this->pricedOrder('5', '200000');

        $afterFirst = $this->orders->approve($order, $this->manager);
        $this->assertSame(PurchaseOrder::PENDING_SECOND_APPROVAL, $afterFirst->status);
        $this->assertSame($this->manager->id, $afterFirst->first_approved_by);

        $generalManager = $this->makeUserWithRole('General Manager');
        $afterSecond = $this->orders->approve($afterFirst, $generalManager);

        $this->assertSame(PurchaseOrder::OPEN, $afterSecond->status);
        $this->assertSame($generalManager->id, $afterSecond->approved_by);
    }

    public function test_persetujuan_tingkat_kedua_memerlukan_izin_tingkat_kedua(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);
        $order = $this->orders->approve($this->pricedOrder('5', '200000'), $this->manager);

        $this->expectException(BusinessRuleException::class);
        $this->orders->approve($order, $this->makeUserWithRole('Hotel Manager'));
    }

    public function test_pemberi_persetujuan_tingkat_pertama_tidak_boleh_menyetujui_tingkat_kedua(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);
        $generalManager = $this->makeUserWithRole('General Manager');
        $order = $this->orders->approve($this->pricedOrder('5', '200000'), $generalManager);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('berbeda dari persetujuan tingkat pertama');
        $this->orders->approve($order, $generalManager);
    }

    public function test_pembuat_pesanan_tidak_boleh_menyetujui_tingkat_kedua(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);
        $generalManager = $this->makeUserWithRole('General Manager');
        $order = $this->orders->approve($this->pricedOrder('5', '200000', $generalManager), $this->manager);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('pembuatnya sendiri');
        $this->orders->approve($order, $generalManager);
    }

    public function test_penolakan_tingkat_kedua_menutup_pesanan(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);
        $order = $this->orders->approve($this->pricedOrder('5', '200000'), $this->manager);

        $rejected = $this->orders->reject($order, $this->makeUserWithRole('General Manager'), 'Di luar anggaran tahunan');

        $this->assertSame(PurchaseOrder::REJECTED, $rejected->status);
        $this->assertSame('Di luar anggaran tahunan', $rejected->decision_note);
    }

    public function test_pesanan_menunggu_tingkat_kedua_masih_dapat_dibatalkan(): void
    {
        config(['hms.purchasing.second_approval_threshold' => '1000000']);
        $order = $this->orders->approve($this->pricedOrder('5', '200000'), $this->manager);

        $cancelled = $this->orders->cancel($order, $this->storekeeper);

        $this->assertSame(PurchaseOrder::CANCELLED, $cancelled->status);
    }

    public function test_tanpa_ambang_satu_tingkat_dan_harga_estimasi_opsional(): void
    {
        config(['hms.purchasing.second_approval_threshold' => null]);

        $order = $this->orders->approve($this->pendingOrder($this->supplier(), ['SAB-001' => '3']), $this->manager);

        $this->assertSame(PurchaseOrder::OPEN, $order->status);
    }
}
