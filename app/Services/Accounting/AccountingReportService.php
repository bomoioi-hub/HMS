<?php

namespace App\Services\Accounting;

use App\Models\Account;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan turunan dari jurnal. Semua angka dihitung dari baris jurnal pada rentang tanggal jurnal,
 * bukan dari saldo yang disimpan, sehingga laporan selalu sejalan dengan jurnal.
 *
 * Catatan: saldo awal belum didukung, sehingga laporan mencakup transaksi pada rentang yang dipilih saja.
 */
class AccountingReportService
{
    /**
     * Neraca saldo: setiap akun ditampilkan pada sisi debit atau kredit sesuai selisih turnover-nya.
     *
     * @return array{rows: list<array{account: Account, debit: string, credit: string}>, totalDebit: string, totalCredit: string, balanced: bool}
     */
    public function trialBalance(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $turnovers = $this->turnovers($from, $to);
        $rows = [];
        $sourceDebit = 0;
        $sourceCredit = 0;

        foreach (Account::orderBy('code')->get() as $account) {
            $turnover = $turnovers->get($account->id);
            $debit = Money::toCents($turnover->debit ?? 0);
            $credit = Money::toCents($turnover->credit ?? 0);
            $sourceDebit += $debit;
            $sourceCredit += $credit;

            $net = $debit - $credit;
            if ($net === 0) {
                continue;
            }

            $rows[] = [
                'account' => $account,
                'debit' => Money::fromCents(max($net, 0)),
                'credit' => Money::fromCents(max(-$net, 0)),
            ];
        }

        return [
            'rows' => $rows,
            'totalDebit' => Money::fromCents($sourceDebit),
            'totalCredit' => Money::fromCents($sourceCredit),
            'balanced' => $sourceDebit === $sourceCredit,
        ];
    }

    /**
     * Buku besar satu akun dengan saldo berjalan pada sisi saldo normal akun.
     *
     * @return array{account: Account, opening: string, rows: list<array{date: string, description: string, debit: string, credit: string, balance: string}>, closing: string}
     */
    public function ledger(Account $account, DateTimeInterface $from, DateTimeInterface $to): array
    {
        $sign = $account->normalSide() === 'debit' ? 1 : -1;

        $before = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $account->id)
            ->where('j.entry_date', '<', $from->format('Y-m-d'))
            ->selectRaw('COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit')
            ->first();

        $running = $sign * (Money::toCents($before->debit) - Money::toCents($before->credit));
        $opening = Money::fromCents($running);

        $rows = DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $account->id)
            ->whereBetween('j.entry_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->orderBy('j.entry_date')
            ->orderBy('j.id')
            ->orderBy('l.id')
            ->select(['j.entry_date', 'j.description', 'l.debit', 'l.credit'])
            ->get()
            ->map(function ($line) use (&$running, $sign): array {
                $debit = Money::toCents($line->debit);
                $credit = Money::toCents($line->credit);
                $running += $sign * ($debit - $credit);

                return [
                    'date' => (string) $line->entry_date,
                    'description' => $line->description,
                    'debit' => Money::fromCents($debit),
                    'credit' => Money::fromCents($credit),
                    'balance' => Money::fromCents($running),
                ];
            })
            ->all();

        return [
            'account' => $account,
            'opening' => $opening,
            'rows' => $rows,
            'closing' => Money::fromCents($running),
        ];
    }

    /**
     * Laba rugi sederhana: pendapatan dikurangi beban pada rentang tanggal.
     *
     * @return array{revenue: list<array{account: Account, amount: string}>, totalRevenue: string, expense: list<array{account: Account, amount: string}>, totalExpense: string, netProfit: string}
     */
    public function profitAndLoss(DateTimeInterface $from, DateTimeInterface $to): array
    {
        $turnovers = $this->turnovers($from, $to);
        $revenue = [];
        $expense = [];
        $revenueTotal = 0;
        $expenseTotal = 0;

        foreach (Account::whereIn('type', [Account::TYPE_REVENUE, Account::TYPE_EXPENSE])->orderBy('code')->get() as $account) {
            $turnover = $turnovers->get($account->id);
            $debit = Money::toCents($turnover->debit ?? 0);
            $credit = Money::toCents($turnover->credit ?? 0);

            if ($account->type === Account::TYPE_REVENUE) {
                $amount = $credit - $debit;
                $revenueTotal += $amount;
                if ($amount !== 0) {
                    $revenue[] = ['account' => $account, 'amount' => Money::fromCents($amount)];
                }
            } else {
                $amount = $debit - $credit;
                $expenseTotal += $amount;
                if ($amount !== 0) {
                    $expense[] = ['account' => $account, 'amount' => Money::fromCents($amount)];
                }
            }
        }

        return [
            'revenue' => $revenue,
            'totalRevenue' => Money::fromCents($revenueTotal),
            'expense' => $expense,
            'totalExpense' => Money::fromCents($expenseTotal),
            'netProfit' => Money::fromCents($revenueTotal - $expenseTotal),
        ];
    }

    /**
     * Turnover debit dan kredit per akun pada rentang tanggal jurnal, dikunci dengan id akun.
     *
     * @return Collection<int, object{debit: string, credit: string}>
     */
    private function turnovers(DateTimeInterface $from, DateTimeInterface $to)
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->whereBetween('j.entry_date', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit')
            ->get()
            ->keyBy('account_id');
    }
}
