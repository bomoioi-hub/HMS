<?php

namespace Tests\Feature\Hms;

use App\Models\AuditLog;
use App\Models\InventoryItem;
use App\Models\RoomType;
use App\Models\RoomTypeSupply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class LinenRequirementTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private RoomType $type;

    private InventoryItem $sprei;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        $this->type = $this->makeRoomType('LNN');
        $this->sprei = InventoryItem::factory()->create(['name' => 'Sprei', 'is_active' => true]);
        $this->manager = $this->makeUserWithRole('Storekeeper');
    }

    public function test_pengelola_dapat_menetapkan_kebutuhan_dan_tercatat_di_jejak_audit(): void
    {
        $this->actingAs($this->manager)
            ->post(route('inventory.linen.store'), [
                'room_type_id' => $this->type->id,
                'inventory_item_id' => $this->sprei->id,
                'quantity_per_clean' => '2',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('inventory.linen.index'));

        $this->assertDatabaseHas('room_type_supplies', [
            'room_type_id' => $this->type->id,
            'inventory_item_id' => $this->sprei->id,
        ]);
        $this->assertTrue(AuditLog::where('action', 'room_supply.requirement_set')->exists());
    }

    public function test_menetapkan_barang_yang_sama_memperbarui_jumlah_tanpa_baris_ganda(): void
    {
        RoomTypeSupply::factory()->create([
            'room_type_id' => $this->type->id,
            'inventory_item_id' => $this->sprei->id,
            'quantity_per_clean' => '1.000',
        ]);

        $this->actingAs($this->manager)->post(route('inventory.linen.store'), [
            'room_type_id' => $this->type->id,
            'inventory_item_id' => $this->sprei->id,
            'quantity_per_clean' => '3',
        ]);

        $supplies = RoomTypeSupply::where('room_type_id', $this->type->id)->get();
        $this->assertCount(1, $supplies);
        $this->assertSame('3.000', (string) $supplies->first()->quantity_per_clean);
    }

    public function test_jumlah_nol_atau_negatif_ditolak(): void
    {
        $this->actingAs($this->manager)
            ->post(route('inventory.linen.store'), [
                'room_type_id' => $this->type->id,
                'inventory_item_id' => $this->sprei->id,
                'quantity_per_clean' => '0',
            ])
            ->assertSessionHasErrors('quantity_per_clean');

        $this->assertDatabaseCount('room_type_supplies', 0);
    }

    public function test_barang_nonaktif_ditolak_dengan_pesan_bisnis(): void
    {
        $nonaktif = InventoryItem::factory()->create(['is_active' => false]);

        $this->actingAs($this->manager)
            ->post(route('inventory.linen.store'), [
                'room_type_id' => $this->type->id,
                'inventory_item_id' => $nonaktif->id,
                'quantity_per_clean' => '1',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('room_type_supplies', 0);
    }

    public function test_kebutuhan_dapat_dihapus_dan_penghapusan_tercatat(): void
    {
        $supply = RoomTypeSupply::factory()->create([
            'room_type_id' => $this->type->id,
            'inventory_item_id' => $this->sprei->id,
        ]);

        $this->actingAs($this->manager)
            ->delete(route('inventory.linen.destroy', $supply))
            ->assertRedirect(route('inventory.linen.index'));

        $this->assertDatabaseMissing('room_type_supplies', ['id' => $supply->id]);
        $this->assertTrue(AuditLog::where('action', 'room_supply.requirement_removed')->exists());
    }

    public function test_pengguna_yang_hanya_dapat_membaca_tidak_dapat_mengubah(): void
    {
        $viewer = $this->makeUserWithRole('Housekeeping Staff');
        $viewer->givePermissionTo('inventory.view');

        $this->actingAs($viewer)->get(route('inventory.linen.index'))->assertOk();

        $this->actingAs($viewer)
            ->post(route('inventory.linen.store'), [
                'room_type_id' => $this->type->id,
                'inventory_item_id' => $this->sprei->id,
                'quantity_per_clean' => '1',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('room_type_supplies', 0);
    }
}
