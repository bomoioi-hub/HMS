<?php

namespace Tests\Feature\Hms;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Accounting\DepositReclassService;
use App\Services\Accounting\JournalService;
use App\Services\Folio\CheckOutService;
use App\Services\Folio\FolioService;
use App\Services\Reservations\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class DepositLiabilityTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private Room $room;

    private User $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::HOTEL, '10');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');

        $this->room = $this->makeRoom($this->makeRoomType('DEP'), '701', Room::VACANT_CLEAN);
        $this->receptionist = $this->makeUserWithRole('Receptionist');
    }

    public function test_deposit_dijurnal_ke_utang_deposit_dan_piutang_tetap_mengikuti_tagihan(): void
    {
        $reservation = $this->checkedInWithDeposit('500000');

        $tagihan = (float) $this->folio($reservation)->balance() + 500000.0;

        $this->assertSame(500000.0, $this->netCredit(Account::DEPOSIT_LIABILITY));
        $this->assertSame(-$tagihan, $this->netCredit(Account::GUEST_RECEIVABLE));
    }

    public function test_pengembalian_deposit_mendebit_kewajiban_dan_menambah_saldo_folio(): void
    {
        $reservation = $this->checkedInWithDeposit('500000');
        $saldoSebelum = (float) $this->folio($reservation)->balance();

        $this->actingAs($this->receptionist)
            ->post(route('folio.post', $reservation), [
                'kind' => 'deposit_refund',
                'description' => 'Pengembalian deposit',
                'amount' => '200000',
                'payment_method' => 'cash',
            ])->assertSessionHasNoErrors();

        $this->assertSame(200000.0, round((float) $this->folio($reservation)->balance() - $saldoSebelum, 2));
        $this->assertSame(300000.0, $this->netCredit(Account::DEPOSIT_LIABILITY));
    }

    public function test_pengembalian_melebihi_deposit_yang_ditahan_ditolak(): void
    {
        $reservation = $this->checkedInWithDeposit('100000');

        $this->expectException(BusinessRuleException::class);

        app(FolioService::class)->post(
            $this->folio($reservation),
            'deposit_refund',
            'payment',
            'Pengembalian berlebih',
            '150000',
            $this->receptionist,
            'cash',
        );
    }

    public function test_check_out_menerapkan_deposit_sehingga_kewajiban_dan_piutang_nol(): void
    {
        $reservation = $this->checkedInWithDeposit('500000');
        $sisa = (string) $this->folio($reservation)->balance();

        $this->actingAs($this->receptionist)
            ->post(route('folio.post', $reservation), [
                'kind' => 'payment',
                'description' => 'Pelunasan',
                'amount' => $sisa,
                'payment_method' => 'cash',
            ])->assertSessionHasNoErrors();

        app(CheckOutService::class)->checkOut($reservation->refresh(), $this->receptionist);

        $this->assertSame(Reservation::CHECKED_OUT, $reservation->refresh()->status);
        $this->assertSame(0.0, $this->netCredit(Account::DEPOSIT_LIABILITY));
        $this->assertSame(0.0, $this->netCredit(Account::GUEST_RECEIVABLE));
    }

    public function test_deposit_baru_tidak_ikut_direklasifikasi(): void
    {
        $this->checkedInWithDeposit('500000');

        $hasil = app(DepositReclassService::class)->run();

        $this->assertSame([], $hasil['reclassified']);
        $this->assertSame([], $hasil['manual']);
        $this->assertSame(500000.0, $this->netCredit(Account::DEPOSIT_LIABILITY));
    }

    public function test_deposit_lama_direklasifikasi_sekali_dan_tidak_digandakan(): void
    {
        $reservation = $this->checkedInWithDeposit('0');
        $folio = $this->folio($reservation);

        // Deposit lama: entri folio dan jurnal asal yang mengkredit piutang, seperti sebelum perubahan ini.
        $entry = FolioEntry::create([
            'folio_id' => $folio->id,
            'type' => 'deposit',
            'category' => 'deposit',
            'description' => 'Deposit lama',
            'amount' => '500000.00',
            'payment_method' => 'cash',
            'created_by' => $this->receptionist->id,
        ]);

        app(JournalService::class)->record(
            'Deposit lama',
            [
                ['account_id' => app(JournalService::class)->accountId(Account::CASH), 'debit' => '500000.00', 'credit' => '0.00'],
                ['account_id' => app(JournalService::class)->accountId(Account::GUEST_RECEIVABLE), 'debit' => '0.00', 'credit' => '500000.00'],
            ],
            JournalEntry::SOURCE_FOLIO_ENTRY,
            $entry->id,
            $this->receptionist,
        );

        $piutangSebelum = $this->netCredit(Account::GUEST_RECEIVABLE);
        $this->assertSame(0.0, $this->netCredit(Account::DEPOSIT_LIABILITY));

        $pertama = app(DepositReclassService::class)->run();
        $kedua = app(DepositReclassService::class)->run();

        $this->assertSame([$entry->id], $pertama['reclassified']);
        $this->assertSame([], $kedua['reclassified']);
        $this->assertSame(500000.0, $this->netCredit(Account::DEPOSIT_LIABILITY));
        $this->assertSame(round($piutangSebelum - 500000.0, 2), $this->netCredit(Account::GUEST_RECEIVABLE));
    }

    public function test_deposit_lama_pada_folio_tertutup_tidak_direklasifikasi(): void
    {
        $reservation = $this->checkedInWithDeposit('0');
        $folio = $this->folio($reservation);
        $sisa = (string) $folio->balance();

        $this->actingAs($this->receptionist)
            ->post(route('folio.post', $reservation), [
                'kind' => 'payment',
                'description' => 'Pelunasan',
                'amount' => $sisa,
                'payment_method' => 'cash',
            ])->assertSessionHasNoErrors();
        app(CheckOutService::class)->checkOut($reservation->refresh(), $this->receptionist);

        $entry = FolioEntry::create([
            'folio_id' => $folio->id,
            'type' => 'deposit',
            'category' => 'deposit',
            'description' => 'Deposit lama pada folio tertutup',
            'amount' => '300000.00',
            'payment_method' => 'cash',
            'created_by' => $this->receptionist->id,
        ]);
        app(JournalService::class)->record(
            'Deposit lama',
            [
                ['account_id' => app(JournalService::class)->accountId(Account::CASH), 'debit' => '300000.00', 'credit' => '0.00'],
                ['account_id' => app(JournalService::class)->accountId(Account::GUEST_RECEIVABLE), 'debit' => '0.00', 'credit' => '300000.00'],
            ],
            JournalEntry::SOURCE_FOLIO_ENTRY,
            $entry->id,
            $this->receptionist,
        );

        $hasil = app(DepositReclassService::class)->run();

        $this->assertSame([], $hasil['reclassified']);
        $this->assertSame(0.0, $this->netCredit(Account::DEPOSIT_LIABILITY));
    }

    public function test_mode_dry_run_reklasifikasi_tidak_menulis(): void
    {
        $reservation = $this->checkedInWithDeposit('0');
        $entry = FolioEntry::create([
            'folio_id' => $this->folio($reservation)->id,
            'type' => 'deposit',
            'category' => 'deposit',
            'description' => 'Deposit lama',
            'amount' => '300000.00',
            'payment_method' => 'cash',
            'created_by' => $this->receptionist->id,
        ]);
        app(JournalService::class)->record(
            'Deposit lama',
            [
                ['account_id' => app(JournalService::class)->accountId(Account::CASH), 'debit' => '300000.00', 'credit' => '0.00'],
                ['account_id' => app(JournalService::class)->accountId(Account::GUEST_RECEIVABLE), 'debit' => '0.00', 'credit' => '300000.00'],
            ],
            JournalEntry::SOURCE_FOLIO_ENTRY,
            $entry->id,
            $this->receptionist,
        );

        $hasil = app(DepositReclassService::class)->run(dryRun: true);

        $this->assertSame([$entry->id], $hasil['reclassified']);
        $this->assertSame(0.0, $this->netCredit(Account::DEPOSIT_LIABILITY));
    }

    private function checkedInWithDeposit(string $deposit): Reservation
    {
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $this->room->id,
            'check_in_date' => Carbon::now('Asia/Jakarta')->toDateString(),
            'check_out_date' => Carbon::now('Asia/Jakarta')->addDays(2)->toDateString(),
            'adults' => 2,
            'deposit_amount' => $deposit,
        ], $this->receptionist);

        $this->actingAs($this->receptionist)
            ->post(route('reservations.checkin', $reservation))
            ->assertSessionHasNoErrors();

        $this->postBookedNights($reservation, $this->receptionist);

        return $reservation->refresh();
    }

    private function folio(Reservation $reservation): Folio
    {
        return Folio::where('reservation_id', $reservation->id)->firstOrFail();
    }

    /** Saldo kredit bersih akun dalam rupiah: total kredit dikurangi total debit. */
    private function netCredit(string $code): float
    {
        $accountId = Account::where('code', $code)->firstOrFail()->id;
        $debit = (float) JournalLine::where('account_id', $accountId)->sum('debit');
        $credit = (float) JournalLine::where('account_id', $accountId)->sum('credit');

        return round($credit - $debit, 2);
    }
}
