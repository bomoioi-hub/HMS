<?php

namespace App\Http\Controllers\Hms;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\Accounting\AccountingReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AccountingController extends Controller
{
    public function journal(Request $request): View
    {
        [$from, $to] = $this->period($request);

        $entries = JournalEntry::query()
            ->with(['lines.account', 'creator'])
            ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('hms.accounting.journal', [
            'entries' => $entries,
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function trialBalance(Request $request, AccountingReportService $reports): View
    {
        [$from, $to] = $this->period($request);

        return view('hms.accounting.trial-balance', [
            'report' => $reports->trialBalance($from, $to),
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function ledger(Request $request, Account $account, AccountingReportService $reports): View
    {
        [$from, $to] = $this->period($request);

        return view('hms.accounting.ledger', [
            'report' => $reports->ledger($account, $from, $to),
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function profitLoss(Request $request, AccountingReportService $reports): View
    {
        [$from, $to] = $this->period($request);

        return view('hms.accounting.profit-loss', [
            'report' => $reports->profitAndLoss($from, $to),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * Rentang tanggal laporan. Bawaan adalah bulan berjalan sampai hari ini, zona waktu Asia/Jakarta.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'], 'Asia/Jakarta')->startOfDay()
            : Carbon::now('Asia/Jakarta')->startOfMonth();

        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'], 'Asia/Jakarta')->startOfDay()
            : Carbon::now('Asia/Jakarta')->startOfDay();

        return [$from, $to];
    }
}
