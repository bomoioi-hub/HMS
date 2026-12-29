<?php

namespace Tests\Feature\Hms;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\TaxCategory;
use App\Models\TaxRate;
use App\Services\Accounting\RestaurantJournalBackfillService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RestaurantBackfillTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private $cashier;

    private MenuItem $menu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->cashier = $this->makeUserWithRole('Restaurant Cashier');
        $this->makeTaxRate(TaxCategory::FOOD_BEVERAGE, '10');

        $category = MenuCategory::create(['name' => 'Uji', 'sort_order' => 1, 'is_active' => true]);
        $this->menu = MenuItem::create([
            'category_id' => $category->id, 'code' => 'NGR-01', 'name' => 'Nasi Goreng',
            'price' => 65000, 'station' => MenuItem::STATION_KITCHEN, 'is_available' => true, 'is_active' => true,
        ]);
    }

    /**
     * Pesanan lunas yang dibuat langsung lewat model, sehingga tidak memiliki jurnal. Ini meniru data sebelum akuntansi aktif.
     * Satu butir dibatalkan dan tidak boleh ikut dihitung.
     */
    private function legacyPaidOrder(string $tax = '14300.00', string $service = '13000.00', string $status = RestaurantOrder::STATUS_PAID): RestaurantOrder
    {
        $order = RestaurantOrder::create([
            'code' => 'RO-'.uniqid(),
            'status' => $status,
            'payment_method' => 'cash',
            'created_by' => $this->cashier->id,
            'closed_at' => Carbon::parse('2026-11-20 19:00', 'Asia/Jakarta')->utc(),
            'service_amount' => $service,
            'tax_amount' => $tax,
            'tax_rate_id' => TaxRate::latest('id')->value('id'),
        ]);

        RestaurantOrderItem::create([
            'restaurant_order_id' => $order->id, 'menu_item_id' => $this->menu->id, 'item_name' => 'Nasi Goreng',
            'unit_price' => '65000.00', 'quantity' => 2, 'line_total' => '130000.00',
            'station' => 'kitchen', 'kitchen_status' => RestaurantOrderItem::SERVED,
        ]);
        RestaurantOrderItem::create([
            'restaurant_order_id' => $order->id, 'menu_item_id' => $this->menu->id, 'item_name' => 'Batal',
            'unit_price' => '15000.00', 'quantity' => 1, 'line_total' => '15000.00',
            'station' => 'kitchen', 'kitchen_status' => RestaurantOrderItem::CANCELLED,
        ]);

        return $order;
    }

    private function journalSides(int $orderId): array
    {
        return JournalEntry::where('source_type', JournalEntry::SOURCE_RESTAURANT_ORDER)
            ->where('source_id', $orderId)
            ->firstOrFail()
            ->lines->mapWithKeys(fn (JournalLine $line) => [
                $line->account->code => [(float) $line->debit, (float) $line->credit],
            ])->all();
    }

    public function test_pesanan_lunas_lama_dijurnal_dari_subtotal_tanpa_butir_batal(): void
    {
        $order = $this->legacyPaidOrder();

        $result = app(RestaurantJournalBackfillService::class)->run();

        $this->assertSame(1, $result['journaled']);
        $this->assertSame([], $result['failed']);
        $this->assertSame([
            Account::CASH => [157300.0, 0.0],
            Account::FOOD_BEVERAGE_REVENUE => [0.0, 130000.0],
            Account::SERVICE_REVENUE => [0.0, 13000.0],
            Account::PBJT_PAYABLE => [0.0, 14300.0],
        ], $this->journalSides($order->id));
    }

    public function test_tanggal_jurnal_mengikuti_tanggal_pesanan_ditutup(): void
    {
        $order = $this->legacyPaidOrder();

        app(RestaurantJournalBackfillService::class)->run();

        $this->assertSame('2026-11-20', JournalEntry::where('source_id', $order->id)->value('entry_date')->format('Y-m-d'));
    }

    public function test_pbjt_yang_tidak_sesuai_tarif_ditolak_dan_tidak_dijurnal(): void
    {
        $order = $this->legacyPaidOrder('99999.00');

        $result = app(RestaurantJournalBackfillService::class)->run();

        $this->assertSame(0, $result['journaled']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame($order->id, $result['failed'][0]['order_id']);
        $this->assertSame(0, JournalEntry::where('source_type', JournalEntry::SOURCE_RESTAURANT_ORDER)->count());
    }

    public function test_pesanan_dibebankan_ke_kamar_tidak_dijurnal_ulang(): void
    {
        $this->legacyPaidOrder('14300.00', '13000.00', RestaurantOrder::STATUS_CHARGED_TO_ROOM);

        $result = app(RestaurantJournalBackfillService::class)->run();

        $this->assertSame(0, $result['journaled']);
        $this->assertSame(0, JournalEntry::where('source_type', JournalEntry::SOURCE_RESTAURANT_ORDER)->count());
    }

    public function test_menjalankan_ulang_backfill_tidak_menjurnal_dua_kali(): void
    {
        $this->legacyPaidOrder();

        app(RestaurantJournalBackfillService::class)->run();
        $second = app(RestaurantJournalBackfillService::class)->run();

        $this->assertSame(0, $second['journaled']);
        $this->assertSame(1, JournalEntry::where('source_type', JournalEntry::SOURCE_RESTAURANT_ORDER)->count());
    }

    public function test_mode_uji_coba_menghitung_tanpa_menulis_jurnal(): void
    {
        $this->legacyPaidOrder();

        $result = app(RestaurantJournalBackfillService::class)->run(true);

        $this->assertSame(1, $result['journaled']);
        $this->assertSame(0, JournalEntry::where('source_type', JournalEntry::SOURCE_RESTAURANT_ORDER)->count());
    }

    public function test_perintah_artisan_menampilkan_jumlah_pesanan(): void
    {
        $this->legacyPaidOrder();

        $this->artisan('accounting:backfill-restaurant', ['--dry-run' => true])
            ->expectsOutput('Akan dijurnal: 1 pesanan.')
            ->assertSuccessful();
    }

    public function test_service_charge_yang_tidak_sesuai_tarif_ditolak_dan_tidak_dijurnal(): void
    {
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '10');
        $order = $this->legacyPaidOrder('14300.00', '99999.00');
        $order->update(['service_tax_rate_id' => $this->serviceRateId()]);

        $result = app(RestaurantJournalBackfillService::class)->run();

        $this->assertSame(0, $result['journaled']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame($order->id, $result['failed'][0]['order_id']);
        $this->assertSame(0, JournalEntry::where('source_type', JournalEntry::SOURCE_RESTAURANT_ORDER)->count());
    }

    public function test_service_charge_sesuai_tarif_tersimpan_dijurnal(): void
    {
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '10');
        $order = $this->legacyPaidOrder('14300.00', '13000.00');
        $order->update(['service_tax_rate_id' => $this->serviceRateId()]);

        $result = app(RestaurantJournalBackfillService::class)->run();

        $this->assertSame(1, $result['journaled']);
        $this->assertCount(0, $result['failed']);
    }

    private function serviceRateId(): int
    {
        return TaxRate::query()
            ->whereHas('category', fn ($q) => $q->where('code', TaxCategory::SERVICE_CHARGE))
            ->where('rate_percent', 10)
            ->value('id');
    }
}
