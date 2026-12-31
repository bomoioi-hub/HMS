<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\CityLedgerInvoice;
use App\Models\Company;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\JournalLine;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\CityLedger\CityLedgerService;
use App\Services\Folio\CheckInService;
use App\Services\Folio\CheckOutService;
use App\Services\Folio\FolioService;
use App\Services\Reservations\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class CityLedgerTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private User $receptionist;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
        $this->receptionist = $this->makeUserWithRole('Receptionist');
        $this->type = $this->makeRoomType('CTL', 1000000);
    }

    public function test_pengalihan_melunasi_folio_dan_memindahkan_piutang_tamu_ke_city_ledger(): void
    {
        $company = Company::factory()->create(['payment_terms_days' => 14]);
        $reservation = $this->checkedIn('601');

        $this->actingAs($this->receptionist)
            ->post(route('city-ledger.transfer', $reservation), ['company_id' => $company->id, 'amount' => '2000000'])
            ->assertSessionHas('success');

        $invoice = CityLedgerInvoice::sole();
        $this->assertSame('0.00', $this->folio($reservation)->balance());
        $this->assertSame(now('Asia/Jakarta')->addDays(14)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame(2000000.0, $this->netDebit(Account::CITY_LEDGER_RECEIVABLE));
        $this->assertSame(0.0, $this->netDebit(Account::GUEST_RECEIVABLE));

        app(CheckOutService::class)->checkOut($reservation, $this->receptionist);
        $this->assertSame(Reservation::CHECKED_OUT, $reservation->refresh()->status);
    }

    public function test_batas_kredit_memperhitungkan_tagihan_yang_belum_lunas(): void
    {
        $company = Company::factory()->create(['credit_limit' => 3000000]);
        $this->transfer($this->checkedIn('602'), $company, '2000000');
        $second = $this->checkedIn('603');

        $this->actingAs($this->receptionist)
            ->post(route('city-ledger.transfer', $second), ['company_id' => $company->id, 'amount' => '1000001'])
            ->assertSessionHas('error');
        $this->assertSame('2000000.00', $this->folio($second)->balance());

        $this->transfer($second, $company, '1000000');
        $this->assertSame(300000000, app(CityLedgerService::class)->outstandingCents($company));
    }

    public function test_pengalihan_melebihi_saldo_folio_ditolak(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('melebihi saldo folio');

        $this->transfer($this->checkedIn('604'), Company::factory()->create(), '2000001');
    }

    public function test_perusahaan_nonaktif_tidak_dapat_menerima_tagihan(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->transfer($this->checkedIn('605'), Company::factory()->create(['is_active' => false]), '1000');
    }

    public function test_pembayaran_sebagian_mengurangi_piutang_dan_kelebihan_ditolak(): void
    {
        $company = Company::factory()->create();
        $invoice = $this->transfer($this->checkedIn('606'), $company, '2000000');
        $accountant = $this->makeUserWithRole('Accountant');

        $this->actingAs($accountant)
            ->post(route('city-ledger.pay', $invoice), ['amount' => '500000', 'payment_method' => 'transfer', 'reference' => 'TRF-1'])
            ->assertSessionHas('success');
        $this->actingAs($accountant)
            ->post(route('city-ledger.pay', $invoice), ['amount' => '1500001', 'payment_method' => 'transfer'])
            ->assertSessionHas('error');

        $this->assertSame(1500000.0, $this->netDebit(Account::CITY_LEDGER_RECEIVABLE));
        $this->assertSame(500000.0, $this->netDebit(Account::BANK));
        $this->assertSame(150000000, app(CityLedgerService::class)->outstandingCents($company));
    }

    public function test_pembalikan_entri_folio_membatalkan_tagihan(): void
    {
        $company = Company::factory()->create();
        $reservation = $this->checkedIn('607');
        $invoice = $this->transfer($reservation, $company, '2000000');

        app(FolioService::class)->reverse(FolioEntry::findOrFail($invoice->folio_entry_id), $this->receptionist, 'Salah perusahaan');

        $this->assertNotNull($invoice->refresh()->voided_at);
        $this->assertSame('2000000.00', $this->folio($reservation)->balance());
        $this->assertSame(0.0, $this->netDebit(Account::CITY_LEDGER_RECEIVABLE));
        $this->assertSame(0, app(CityLedgerService::class)->outstandingCents($company));
    }

    public function test_pengalihan_yang_sudah_dibayar_tidak_dapat_dibalik(): void
    {
        $invoice = $this->transfer($this->checkedIn('608'), Company::factory()->create(), '2000000');
        app(CityLedgerService::class)->receivePayment($invoice, '100000', 'cash', null, $this->makeUserWithRole('Accountant'));

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('sudah menerima pembayaran');

        app(FolioService::class)->reverse(FolioEntry::findOrFail($invoice->folio_entry_id), $this->receptionist, 'Terlambat');
    }

    public function test_umur_piutang_dikelompokkan_menurut_hari_keterlambatan(): void
    {
        $company = Company::factory()->create(['payment_terms_days' => 10]);
        $this->transfer($this->checkedIn('609'), $company, '2000000');
        $ledger = app(CityLedgerService::class);

        $expected = [10 => 'current', 11 => 'days_1_30', 40 => 'days_1_30', 41 => 'days_31_60', 71 => 'days_61_90', 101 => 'over_90'];
        $start = now();
        foreach ($expected as $days => $bucket) {
            $this->travelTo($start->copy()->addDays($days));
            $this->assertSame(200000000, $ledger->agingByCompany()[$company->id][$bucket], 'Hari ke-'.$days);
        }
    }

    public function test_batas_kredit_hanya_diatur_oleh_pemegang_izin_dan_tercatat_di_audit(): void
    {
        $company = Company::factory()->create(['code' => 'TRV-1', 'credit_limit' => 1000]);
        $data = ['code' => 'TRV-1', 'name' => 'Agen Uji', 'type' => 'travel_agent', 'credit_limit' => '5000000', 'payment_terms_days' => 30, 'is_active' => 1];

        $this->actingAs($this->makeUserWithRole('Accountant'))->put(route('city-ledger.update', $company), $data)->assertForbidden();
        $this->actingAs($this->makeUserWithRole('Accounting Manager'))->put(route('city-ledger.update', $company), $data)->assertSessionHasNoErrors();

        $this->assertSame('5000000.00', $company->refresh()->credit_limit);
        $this->assertDatabaseHas('audit_logs', ['action' => 'company.updated', 'subject_id' => $company->id]);
    }

    public function test_halaman_city_ledger_dan_folio_dapat_dibuka(): void
    {
        $company = Company::factory()->create(['name' => 'PT Uji Tampilan']);
        $reservation = $this->checkedIn('610');
        $this->actingAs($this->receptionist)->get(route('folio.show', $reservation))->assertOk()->assertSee('Alihkan ke City Ledger');
        $this->actingAs($this->receptionist)->get(route('city-ledger.index'))->assertForbidden();

        $invoice = $this->transfer($reservation, $company, '2000000');
        $manager = $this->makeUserWithRole('Accounting Manager');
        $this->actingAs($manager)->get(route('city-ledger.index'))->assertOk()->assertSee('PT Uji Tampilan')->assertSee('2.000.000')
            ->assertDontSee('value="PT Uji Tampilan"', false);
        $this->actingAs($manager)->get(route('city-ledger.show', $company))->assertOk()->assertSee($invoice->number);
    }

    private function checkedIn(string $room): Reservation
    {
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->makeRoom($this->type, $room)->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
        ], $this->receptionist);

        $reservation = app(CheckInService::class)->checkIn($reservation, $this->receptionist);
        $this->postBookedNights($reservation, $this->receptionist);

        return $reservation;
    }

    private function transfer(Reservation $reservation, Company $company, string $amount): CityLedgerInvoice
    {
        return app(CityLedgerService::class)->transferFromFolio($reservation, $company, $amount, $this->receptionist);
    }

    private function folio(Reservation $reservation): Folio
    {
        return Folio::where('reservation_id', $reservation->id)->firstOrFail();
    }

    private function netDebit(string $code): float
    {
        $lines = JournalLine::where('account_id', Account::where('code', $code)->value('id'));

        return round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2);
    }
}
