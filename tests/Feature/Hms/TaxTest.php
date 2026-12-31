<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Folio;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\TaxCategory;
use App\Models\TaxRate;
use App\Services\Folio\CheckInService;
use App\Services\Reservations\ReservationService;
use App\Services\Restaurant\RestaurantOrderService;
use App\Services\Tax\TaxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class TaxTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private TaxService $tax;

    private $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->tax = app(TaxService::class);
        $this->accountant = $this->makeUserWithRole('Accounting Manager');
    }

    private function category(string $code): TaxCategory
    {
        return TaxCategory::where('code', $code)->firstOrFail();
    }

    public function test_tarif_harus_berada_dalam_rentang_undang_undang(): void
    {
        $special = $this->category(TaxCategory::ENTERTAINMENT_SPECIAL);

        try {
            $this->tax->createRate($special, 'Kota Medan', '10', '2026-01-01', null, 'Perda uji', $this->accountant);
            $this->fail('Tarif 10% di luar rentang hiburan khusus seharusnya ditolak.');
        } catch (BusinessRuleException) {
        }

        $rate = $this->tax->createRate($special, 'Kota Medan', '45', '2026-01-01', null, 'Perda uji', $this->accountant);
        $this->assertSame('45.00', (string) $rate->rate_percent);
    }

    public function test_tarif_tanpa_dasar_hukum_ditolak(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->tax->createRate($this->category(TaxCategory::HOTEL), 'Kota Medan', '10', '2026-01-01', null, '  ', $this->accountant);
    }

    public function test_rentang_tanggal_tidak_boleh_tumpang_tindih_untuk_wilayah_yang_sama(): void
    {
        $hotel = $this->category(TaxCategory::HOTEL);
        $this->tax->createRate($hotel, 'Kota Medan', '10', '2026-01-01', '2026-12-31', 'Perda uji', $this->accountant);

        try {
            $this->tax->createRate($hotel, 'Kota Medan', '8', '2026-06-01', null, 'Perda uji', $this->accountant);
            $this->fail('Rentang yang tumpang tindih seharusnya ditolak oleh basis data.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('tumpang tindih', $e->getMessage());
        }

        // Wilayah lain dan periode berikutnya yang bersambung tetap diizinkan.
        $this->tax->createRate($hotel, 'Kota Lain', '8', '2026-01-01', null, 'Perda uji', $this->accountant);
        $this->tax->createRate($hotel, 'Kota Medan', '8', '2027-01-01', null, 'Perda uji', $this->accountant);

        $this->assertSame(3, TaxRate::count());
    }

    public function test_tarif_dipilih_berdasarkan_tanggal_berlaku(): void
    {
        $this->tax->createRate($this->category(TaxCategory::HOTEL), 'Kota Medan', '10', '2026-01-01', '2026-06-30', 'Perda uji', $this->accountant);

        $this->assertSame('10.00', (string) $this->tax->activeRate(TaxCategory::HOTEL, 'Kota Medan', Carbon::parse('2026-03-15'))->rate_percent);
        $this->assertNull($this->tax->activeRate(TaxCategory::HOTEL, 'Kota Medan', Carbon::parse('2026-07-01')));
    }

    public function test_pajak_dibulatkan_dua_desimal_tanpa_kesalahan_float(): void
    {
        $this->tax->createRate($this->category(TaxCategory::FOOD_BEVERAGE), 'Kota Medan', '10', '2026-01-01', null, 'Perda uji', $this->accountant);
        $rate = $this->tax->activeRate(TaxCategory::FOOD_BEVERAGE, 'Kota Medan', Carbon::parse('2026-06-01'));

        $this->assertSame('123456.70', $this->tax->calculate('1234567', $rate));
    }

    public function test_check_in_ditolak_jika_tarif_perhotelan_belum_dikonfigurasi(): void
    {
        $receptionist = $this->makeUserWithRole('Receptionist');
        $room = $this->makeRoom($this->makeRoomType('DLX', 1000000), '701');
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'rate_per_night' => 1000000,
        ], $receptionist);

        try {
            app(CheckInService::class)->checkIn($reservation, $receptionist);
            $this->fail('Check-in tanpa tarif PBJT seharusnya ditolak.');
        } catch (BusinessRuleException $e) {
            $this->assertStringContainsString('belum dikonfigurasi', $e->getMessage());
        }

        $this->assertSame('confirmed', $reservation->refresh()->status);
        $this->assertSame('vacant_clean', $room->refresh()->status);
    }

    public function test_malam_menginap_membebankan_pbjt_perhotelan_ke_folio(): void
    {
        $this->tax->createRate($this->category(TaxCategory::HOTEL), 'Kota Medan', '10', '2026-01-01', null, 'Perda uji', $this->accountant);
        $this->tax->createRate($this->category(TaxCategory::SERVICE_CHARGE), 'Kota Medan', '0', '2026-01-01', null, 'Kebijakan uji', $this->accountant);

        $receptionist = $this->makeUserWithRole('Receptionist');
        $room = $this->makeRoom($this->makeRoomType('DLX', 1000000), '702');
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'rate_per_night' => 1000000,
        ], $receptionist);

        app(CheckInService::class)->checkIn($reservation, $receptionist);
        $this->postBookedNights($reservation, $receptionist);

        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        $this->assertSame('2200000.00', $folio->balance());
        $this->assertTrue($folio->entries()
            ->where('category', TaxCategory::HOTEL)
            ->where('amount', '100000.00')
            ->exists());
    }

    public function test_pesanan_restoran_ditolak_tanpa_tarif_makanan_minuman(): void
    {
        $waiter = $this->makeUserWithRole('Restaurant Manager');
        $cashier = $this->makeUserWithRole('Restaurant Cashier');
        $pos = app(RestaurantOrderService::class);

        $category = MenuCategory::create(['name' => 'Uji pajak', 'sort_order' => 9, 'is_active' => true]);
        $item = MenuItem::create([
            'category_id' => $category->id, 'code' => 'PJK-'.uniqid(), 'name' => 'Teh', 'price' => 20000,
            'station' => 'bar', 'is_available' => true, 'is_active' => true,
        ]);
        $order = $pos->open(null, 'Tamu pajak', $waiter);
        $pos->addItem($order, $item, 1, null, $waiter);
        $pos->sendKot($order->refresh(), $waiter);

        $this->expectException(BusinessRuleException::class);
        $pos->pay($order->refresh(), 'cash', $cashier);
    }

    public function test_halaman_tarif_menampilkan_form_kosong_saat_belum_dikonfigurasi(): void
    {
        $this->actingAs($this->accountant)->get(route('tax.index'))
            ->assertOk()
            ->assertSee('Belum dikonfigurasi')
            ->assertSee('name="rate_percent"', false);

        $this->assertSame(0, TaxRate::count());
    }

    public function test_malam_menginap_membebankan_service_charge_dan_pbjt_atas_service(): void
    {
        $this->tax->createRate($this->category(TaxCategory::HOTEL), 'Kota Medan', '10', '2026-01-01', null, 'Perda uji', $this->accountant);
        $this->tax->createRate($this->category(TaxCategory::SERVICE_CHARGE), 'Kota Medan', '10', '2026-01-01', null, 'Kebijakan uji', $this->accountant);

        $receptionist = $this->makeUserWithRole('Receptionist');
        $room = $this->makeRoom($this->makeRoomType('DLX', 1000000), '703');
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'rate_per_night' => 1000000,
        ], $receptionist);

        app(CheckInService::class)->checkIn($reservation, $receptionist);
        $this->postBookedNights($reservation, $receptionist);

        // Per malam: sewa 1.000.000 + service 100.000 + PBJT 10% dari 1.100.000 (110.000) = 1.210.000, dikali 2 malam.
        $folio = Folio::where('reservation_id', $reservation->id)->firstOrFail();
        $this->assertSame('2420000.00', $folio->balance());
        $this->assertTrue($folio->entries()->where('category', 'service')->where('amount', '100000.00')->exists());
        $this->assertTrue($folio->entries()->where('category', TaxCategory::HOTEL)->where('amount', '110000.00')->exists());
    }
}
