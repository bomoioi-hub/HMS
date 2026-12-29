<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\FolioEntry;
use App\Models\JournalEntry;
use App\Models\JournalLine;

/**
 * Memindahkan deposit yang sudah tercatat sebelum kewajiban deposit ada, dari pengurang piutang
 * ke utang deposit tamu. Jurnal asal tidak diubah. Reklasifikasi ditulis sebagai jurnal baru,
 * sehingga riwayat tetap utuh. Hanya folio yang masih terbuka yang direklasifikasi, karena folio
 * tertutup sudah menerapkan deposit ke piutang. Perintah ini aman dijalankan ulang.
 */
class DepositReclassService
{
    public function __construct(private readonly JournalService $journal) {}

    /**
     * Deposit yang punya pembalik lama (jenis refund generik) tidak disentuh dan dilaporkan,
     * karena saldonya perlu ditelusuri secara manual.
     *
     * @return array{reclassified: list<int>, manual: list<int>}
     */
    public function run(bool $dryRun = false): array
    {
        $reclassified = [];
        $manual = [];

        FolioEntry::where('type', 'deposit')
            ->orderBy('id')
            ->chunkById(100, function ($chunk) use ($dryRun, &$reclassified, &$manual) {
                foreach ($chunk as $entry) {
                    $alreadyMoved = JournalEntry::where('source_type', JournalEntry::SOURCE_DEPOSIT_RECLASS)
                        ->where('source_id', $entry->id)
                        ->exists();

                    if ($alreadyMoved) {
                        continue;
                    }

                    $hasLegacyReversal = FolioEntry::where('reversal_of_id', $entry->id)->exists();
                    $original = JournalEntry::where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)
                        ->where('source_id', $entry->id)
                        ->first();

                    if ($original === null) {
                        $manual[] = $entry->id;

                        continue;
                    }

                    // Folio yang sudah ditutup telah menerapkan deposit ke piutang. Memindahkannya lagi
                    // akan menciptakan kewajiban palsu, sehingga folio tertutup dilewati.
                    if (! $entry->folio?->isOpen()) {
                        continue;
                    }

                    // Deposit yang dijurnal dengan cara baru sudah mengkredit kewajiban, sehingga dilewati.
                    if (! $this->creditsReceivable($original)) {
                        continue;
                    }

                    if ($hasLegacyReversal) {
                        $manual[] = $entry->id;

                        continue;
                    }

                    if (! $dryRun) {
                        $amount = Money::fromCents(Money::toCents($entry->amount));

                        $this->journal->record(
                            'Reklasifikasi deposit '.$entry->id.' dari piutang tamu ke utang deposit tamu',
                            [
                                ['account_id' => $this->journal->accountId(Account::GUEST_RECEIVABLE), 'debit' => $amount, 'credit' => '0.00'],
                                ['account_id' => $this->journal->accountId(Account::DEPOSIT_LIABILITY), 'debit' => '0.00', 'credit' => $amount],
                            ],
                            JournalEntry::SOURCE_DEPOSIT_RECLASS,
                            $entry->id,
                            null,
                        );
                    }

                    $reclassified[] = $entry->id;
                }
            });

        return ['reclassified' => $reclassified, 'manual' => $manual];
    }

    private function creditsReceivable(JournalEntry $entry): bool
    {
        return JournalLine::query()
            ->where('journal_entry_id', $entry->id)
            ->where('account_id', $this->journal->accountId(Account::GUEST_RECEIVABLE))
            ->where('credit', '>', 0)
            ->exists();
    }
}
