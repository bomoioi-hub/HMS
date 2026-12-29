<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\JournalLine;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Models\RfidCard;
use App\Models\Room;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Folio\CheckInService;
use App\Services\Folio\FolioService;
use App\Services\Reservations\ReservationService;
use App\Services\Restaurant\RestaurantOrderService;
use App\Services\Rfid\RfidCardService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

/**
 * Dua permintaan yang membaca data sebelum salah satunya selesai diwakili oleh dua instance model:
 * instance kedua masih memuat status lama ketika diproses.
 */
class StaleRequestTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private Room $room;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::FOOD_BEVERAGE, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
        $this->room = $this->makeRoom($this->makeRoomType(), '601');
        $this->manager = $this->makeUserWithRole('General Manager');
    }

    public function test_pesanan_restoran_tidak_dibebankan_dua_kali_ke_folio(): void
    {
        $reservation = $this->checkIn($this->reservation());
        $order = $this->orderReadyToClose();
        $stale = RestaurantOrder::findOrFail($order->id);
        $pos = app(RestaurantOrderService::class);

        $pos->chargeToRoom($order, $reservation, $this->manager);
        $this->assertRejected(fn () => $pos->chargeToRoom($stale, $reservation, $this->manager));

        $this->assertSame(1, FolioEntry::where('category', 'restaurant')->count());
    }

    public function test_entri_tidak_dapat_masuk_ke_folio_yang_baru_saja_ditutup(): void
    {
        $reservation = $this->checkIn($this->reservation());
        $stale = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        Folio::whereKey($stale->id)->update(['status' => Folio::CLOSED]);
        $entries = FolioEntry::count();

        $this->assertRejected(fn () => app(FolioService::class)->post($stale, 'charge', 'laundry', 'Laundry', '50000', $this->manager));

        $this->assertSame($entries, FolioEntry::count());
    }

    public function test_reservasi_yang_baru_saja_check_in_tidak_dapat_dibatalkan(): void
    {
        $reservation = $this->reservation();
        $stale = Reservation::findOrFail($reservation->id);
        $this->checkIn($reservation);

        $this->assertRejected(fn () => app(ReservationService::class)->cancel($stale, $this->manager, 'Tamu batal'));

        $this->assertSame(Reservation::CHECKED_IN, $reservation->refresh()->status);
    }

    public function test_kartu_aktif_dinonaktifkan_saat_reservasi_dibatalkan(): void
    {
        $reservation = $this->reservation();
        $card = $this->issueCard($reservation);

        app(ReservationService::class)->cancel($reservation, $this->manager, 'Tamu batal');

        $this->assertSame(RfidCard::EXPIRED, $card->refresh()->status);
    }

    public function test_kartu_aktif_dinonaktifkan_saat_tamu_tidak_datang(): void
    {
        $reservation = $this->reservation();
        $card = $this->issueCard($reservation);
        $this->travel(1)->days();

        app(ReservationService::class)->markNoShow($reservation);

        $this->assertSame(RfidCard::EXPIRED, $card->refresh()->status);
    }

    public function test_pembalikan_deposit_ditolak_jika_sebagian_sudah_dikembalikan(): void
    {
        $reservation = $this->checkIn($this->reservation(['deposit_amount' => '500000']));
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        $folios = app(FolioService::class);
        $folios->post($folio, 'deposit_refund', 'payment', 'Sebagian', '200000', $this->manager, 'cash');
        $deposit = FolioEntry::where('folio_id', $folio->id)->where('type', 'deposit')->firstOrFail();

        $this->assertRejected(fn () => $folios->reverse($deposit, $this->manager, 'Salah catat'));

        $liability = JournalLine::where('account_id', Account::where('code', Account::DEPOSIT_LIABILITY)->value('id'));
        $this->assertSame(300000.0, (float) $liability->sum('credit') - (float) $liability->sum('debit'));
    }

    public function test_folio_reservasi_batal_menolak_entri_baru(): void
    {
        $reservation = $this->reservation();
        app(ReservationService::class)->cancel($reservation, $this->manager, 'Tamu batal');

        $this->actingAs($this->manager)->post(route('folio.post', $reservation), [
            'kind' => 'payment', 'description' => 'Pembayaran', 'amount' => 100000, 'payment_method' => 'cash',
        ])->assertSessionHas('error');

        $this->assertSame(0, FolioEntry::count());
    }

    public function test_nominal_folio_di_bawah_satu_sen_ditolak_tanpa_kesalahan_server(): void
    {
        $reservation = $this->checkIn($this->reservation());

        $this->actingAs($this->manager)->post(route('folio.post', $reservation), [
            'kind' => 'charge', 'category' => 'laundry', 'description' => 'Laundry', 'amount' => '0.001',
        ])->assertRedirect()->assertSessionHas('error');
    }

    public function test_pesanan_kosong_dapat_dibatalkan_dan_meja_kembali_tersedia(): void
    {
        $table = $this->table();
        $order = app(RestaurantOrderService::class)->open($table, null, $this->manager);

        $this->actingAs($this->manager)->post('/restoran/pesanan/'.$order->id.'/batal')
            ->assertRedirect(route('restaurant.index'))->assertSessionHas('success');

        $this->assertSame(RestaurantOrder::STATUS_CANCELLED, $order->refresh()->status);
        $this->assertSame(RestaurantTable::AVAILABLE, $table->refresh()->status);
    }

    public function test_pesanan_yang_sudah_dikirim_ke_dapur_tidak_dapat_dibatalkan(): void
    {
        $order = $this->orderReadyToClose();

        $this->actingAs($this->manager)->post('/restoran/pesanan/'.$order->id.'/batal')->assertSessionHas('error');

        $this->assertSame(RestaurantOrder::STATUS_OPEN, $order->refresh()->status);
    }

    private function assertRejected(Closure $action): void
    {
        try {
            $action();
        } catch (BusinessRuleException) {
            return;
        }

        $this->fail('Permintaan seharusnya ditolak oleh aturan bisnis.');
    }

    /** @param array<string, mixed> $overrides */
    private function reservation(array $overrides = []): Reservation
    {
        return app(ReservationService::class)->create($overrides + [
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
        ], $this->manager);
    }

    private function checkIn(Reservation $reservation): Reservation
    {
        return app(CheckInService::class)->checkIn($reservation, $this->manager);
    }

    private function issueCard(Reservation $reservation): RfidCard
    {
        $issuance = app(RfidCardService::class)->issue($reservation, $this->makeEncoder(), $this->manager, 'kartu-'.$reservation->id);

        return RfidCard::findOrFail($issuance->rfid_card_id);
    }

    private function table(): RestaurantTable
    {
        return RestaurantTable::create([
            'code' => 'T-'.uniqid(), 'name' => 'Meja uji', 'seats' => 2,
            'status' => RestaurantTable::AVAILABLE, 'is_active' => true,
        ]);
    }

    private function orderReadyToClose(): RestaurantOrder
    {
        $category = MenuCategory::create(['name' => 'Uji '.uniqid(), 'sort_order' => 1, 'is_active' => true]);
        $menu = MenuItem::create([
            'category_id' => $category->id, 'code' => 'T-'.uniqid(), 'name' => 'Nasi Goreng',
            'price' => 65000, 'station' => MenuItem::STATION_KITCHEN, 'is_available' => true, 'is_active' => true,
        ]);
        $pos = app(RestaurantOrderService::class);
        $order = $pos->open($this->table(), null, $this->manager);
        $pos->addItem($order, $menu, 1, null, $this->manager);
        $pos->sendKot($order, $this->manager);

        return $order;
    }
}
