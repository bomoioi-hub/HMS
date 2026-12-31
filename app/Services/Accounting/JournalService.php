<?php

namespace App\Services\Accounting;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\DailyClosing;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan jurnal berpasangan ganda. Setiap jurnal diperiksa seimbang di aplikasi,
 * dan trigger PostgreSQL memeriksa ulang saat transaksi di-commit.
 */
class JournalService
{
    /** @var array<string, int> kode akun => id akun */
    private array $accountIds = [];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<array{account_id: int, debit: string, credit: string}>  $lines
     */
    public function record(
        string $description,
        array $lines,
        ?string $sourceType,
        ?int $sourceId,
        ?User $actor,
        ?JournalEntry $reversalOf = null,
        ?string $entryDate = null,
    ): JournalEntry {
        $this->assertBalanced($lines);
        $this->assertDateIsOpen($entryDate);

        try {
            return DB::transaction(function () use ($description, $lines, $sourceType, $sourceId, $actor, $reversalOf, $entryDate) {
                $entry = JournalEntry::create([
                    'entry_date' => $entryDate ?? Carbon::now('Asia/Jakarta')->toDateString(),
                    'description' => mb_substr($description, 0, 255),
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'reversal_of_id' => $reversalOf?->id,
                    'created_by' => $actor?->id,
                ]);

                foreach ($lines as $line) {
                    JournalLine::create([
                        'journal_entry_id' => $entry->id,
                        'account_id' => $line['account_id'],
                        'debit' => $line['debit'],
                        'credit' => $line['credit'],
                    ]);
                }

                $this->audit->log('accounting.journal_posted', $entry, [
                    'source' => $sourceType,
                    'lines' => count($lines),
                ]);

                return $entry;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                throw new BusinessRuleException('Kejadian ini sudah pernah dijurnal.');
            }

            throw $e;
        }
    }

    /**
     * Membuat jurnal pembalik dengan membalik sisi debit dan kredit dari jurnal asal.
     */
    public function mirror(JournalEntry $original, string $description, string $sourceType, int $sourceId, ?User $actor, ?string $entryDate = null): JournalEntry
    {
        $lines = $original->lines->map(fn (JournalLine $line) => [
            'account_id' => $line->account_id,
            'debit' => Money::fromCents(Money::toCents($line->credit)),
            'credit' => Money::fromCents(Money::toCents($line->debit)),
        ])->all();

        return $this->record($description, $lines, $sourceType, $sourceId, $actor, $original, $entryDate);
    }

    public function accountId(string $code): int
    {
        // Satu jurnal bisa berisi banyak baris. Id akun disimpan selama instans layanan hidup, agar tidak ada query berulang.
        if (isset($this->accountIds[$code])) {
            return $this->accountIds[$code];
        }

        $id = Account::where('code', $code)->where('is_active', true)->value('id');

        if ($id === null) {
            throw new BusinessRuleException('Akun '.$code.' belum ada di bagan akun. Jalankan seeder bagan akun terlebih dahulu.');
        }

        return $this->accountIds[$code] = (int) $id;
    }

    /**
     * Tanggal yang sudah ditutup lewat night audit tidak menerima jurnal baru. Jurnal tanpa tanggal
     * eksplisit memakai hari ini, yang tidak pernah dapat ditutup.
     */
    private function assertDateIsOpen(?string $entryDate): void
    {
        if ($entryDate === null) {
            return;
        }

        $lastClosed = DailyClosing::lastClosedDate();

        if ($lastClosed !== null && $entryDate <= $lastClosed) {
            throw new BusinessRuleException('Tanggal '.$entryDate.' sudah ditutup lewat night audit, sehingga jurnal tidak dapat dicatat pada tanggal itu.');
        }
    }

    /**
     * @param  list<array{account_id: int, debit: string, credit: string}>  $lines
     */
    private function assertBalanced(array $lines): void
    {
        if (count($lines) < 2) {
            throw new BusinessRuleException('Jurnal minimal memiliki dua baris.');
        }

        $debitTotal = 0;
        $creditTotal = 0;

        foreach ($lines as $line) {
            $debit = Money::toCents($line['debit']);
            $credit = Money::toCents($line['credit']);

            if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
                throw new BusinessRuleException('Setiap baris jurnal harus berisi satu sisi dengan nominal positif.');
            }

            $debitTotal += $debit;
            $creditTotal += $credit;
        }

        if ($debitTotal !== $creditTotal) {
            throw new BusinessRuleException(
                'Jurnal tidak seimbang: debit Rp '.Money::display(Money::fromCents($debitTotal)).' dan kredit Rp '.Money::display(Money::fromCents($creditTotal)).'.'
            );
        }
    }
}
