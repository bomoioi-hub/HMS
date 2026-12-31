<?php

namespace App\Services\Accounting;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\FolioEntry;
use App\Models\JournalEntry;
use App\Models\RestaurantOrder;
use App\Models\TaxCategory;
use App\Models\User;

/**
 * Memetakan transaksi operasional (entri folio dan pembayaran restoran) ke jurnal.
 * Pemetaan ini adalah satu-satunya tempat yang menentukan akun untuk setiap jenis transaksi.
 *
 * Catatan pemetaan: deposit dicatat sebagai kewajiban kepada tamu (2201), bukan pengurang piutang.
 * Deposit diterapkan ke piutang saat check-out, dan sisanya dikembalikan lewat pengembalian deposit. Pajak PBJT dicatat sebagai utang kepada daerah sampai disetor.
 */
class SalesPostingService
{
    /** Kategori folio yang merupakan objek PBJT dan dicatat sebagai utang pajak. */
    private const PBJT_CATEGORIES = [
        TaxCategory::HOTEL,
        TaxCategory::FOOD_BEVERAGE,
        TaxCategory::ENTERTAINMENT,
        TaxCategory::ENTERTAINMENT_SPECIAL,
    ];

    public function __construct(private readonly JournalService $journal) {}

    /**
     * Setiap entri folio menghasilkan satu jurnal. Entri pembalik ditangani lewat postFolioReversal.
     */
    public function postFolioEntry(FolioEntry $entry, ?User $actor, ?string $entryDate = null): JournalEntry
    {
        $amount = Money::fromCents(Money::toCents($entry->amount));

        $lines = match ($entry->type) {
            'charge' => $this->pair(Account::GUEST_RECEIVABLE, $this->revenueCode($entry->category), $amount),
            'credit_note' => $this->pair($this->revenueCode($entry->category), Account::GUEST_RECEIVABLE, $amount),
            'payment' => $this->pair($this->cashCode($entry->payment_method), Account::GUEST_RECEIVABLE, $amount),
            'deposit' => $this->pair($this->cashCode($entry->payment_method), Account::DEPOSIT_LIABILITY, $amount),
            'deposit_refund' => $this->pair(Account::DEPOSIT_LIABILITY, $this->cashCode($entry->payment_method), $amount),
            'refund' => $this->pair(Account::GUEST_RECEIVABLE, $this->cashCode($entry->payment_method), $amount),
            default => throw new BusinessRuleException('Jenis entri folio '.$entry->type.' tidak dapat dijurnal.'),
        };

        return $this->journal->record(
            $entry->description,
            $lines,
            JournalEntry::SOURCE_FOLIO_ENTRY,
            $entry->id,
            $actor,
            null,
            $entryDate,
        );
    }

    /**
     * Jurnal pembalik membalik jurnal dari entri asal, sehingga tidak bergantung pada pemetaan terkini.
     */
    public function postFolioReversal(FolioEntry $reversal, FolioEntry $original, ?User $actor, ?string $entryDate = null): JournalEntry
    {
        $originalJournal = JournalEntry::query()
            ->where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)
            ->where('source_id', $original->id)
            ->first();

        if ($originalJournal === null) {
            throw new BusinessRuleException('Entri asal belum tercatat di jurnal, sehingga pembalikannya tidak dapat dijurnal.');
        }

        return $this->journal->mirror(
            $originalJournal,
            $reversal->description,
            JournalEntry::SOURCE_FOLIO_ENTRY,
            $reversal->id,
            $actor,
            $entryDate,
        );
    }

    /**
     * Pembayaran tunai atau nontunai di restoran: kas atau bank mendebit total tagihan,
     * sedangkan pendapatan, service charge, dan utang PBJT dikreditkan sesuai rinciannya.
     */
    public function postRestaurantPayment(
        RestaurantOrder $order,
        string $method,
        string $subtotal,
        string $service,
        string $tax,
        ?User $actor,
        ?string $entryDate = null,
    ): JournalEntry {
        $total = Money::fromCents(Money::toCents($subtotal) + Money::toCents($service) + Money::toCents($tax));

        $lines = [
            $this->line($this->cashCode($method), $total, '0.00'),
            $this->line(Account::FOOD_BEVERAGE_REVENUE, '0.00', $subtotal),
        ];

        if (Money::toCents($service) > 0) {
            $lines[] = $this->line(Account::SERVICE_REVENUE, '0.00', $service);
        }

        if (Money::toCents($tax) > 0) {
            $lines[] = $this->line(Account::PBJT_PAYABLE, '0.00', $tax);
        }

        return $this->journal->record(
            'Pembayaran pesanan restoran '.$order->code.' ('.$method.')',
            $lines,
            JournalEntry::SOURCE_RESTAURANT_ORDER,
            $order->id,
            $actor,
            null,
            $entryDate,
        );
    }

    private function revenueCode(string $category): string
    {
        if (in_array($category, self::PBJT_CATEGORIES, true)) {
            return Account::PBJT_PAYABLE;
        }

        return match ($category) {
            'room' => Account::ROOM_REVENUE,
            'restaurant' => Account::FOOD_BEVERAGE_REVENUE,
            'service' => Account::SERVICE_REVENUE,
            default => Account::OTHER_REVENUE,
        };
    }

    /** Akun yang menerima pelunasan: kas, bank, atau piutang city ledger bila tagihan dialihkan. */
    private function cashCode(?string $method): string
    {
        return match ($method) {
            'cash' => Account::CASH,
            'card', 'transfer', 'qris' => Account::BANK,
            FolioEntry::METHOD_CITY_LEDGER => Account::CITY_LEDGER_RECEIVABLE,
            default => throw new BusinessRuleException('Metode pembayaran wajib dipilih agar kas atau bank dapat dijurnal.'),
        };
    }

    /**
     * @return list<array{account_id: int, debit: string, credit: string}>
     */
    private function pair(string $debitCode, string $creditCode, string $amount): array
    {
        return [
            $this->line($debitCode, $amount, '0.00'),
            $this->line($creditCode, '0.00', $amount),
        ];
    }

    /**
     * @return array{account_id: int, debit: string, credit: string}
     */
    private function line(string $code, string $debit, string $credit): array
    {
        return [
            'account_id' => $this->journal->accountId($code),
            'debit' => $debit,
            'credit' => $credit,
        ];
    }
}
