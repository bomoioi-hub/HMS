<?php

namespace App\Services\NightAudit;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Reservation;
use App\Services\Accounting\Money;
use App\Services\Reservations\RevenueReportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun laporan harian satu tanggal hotel. Hunian dihitung dari reservasi, sedangkan seluruh
 * nominal pembukuan dibaca dari jurnal. Semua nominal dalam sen.
 */
class DailySummaryService
{
    private const POSTED_ACCOUNTS = [
        Account::ROOM_REVENUE,
        Account::FOOD_BEVERAGE_REVENUE,
        Account::SERVICE_REVENUE,
        Account::OTHER_REVENUE,
        Account::PBJT_PAYABLE,
    ];

    private const BALANCE_ACCOUNTS = [
        Account::GUEST_RECEIVABLE,
        Account::CITY_LEDGER_RECEIVABLE,
        Account::DEPOSIT_LIABILITY,
    ];

    public function __construct(private readonly RevenueReportService $revenue) {}

    /**
     * @return array{
     *     occupancy: array{available: int, sold: int, percent: float, adr_cents: int, revpar_cents: int, room_revenue_cents: int},
     *     movement: array{arrivals: int, departures: int, no_shows: int},
     *     posted: list<array{code: string, name: string, cents: int}>,
     *     receipts: array<string, int>,
     *     balances: list<array{code: string, name: string, cents: int}>
     * }
     */
    public function forDate(Carbon $date): array
    {
        $day = $date->toDateString();
        $metrics = $this->revenue->forPeriod($date, $date);

        return [
            'occupancy' => [
                'available' => $metrics['available_room_nights'],
                'sold' => $metrics['nights_sold'],
                'percent' => $metrics['occupancy_percent'],
                'adr_cents' => $metrics['adr_cents'],
                'revpar_cents' => $metrics['revpar_cents'],
                'room_revenue_cents' => $metrics['room_revenue_cents'],
            ],
            'movement' => [
                'arrivals' => Reservation::whereIn('status', [Reservation::CHECKED_IN, Reservation::CHECKED_OUT])->whereDate('check_in_date', $day)->count(),
                'departures' => Reservation::where('status', Reservation::CHECKED_OUT)->whereDate('actual_check_out_date', $day)->count(),
                'no_shows' => Reservation::where('status', Reservation::NO_SHOW)->whereDate('check_in_date', $day)->count(),
            ],
            'posted' => $this->accountTotals(self::POSTED_ACCOUNTS, '=', $day),
            'receipts' => $this->receiptsByMethod($day),
            'balances' => $this->accountTotals(self::BALANCE_ACCOUNTS, '<=', $day),
        ];
    }

    /**
     * Saldo akun pada sisi normalnya, untuk satu tanggal ('=') atau kumulatif sampai tanggal itu ('<=').
     *
     * @param  list<string>  $codes
     * @return list<array{code: string, name: string, cents: int}>
     */
    private function accountTotals(array $codes, string $operator, string $day): array
    {
        $totals = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('j.entry_date', $operator, $day)
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.debit) - SUM(l.credit) AS net')
            ->pluck('net', 'account_id');

        return Account::whereIn('code', $codes)->orderBy('code')->get()
            ->map(fn (Account $account): array => [
                'code' => $account->code,
                'name' => $account->name,
                'cents' => Money::toCents($totals->get($account->id, 0)) * ($account->normalSide() === 'debit' ? 1 : -1),
            ])
            ->all();
    }

    /**
     * Penerimaan bersih kas dan bank dari tamu, restoran, dan city ledger, dirinci per metode pembayaran.
     *
     * @return array<string, int>
     */
    private function receiptsByMethod(string $day): array
    {
        $totals = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('folio_entries as f', fn ($join) => $join->on('f.id', '=', 'j.source_id')->where('j.source_type', JournalEntry::SOURCE_FOLIO_ENTRY))
            ->leftJoin('restaurant_orders as r', fn ($join) => $join->on('r.id', '=', 'j.source_id')->where('j.source_type', JournalEntry::SOURCE_RESTAURANT_ORDER))
            ->leftJoin('city_ledger_payments as c', fn ($join) => $join->on('c.id', '=', 'j.source_id')->where('j.source_type', JournalEntry::SOURCE_CITY_LEDGER_PAYMENT))
            ->whereIn('a.code', [Account::CASH, Account::BANK])
            ->whereIn('j.source_type', [JournalEntry::SOURCE_FOLIO_ENTRY, JournalEntry::SOURCE_RESTAURANT_ORDER, JournalEntry::SOURCE_CITY_LEDGER_PAYMENT])
            ->where('j.entry_date', $day)
            ->groupByRaw('COALESCE(f.payment_method, r.payment_method, c.payment_method)')
            ->selectRaw('COALESCE(f.payment_method, r.payment_method, c.payment_method) AS method, SUM(l.debit) - SUM(l.credit) AS net')
            ->pluck('net', 'method');

        return collect(['cash', 'card', 'transfer', 'qris'])
            ->mapWithKeys(fn (string $method): array => [$method => Money::toCents($totals->get($method, 0))])
            ->all();
    }
}
