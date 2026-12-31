<?php

namespace App\Services\CityLedger;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\CityLedgerInvoice;
use App\Models\CityLedgerPayment;
use App\Models\Company;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\JournalEntry;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Audit\AuditLogger;
use App\Services\Folio\FolioService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Piutang kepada perusahaan dan agen perjalanan. Tagihan tamu dialihkan dari folio ke city ledger,
 * lalu dilunasi perusahaan sesuai jangka waktu kreditnya.
 */
class CityLedgerService
{
    /** Kelompok umur piutang menurut hari keterlambatan. */
    public const AGING_LABELS = [
        'current' => 'Belum jatuh tempo',
        'days_1_30' => '1–30 hari',
        'days_31_60' => '31–60 hari',
        'days_61_90' => '61–90 hari',
        'over_90' => 'Lebih dari 90 hari',
    ];

    public function __construct(
        private readonly FolioService $folios,
        private readonly JournalService $journal,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Mengalihkan sebagian atau seluruh saldo folio menjadi piutang perusahaan. Ditolak jika
     * melampaui saldo folio atau batas kredit perusahaan.
     */
    public function transferFromFolio(Reservation $reservation, Company $company, string $amount, User $actor): CityLedgerInvoice
    {
        $cents = Money::toCents($amount);

        return DB::transaction(function () use ($reservation, $company, $cents, $actor) {
            $folio = Folio::where('reservation_id', $reservation->id)->lockForUpdate()->first()
                ?? throw new BusinessRuleException('Folio reservasi ini belum dibuka.');

            // Baris perusahaan dikunci agar dua pengalihan bersamaan tidak bersama-sama melewati batas kredit.
            $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();

            if (! $company->is_active) {
                throw new BusinessRuleException($company->name.' tidak aktif, sehingga tagihan tidak dapat dialihkan.');
            }

            $balance = Money::toCents($folio->balance());
            if ($cents > $balance) {
                throw new BusinessRuleException('Nominal melebihi saldo folio. Saldo saat ini Rp '.Money::display(Money::fromCents($balance)).'.');
            }

            $available = Money::toCents($company->credit_limit) - $this->outstandingCents($company);
            if ($cents > $available) {
                throw new BusinessRuleException('Batas kredit '.$company->name.' tidak mencukupi. Sisa kredit Rp '.Money::display(Money::fromCents(max(0, $available))).'.');
            }

            $number = CityLedgerInvoice::generateNumber();
            $entry = $this->folios->post(
                $folio,
                'payment',
                'payment',
                'Dialihkan ke city ledger '.$company->name.' ('.$number.')',
                Money::fromCents($cents),
                $actor,
                FolioEntry::METHOD_CITY_LEDGER,
            );

            $today = Carbon::now('Asia/Jakarta');
            $invoice = CityLedgerInvoice::create([
                'number' => $number,
                'company_id' => $company->id,
                'reservation_id' => $reservation->id,
                'folio_entry_id' => $entry->id,
                'amount' => Money::fromCents($cents),
                'invoice_date' => $today->toDateString(),
                'due_date' => $today->copy()->addDays($company->payment_terms_days)->toDateString(),
                'created_by' => $actor->id,
            ]);

            $this->audit->log('city_ledger.invoiced', $invoice, ['company' => $company->code, 'amount' => $invoice->amount]);

            return $invoice;
        });
    }

    public function receivePayment(CityLedgerInvoice $invoice, string $amount, string $method, ?string $reference, User $actor): CityLedgerPayment
    {
        $cents = Money::toCents($amount);
        if ($cents <= 0) {
            throw new BusinessRuleException('Nominal pembayaran harus lebih besar dari nol.');
        }

        $cashAccount = match ($method) {
            'cash' => Account::CASH,
            'card', 'transfer', 'qris' => Account::BANK,
            default => throw new BusinessRuleException('Metode pembayaran tidak dikenal.'),
        };

        return DB::transaction(function () use ($invoice, $cents, $method, $cashAccount, $reference, $actor) {
            $invoice = CityLedgerInvoice::query()->with('company')->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->voided_at !== null) {
                throw new BusinessRuleException('Tagihan '.$invoice->number.' sudah dibatalkan.');
            }

            $outstanding = $invoice->outstandingCents();
            if ($cents > $outstanding) {
                throw new BusinessRuleException('Pembayaran melebihi sisa tagihan. Sisa saat ini Rp '.Money::display(Money::fromCents($outstanding)).'.');
            }

            $payment = CityLedgerPayment::create([
                'city_ledger_invoice_id' => $invoice->id,
                'amount' => Money::fromCents($cents),
                'payment_method' => $method,
                'reference' => $reference,
                'created_by' => $actor->id,
                'created_at' => Carbon::now(),
            ]);

            $this->journal->record(
                'Pelunasan '.$invoice->number.' oleh '.$invoice->company->name,
                [
                    ['account_id' => $this->journal->accountId($cashAccount), 'debit' => Money::fromCents($cents), 'credit' => '0.00'],
                    ['account_id' => $this->journal->accountId(Account::CITY_LEDGER_RECEIVABLE), 'debit' => '0.00', 'credit' => Money::fromCents($cents)],
                ],
                JournalEntry::SOURCE_CITY_LEDGER_PAYMENT,
                $payment->id,
                $actor,
            );

            $this->audit->log('city_ledger.payment_received', $payment, ['invoice' => $invoice->number, 'amount' => $payment->amount]);

            return $payment;
        });
    }

    public function outstandingCents(Company $company): int
    {
        return $this->openInvoices($company)->sum(fn (CityLedgerInvoice $invoice): int => $invoice->outstandingCents());
    }

    /**
     * Umur piutang per perusahaan dalam sen, dihitung dari satu query atas seluruh tagihan yang belum lunas.
     *
     * @return array<int, array{current: int, days_1_30: int, days_31_60: int, days_61_90: int, over_90: int, total: int}>
     */
    public function agingByCompany(?Company $company = null): array
    {
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $empty = array_fill_keys([...array_keys(self::AGING_LABELS), 'total'], 0);
        $result = [];

        foreach ($this->openInvoices($company) as $invoice) {
            $cents = $invoice->outstandingCents();
            $overdue = (int) Carbon::parse($invoice->due_date->toDateString())->diffInDays(Carbon::parse($today), false);
            $bucket = match (true) {
                $overdue <= 0 => 'current',
                $overdue <= 30 => 'days_1_30',
                $overdue <= 60 => 'days_31_60',
                $overdue <= 90 => 'days_61_90',
                default => 'over_90',
            };

            $result[$invoice->company_id] ??= $empty;
            $result[$invoice->company_id][$bucket] += $cents;
            $result[$invoice->company_id]['total'] += $cents;
        }

        return $result;
    }

    /** @return Collection<int, CityLedgerInvoice> */
    private function openInvoices(?Company $company): Collection
    {
        return CityLedgerInvoice::query()
            ->notVoided()
            ->when($company, fn ($query) => $query->where('company_id', $company->id))
            ->whereRaw('amount > (SELECT COALESCE(SUM(p.amount), 0) FROM city_ledger_payments p WHERE p.city_ledger_invoice_id = city_ledger_invoices.id)')
            ->withSum('payments', 'amount')
            ->get();
    }
}
