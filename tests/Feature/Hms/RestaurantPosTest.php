<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Folio;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\RestaurantTable;
use App\Models\TaxCategory;
use App\Models\TaxRate;
use App\Services\Folio\CheckInService;
use App\Services\Reservations\ReservationService;
use App\Services\Restaurant\RestaurantOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RestaurantPosTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private RestaurantOrderService $pos;

    private $waiter;

    private $cashier;

    private $chef;

    private MenuItem $nasiGoreng;

    private MenuItem $esTeh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->pos = app(RestaurantOrderService::class);
        $this->waiter = $this->makeUserWithRole('Restaurant Manager');
        $this->cashier = $this->makeUserWithRole('Restaurant Cashier');
        $this->chef = $this->makeUserWithRole('Kitchen Staff');
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::FOOD_BEVERAGE, '10');
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');

        $category = MenuCategory::create(['name' => 'Uji '.uniqid(), 'sort_order' => 1, 'is_active' => true]);
        $this->nasiGoreng = MenuItem::create([
            'category_id' => $category->id, 'code' => 'T-'.uniqid(), 'name' => 'Nasi Goreng',
            'price' => 65000, 'station' => MenuItem::STATION_KITCHEN, 'is_available' => true, 'is_active' => true,
        ]);
        $this->esTeh = MenuItem::create([
            'category_id' => $category->id, 'code' => 'T-'.uniqid(), 'name' => 'Es Teh',
            'price' => 15000, 'station' => MenuItem::STATION_BAR, 'is_available' => true, 'is_active' => true,
        ]);
    }

    private function table(): RestaurantTable
    {
        return RestaurantTable::create([
            'code' => 'T-'.uniqid(), 'name' => 'Meja uji', 'seats' => 2,
            'status' => RestaurantTable::AVAILABLE, 'is_active' => true,
        ]);
    }

    public function test_pesanan_dihitung_tepat_dan_ko_t_dipisah_per_stasiun(): void
    {
        $order = $this->pos->open($this->table(), null, $this->waiter);
        $this->assertSame(RestaurantTable::OCCUPIED, $order->table->refresh()->status);

        $this->pos->addItem($order, $this->nasiGoreng, 2, null, $this->waiter);
        $this->pos->addItem($order, $this->esTeh, 1, null, $this->waiter);

        $this->assertSame('145000.00', $this->pos->subtotal($order));

        $tickets = $this->pos->sendKot($order->refresh(), $this->waiter);
        $this->assertCount(2, $tickets);
        $this->assertSame(
            [MenuItem::STATION_BAR, MenuItem::STATION_KITCHEN],
            collect($tickets)->pluck('station')->sort()->values()->all(),
        );
        $this->assertSame(0, $order->items()->where('kitchen_status', RestaurantOrderItem::PENDING)->count());
    }

    public function test_pembayaran_ditolak_selama_masih_ada_item_belum_dikirim(): void
    {
        $order = $this->pos->open($this->table(), null, $this->waiter);
        $this->pos->addItem($order, $this->nasiGoreng, 1, null, $this->waiter);

        $this->expectException(BusinessRuleException::class);
        $this->pos->pay($order->refresh(), 'cash', $this->cashier);
    }

    public function test_pembayaran_lunas_membebaskan_meja(): void
    {
        $table = $this->table();
        $order = $this->pos->open($table, null, $this->waiter);
        $this->pos->addItem($order, $this->nasiGoreng, 1, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->pos->pay($order->refresh(), 'qris', $this->cashier);

        $this->assertSame(RestaurantOrder::STATUS_PAID, $order->refresh()->status);
        $this->assertSame(RestaurantTable::AVAILABLE, $table->refresh()->status);
    }

    public function test_meja_yang_terisi_tidak_bisa_dibuka_dua_kali(): void
    {
        $table = $this->table();
        $this->pos->open($table, null, $this->waiter);

        $this->expectException(BusinessRuleException::class);
        $this->pos->open($table->refresh(), null, $this->waiter);
    }

    public function test_item_hanya_dibatalkan_sebelum_dikirim_ke_dapur(): void
    {
        $order = $this->pos->open(null, 'Tamu Umum', $this->waiter);
        $item = $this->pos->addItem($order, $this->esTeh, 1, null, $this->waiter);
        $this->pos->cancelPendingItem($item, $this->waiter);

        $this->assertSame('0.00', $this->pos->subtotal($order->refresh()));

        $sent = $this->pos->addItem($order, $this->esTeh, 1, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->expectException(BusinessRuleException::class);
        $this->pos->cancelPendingItem($sent->refresh(), $this->waiter);
    }

    public function test_dapur_menandai_siap_lalu_pelayan_menyajikan(): void
    {
        $order = $this->pos->open(null, 'Tamu Umum', $this->waiter);
        $item = $this->pos->addItem($order, $this->nasiGoreng, 1, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->pos->markItemReady($item->refresh(), $this->chef);
        $this->assertSame(RestaurantOrderItem::READY, $item->refresh()->kitchen_status);

        $this->pos->markItemServed($item, $this->waiter);
        $this->assertSame(RestaurantOrderItem::SERVED, $item->refresh()->kitchen_status);
    }

    public function test_kasir_tidak_dapat_mengubah_status_dapur(): void
    {
        $order = $this->pos->open(null, 'Tamu Umum', $this->waiter);
        $item = $this->pos->addItem($order, $this->nasiGoreng, 1, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->expectException(BusinessRuleException::class);
        $this->pos->markItemReady($item->refresh(), $this->cashier);
    }

    public function test_bebankan_ke_folio_tamu_yang_sedang_menginap(): void
    {
        $type = $this->makeRoomType('DLX', 1000000);
        $room = $this->makeRoom($type, '601');
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'rate_per_night' => 1000000,
        ], $this->waiter);
        app(CheckInService::class)->checkIn($reservation, $this->waiter);

        $order = $this->pos->open(null, 'Tamu 601', $this->waiter);
        $this->pos->addItem($order, $this->nasiGoreng, 2, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->pos->chargeToRoom($order->refresh(), $reservation->refresh(), $this->cashier);

        $this->assertSame(RestaurantOrder::STATUS_CHARGED_TO_ROOM, $order->refresh()->status);
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        // Kamar 2.000.000 + biaya restoran 130.000 + PBJT makanan dan minuman 10% (13.000).
        $this->assertSame('2143000.00', $folio->balance());
        $this->assertTrue($folio->entries()
            ->where('type', 'charge')
            ->where('category', 'restaurant')
            ->where('amount', '130000.00')
            ->exists());
        $this->assertTrue($folio->entries()
            ->where('type', 'charge')
            ->where('category', 'pbjt_makanan_minuman')
            ->where('amount', '13000.00')
            ->exists());
    }

    public function test_tamu_belum_check_in_tidak_dapat_dibebankan(): void
    {
        $type = $this->makeRoomType('STD', 500000);
        $room = $this->makeRoom($type, '602');
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDay()->toDateString(),
            'rate_per_night' => 500000,
        ], $this->waiter);

        $order = $this->pos->open(null, 'Tamu 602', $this->waiter);
        $this->pos->addItem($order, $this->esTeh, 1, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->expectException(BusinessRuleException::class);
        $this->pos->chargeToRoom($order->refresh(), $reservation, $this->cashier);
    }

    public function test_halaman_restoran_dan_dapur_dapat_dirender(): void
    {
        $order = $this->pos->open($this->table(), null, $this->waiter);
        $this->pos->addItem($order, $this->nasiGoreng, 1, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->actingAs($this->waiter)->get(route('restaurant.index'))->assertOk();
        $this->actingAs($this->waiter)->get(route('restaurant.orders.show', $order))->assertOk()->assertSee('Nasi Goreng');
        $this->actingAs($this->chef)->get(route('kitchen.index'))->assertOk()->assertSee('Nasi Goreng');
        $this->actingAs($this->cashier)->get(route('kitchen.index'))->assertForbidden();
    }

    public function test_service_charge_dihitung_dari_subtotal_dan_pbjt_dari_subtotal_ditambah_service(): void
    {
        // Tarif service 0% dari setUp diakhiri kemarin, lalu tarif 10% berlaku mulai hari ini.
        TaxRate::query()
            ->whereHas('category', fn ($q) => $q->where('code', TaxCategory::SERVICE_CHARGE))
            ->update(['effective_to' => now('Asia/Jakarta')->subDay()->toDateString()]);
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '10', now('Asia/Jakarta')->toDateString());

        $order = $this->pos->open(null, 'Tamu service', $this->waiter);
        $this->pos->addItem($order, $this->nasiGoreng, 2, null, $this->waiter);
        $this->pos->sendKot($order->refresh(), $this->waiter);

        $this->pos->pay($order->refresh(), 'cash', $this->cashier);

        $order->refresh();
        // Subtotal 130.000, service 10% = 13.000, PBJT 10% dari 143.000 = 14.300.
        $this->assertSame('13000.00', (string) $order->service_amount);
        $this->assertSame('14300.00', (string) $order->tax_amount);
        $this->assertSame('157300.00', $this->pos->total($order));
        // Tarif service charge yang dipakai disimpan agar nominalnya dapat diverifikasi saat backfill.
        $this->assertSame(
            TaxRate::query()
                ->whereHas('category', fn ($q) => $q->where('code', TaxCategory::SERVICE_CHARGE))
                ->where('rate_percent', 10)
                ->value('id'),
            $order->service_tax_rate_id,
        );
    }
}
