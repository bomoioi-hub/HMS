<?php

namespace Tests\Feature\Hms;

use App\Models\AuditLog;
use App\Models\InventoryItem;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class InventoryItemManagementTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private $storekeeper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedChartOfAccounts();
        $this->storekeeper = $this->makeUserWithRole('Storekeeper');
    }

    private function item(string $code = 'SAB-001'): InventoryItem
    {
        return app(InventoryService::class)->createItem($code, 'Sabun cair', 'botol', $this->storekeeper);
    }

    public function test_pengelola_persediaan_mengubah_nama_satuan_dan_stok_minimum(): void
    {
        $item = $this->item();

        $this->actingAs($this->storekeeper)
            ->put(route('inventory.items.update', $item), [
                'name' => 'Sabun cair isi ulang',
                'unit' => 'liter',
                'minimum_quantity' => '3',
            ])
            ->assertSessionHas('success');

        $item->refresh();
        $this->assertSame('Sabun cair isi ulang', $item->name);
        $this->assertSame('liter', $item->unit);
        $this->assertSame('3.000', (string) $item->minimum_quantity);
        $this->assertTrue(AuditLog::where('action', 'inventory.item_updated')->exists());
    }

    public function test_pengubahan_tidak_menyentuh_saldo_dan_biaya(): void
    {
        $item = $this->item();
        app(InventoryService::class)->receive($item, '4', '20000', 'cash', $this->storekeeper);

        $this->actingAs($this->storekeeper)
            ->put(route('inventory.items.update', $item), [
                'name' => 'Sabun cair',
                'unit' => 'botol',
                'minimum_quantity' => '',
            ]);

        $item->refresh();
        $this->assertSame('4.000', (string) $item->on_hand);
        $this->assertSame('20000.00', (string) $item->stock_value);
    }

    public function test_pengguna_tanpa_izin_tidak_dapat_mengubah_barang(): void
    {
        $item = $this->item();
        $manajer = $this->makeUserWithRole('Hotel Manager');

        $this->actingAs($manajer)
            ->put(route('inventory.items.update', $item), [
                'name' => 'Diubah',
                'unit' => 'botol',
            ])
            ->assertForbidden();

        $this->assertSame('Sabun cair', $item->fresh()->name);
    }

    public function test_stok_minimum_negatif_ditolak(): void
    {
        $item = $this->item();

        $this->actingAs($this->storekeeper)
            ->put(route('inventory.items.update', $item), [
                'name' => 'Sabun cair',
                'unit' => 'botol',
                'minimum_quantity' => '-1',
            ])
            ->assertSessionHasErrors('minimum_quantity');

        $this->assertNull($item->fresh()->minimum_quantity);
    }

    public function test_barang_nonaktif_tidak_dapat_diterima_dan_dapat_diaktifkan_kembali(): void
    {
        $item = $this->item();

        $this->actingAs($this->storekeeper)
            ->post(route('inventory.items.status', $item), ['is_active' => 0])
            ->assertSessionHas('success');
        $this->assertFalse($item->fresh()->is_active);

        $this->actingAs($this->storekeeper)
            ->post(route('inventory.receive', $item), [
                'quantity' => '2',
                'total_cost' => '10000',
                'payment_method' => 'cash',
            ])
            ->assertSessionHas('error');
        $this->assertSame('0.000', (string) $item->fresh()->on_hand);

        $this->actingAs($this->storekeeper)
            ->post(route('inventory.items.status', $item), ['is_active' => 1]);
        $this->assertTrue($item->fresh()->is_active);
        $this->assertTrue(AuditLog::where('action', 'inventory.item_status_changed')->exists());
    }

    public function test_peringatan_stok_menipis_hanya_untuk_barang_aktif_dengan_batas(): void
    {
        $menipis = $this->item('SAB-001');
        $menipis->update(['on_hand' => '2.000', 'stock_value' => '20000.00', 'minimum_quantity' => '5']);

        $cukup = $this->item('SAB-002');
        $cukup->update(['on_hand' => '10.000', 'stock_value' => '100000.00', 'minimum_quantity' => '5']);

        $tanpaBatas = InventoryItem::create([
            'code' => 'SAB-003', 'name' => 'Pembersih lantai', 'unit' => 'botol',
            'on_hand' => '0', 'stock_value' => '0', 'is_active' => true,
        ]);

        $this->actingAs($this->storekeeper)
            ->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('Stok menipis: 1 barang')
            ->assertSee('Sabun cair (SAB-001)')
            ->assertDontSee('Sabun cair (SAB-002)');

        $this->assertTrue($menipis->fresh()->isLowStock());
        $this->assertFalse($cukup->fresh()->isLowStock());
        $this->assertFalse($tanpaBatas->fresh()->isLowStock());
    }
}
