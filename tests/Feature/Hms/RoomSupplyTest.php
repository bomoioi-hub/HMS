<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\HousekeepingTask;
use App\Models\InventoryItem;
use App\Models\Room;
use App\Models\RoomTypeSupply;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingTaskService;
use App\Services\Housekeeping\RoomSupplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RoomSupplyTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private HousekeepingTaskService $tasks;

    private RoomSupplyService $supplies;

    private Room $room;

    private HousekeepingTask $task;

    private User $cleaner;

    private InventoryItem $sprei;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedChartOfAccounts();

        $this->tasks = app(HousekeepingTaskService::class);
        $this->supplies = app(RoomSupplyService::class);

        $type = $this->makeRoomType('LNN');
        $this->room = $this->makeRoom($type, '401', Room::VACANT_DIRTY);
        $supervisor = $this->makeUserWithRole('Housekeeping Manager');
        $this->cleaner = $this->makeUserWithRole('Housekeeping Staff');

        $this->task = $this->tasks->assign($this->room, $this->cleaner, $supervisor);
        $this->tasks->start($this->task, $this->cleaner);

        $this->sprei = $this->stockedItem('SPR-QN', '10.000', '100000.00');
        RoomTypeSupply::factory()->create([
            'room_type_id' => $type->id,
            'inventory_item_id' => $this->sprei->id,
            'quantity_per_clean' => '2.000',
        ]);
    }

    private function stockedItem(string $code, string $onHand, string $value): InventoryItem
    {
        return InventoryItem::factory()->create([
            'code' => $code,
            'name' => 'Barang '.$code,
            'on_hand' => $onHand,
            'stock_value' => $value,
        ]);
    }

    public function test_pemakaian_linen_tercatat_per_kamar_dan_mengurangi_stok(): void
    {
        $count = $this->supplies->recordCleaningSupplies($this->task, $this->cleaner);

        $this->assertSame(1, $count);
        $this->assertSame('8.000', $this->sprei->refresh()->on_hand);

        $movement = StockMovement::where('inventory_item_id', $this->sprei->id)->firstOrFail();
        $this->assertSame($this->room->id, $movement->room_id);
        $this->assertNotNull($this->task->refresh()->supplies_recorded_at);
    }

    public function test_stok_tidak_cukup_membatalkan_seluruh_pencatatan(): void
    {
        $kurang = $this->stockedItem('HDK-KCL', '1.000', '5000.00');
        $this->room->update(['room_type_id' => $this->room->room_type_id]);
        RoomTypeSupply::factory()->create([
            'room_type_id' => $this->room->room_type_id,
            'inventory_item_id' => $kurang->id,
            'quantity_per_clean' => '5.000',
        ]);

        $this->expectException(BusinessRuleException::class);

        try {
            $this->supplies->recordCleaningSupplies($this->task, $this->cleaner);
        } finally {
            $this->assertSame(0, StockMovement::count());
            $this->assertSame('10.000', $this->sprei->refresh()->on_hand);
            $this->assertNull($this->task->refresh()->supplies_recorded_at);
        }
    }

    public function test_pemakaian_tidak_dapat_dicatat_dua_kali(): void
    {
        $this->supplies->recordCleaningSupplies($this->task, $this->cleaner);

        try {
            $this->supplies->recordCleaningSupplies($this->task, $this->cleaner);
            $this->fail('Pencatatan kedua seharusnya ditolak.');
        } catch (BusinessRuleException) {
            $this->assertSame(1, StockMovement::count());
            $this->assertSame('8.000', $this->sprei->refresh()->on_hand);
        }
    }

    public function test_staf_yang_tidak_ditugaskan_tidak_dapat_mencatat(): void
    {
        $other = $this->makeUserWithRole('Housekeeping Staff');

        $this->expectException(BusinessRuleException::class);
        $this->supplies->recordCleaningSupplies($this->task, $other);
    }

    public function test_tugas_yang_belum_dimulai_tidak_dapat_mencatat(): void
    {
        $this->task->update(['status' => HousekeepingTask::STATUS_PENDING]);

        $this->expectException(BusinessRuleException::class);
        $this->supplies->recordCleaningSupplies($this->task->refresh(), $this->cleaner);
    }

    public function test_tipe_kamar_tanpa_kebutuhan_linen_ditolak(): void
    {
        RoomTypeSupply::query()->delete();

        $this->expectException(BusinessRuleException::class);
        $this->supplies->recordCleaningSupplies($this->task, $this->cleaner);
    }

    public function test_rute_pencatatan_linen_mengembalikan_pesan_sukses(): void
    {
        $this->actingAs($this->cleaner)
            ->post(route('housekeeping.supplies', $this->task))
            ->assertSessionHas('success');

        $this->assertSame(1, StockMovement::count());
    }
}
