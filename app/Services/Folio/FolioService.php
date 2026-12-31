<?php

namespace App\Services\Folio;

use App\Exceptions\BusinessRuleException;
use App\Models\CityLedgerInvoice;
use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Accounting\Money;
use App\Services\Accounting\SalesPostingService;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Operasi folio. Entri hanya ditambahkan; koreksi dilakukan dengan entri pembalik.
 */
class FolioService
{
    /** Jenis yang boleh diposting manual dari formulir kasir. */
    private const MANUAL_TYPES = ['charge', 'payment', 'deposit', 'refund', 'credit_note', 'deposit_refund'];

    /** Kategori yang boleh dipilih untuk biaya manual. */
    public const CHARGE_CATEGORIES = ['restaurant', 'room_service', 'laundry', 'service', 'minibar', 'other'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SalesPostingService $sales,
    ) {}

    public function openFor(Reservation $reservation): Folio
    {
        return Folio::firstOrCreate(
            ['reservation_id' => $reservation->id],
            ['status' => Folio::OPEN],
        );
    }

    /** @param  string|null  $entryDate  tanggal jurnal, hari ini bila kosong */
    public function post(
        Folio $folio,
        string $type,
        string $category,
        string $description,
        string $amount,
        User $actor,
        ?string $paymentMethod = null,
        ?string $entryDate = null,
    ): FolioEntry {
        if (! in_array($type, self::MANUAL_TYPES, true)) {
            throw new BusinessRuleException('Jenis entri tidak dikenal.');
        }

        if (Money::toCents($amount) <= 0) {
            throw new BusinessRuleException('Nominal harus lebih besar dari nol.');
        }

        if ($type === 'payment' && empty($paymentMethod)) {
            throw new BusinessRuleException('Metode pembayaran wajib dipilih.');
        }

        return DB::transaction(function () use ($folio, $type, $category, $description, $amount, $actor, $paymentMethod, $entryDate) {
            $this->lockAndRefresh($folio);

            if (! $folio->isOpen()) {
                throw new BusinessRuleException('Folio sudah ditutup. Tidak ada entri baru yang dapat dicatat.');
            }

            if (in_array($folio->reservation->status, [Reservation::CANCELLED, Reservation::NO_SHOW], true)) {
                throw new BusinessRuleException('Reservasi sudah tidak aktif. Entri baru tidak dapat dicatat pada folionya.');
            }

            if ($type === 'deposit_refund' && Money::toCents($amount) > $this->heldDepositCents($folio)) {
                throw new BusinessRuleException('Pengembalian deposit melebihi deposit yang masih ditahan.');
            }

            if ($type === 'refund' && Money::toCents($amount) > $this->refundableCents($folio)) {
                throw new BusinessRuleException('Pengembalian dana melebihi kelebihan bayar tamu. Deposit dikembalikan lewat Kembalikan Deposit.');
            }

            $entry = FolioEntry::create([
                'folio_id' => $folio->id,
                'type' => $type,
                'category' => $category,
                'description' => mb_substr($description, 0, 255),
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'created_by' => $actor->id,
            ]);

            $this->audit->log('folio.entry_posted', $entry, [
                'folio' => $folio->id,
                'type' => $type,
                'amount' => $amount,
            ]);

            $this->sales->postFolioEntry($entry, $actor, $entryDate);

            return $entry;
        });
    }

    public function reverse(FolioEntry $entry, User $actor, string $reason): FolioEntry
    {
        if ($entry->isReversal()) {
            throw new BusinessRuleException('Entri pembalik tidak dapat dibalik lagi.');
        }

        $reversalType = FolioEntry::REVERSAL_TYPE[$entry->type] ?? null;
        if ($reversalType === null) {
            throw new BusinessRuleException('Jenis entri ini tidak dapat dibalik.');
        }

        return DB::transaction(function () use ($entry, $actor, $reason, $reversalType) {
            $folio = $entry->folio;
            $this->lockAndRefresh($folio);

            if (! $folio->isOpen()) {
                throw new BusinessRuleException('Folio sudah ditutup. Entri tidak dapat dibalik.');
            }

            if ($entry->isReversed()) {
                throw new BusinessRuleException('Entri ini sudah pernah dibalik.');
            }

            if ($entry->type === 'deposit' && Money::toCents($entry->amount) > $this->heldDepositCents($folio)) {
                throw new BusinessRuleException('Sebagian deposit sudah dikembalikan. Balikkan pengembaliannya terlebih dahulu.');
            }

            if ($entry->payment_method === FolioEntry::METHOD_CITY_LEDGER) {
                $this->voidCityLedgerInvoice($entry);
            }

            $reversal = FolioEntry::create([
                'folio_id' => $folio->id,
                'type' => $reversalType,
                'category' => 'adjustment',
                'description' => mb_substr('Pembalikan: '.$entry->description.' ('.$reason.')', 0, 255),
                'amount' => $entry->amount,
                'reversal_of_id' => $entry->id,
                'payment_method' => $entry->payment_method,
                'created_by' => $actor->id,
            ]);

            $this->audit->log('folio.entry_reversed', $reversal, [
                'original_entry' => $entry->id,
                'reason' => $reason,
            ]);

            $this->sales->postFolioReversal($reversal, $entry, $actor);

            return $reversal;
        });
    }

    /** Pembalikan pengalihan ke city ledger membatalkan tagihannya, selama belum ada pembayaran dari perusahaan. */
    private function voidCityLedgerInvoice(FolioEntry $entry): void
    {
        $invoice = CityLedgerInvoice::where('folio_entry_id', $entry->id)->lockForUpdate()->firstOrFail();

        if ($invoice->payments()->exists()) {
            throw new BusinessRuleException('Tagihan '.$invoice->number.' sudah menerima pembayaran, sehingga pengalihannya tidak dapat dibalik.');
        }

        $invoice->update(['voided_at' => now()]);
        $this->audit->log('city_ledger.voided', $invoice, ['amount' => $invoice->amount]);
    }

    /**
     * Deposit yang masih ditahan pada folio dalam sen. Deposit menambah, pengembalian deposit mengurangi.
     */
    public function heldDepositCents(Folio $folio): int
    {
        $held = FolioEntry::query()
            ->where('folio_id', $folio->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount WHEN type = 'deposit_refund' THEN -amount ELSE 0 END), 0) AS held")
            ->value('held');

        return Money::toCents((string) $held);
    }

    /** Kelebihan bayar yang dapat dikembalikan dalam sen, di luar deposit yang masih ditahan. */
    public function refundableCents(Folio $folio): int
    {
        return max(0, -Money::toCents($folio->balance()) - $this->heldDepositCents($folio));
    }

    /**
     * Total tagihan tamu yang belum lunas pada seluruh folio yang masih terbuka.
     */
    public function outstandingTotal(): string
    {
        $total = DB::selectOne(<<<'SQL'
            SELECT COALESCE(SUM(balance), 0) AS total
            FROM (
                SELECT fe.folio_id,
                       SUM(CASE WHEN fe.type IN ('charge', 'refund', 'deposit_refund') THEN fe.amount ELSE -fe.amount END) AS balance
                FROM folio_entries fe
                JOIN folios f ON f.id = fe.folio_id
                WHERE f.status = 'open'
                GROUP BY fe.folio_id
            ) t
            WHERE balance > 0
        SQL)->total;

        return number_format((float) $total, 2, '.', '');
    }

    /** Status dibaca ulang setelah baris dikunci, agar entri tidak masuk ke folio yang sedang ditutup oleh check-out. */
    private function lockAndRefresh(Folio $folio): void
    {
        Folio::whereKey($folio->id)->lockForUpdate()->firstOrFail();
        $folio->refresh();
    }
}
