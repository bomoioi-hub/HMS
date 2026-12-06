<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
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

    private $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedChartOfAccounts();
        $this->orders = app(PurchaseOrderService::class);
        $this->inventory = app(InventoryService::class);
        $this->storekeeper = $this->makeUserWithRole('Storekeeper');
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

    private function order(Supplier $supplier, array $quantities): PurchaseOrder
    {
        $lines = [];
        foreach ($quantities as $code => $quantity) {
            $lines[] = ['item' => $this->item($code), 'quantity' => $quantity];
        }

        return $this->orders->create($supplier, $lines, $this->storekeeper, 'Stok bulanan');
    }

    public function test_pesanan_dibuat_terbuka_dengan_nomor_dan_baris(): void
    {
        $order = $this->order($this->supplier(), ['SAB-001' => '10', 'SAB-002' => '4']);

        $this->assertSame(PurchaseOrder::OPEN, $order->status);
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
}
