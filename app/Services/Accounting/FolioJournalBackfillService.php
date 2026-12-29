<?php

namespace App\Services\Accounting;

use App\Models\FolioEntry;
use App\Models\JournalEntry;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menjurnal entri folio yang dibuat sebelum modul akuntansi aktif, sehingga pembalikannya bisa dijurnal.
 * Entri diproses menurut id agar entri asal selalu dijurnal sebelum pembaliknya.
 */
class FolioJournalBackfillService
{
    public function __construct(private readonly SalesPostingService $sales) {}

    /**
     * @return array{journaled: int, failed: list<array{entry_id: int, reason: string}>}
     */
    public function run(bool $dryRun = false): array
    {
        $result = ['journaled' => 0, 'failed' => []];

        FolioEntry::query()
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('journal_entries')
                    ->whereColumn('journal_entries.source_id', 'folio_entries.id')
                    ->where('journal_entries.source_type', JournalEntry::SOURCE_FOLIO_ENTRY);
            })
            ->orderBy('id')
            ->chunkById(200, function ($entries) use (&$result, $dryRun) {
                foreach ($entries as $entry) {
                    if ($dryRun) {
                        $result['journaled']++;

                        continue;
                    }

                    try {
                        DB::transaction(fn () => $this->postEntry($entry));
                        $result['journaled']++;
                    } catch (Throwable $e) {
                        $result['failed'][] = ['entry_id' => $entry->id, 'reason' => $e->getMessage()];
                    }
                }
            });

        return $result;
    }

    private function postEntry(FolioEntry $entry): void
    {
        if ($entry->isReversal()) {
            $original = FolioEntry::findOrFail($entry->reversal_of_id);
            $this->sales->postFolioReversal($entry, $original, null, $this->journalDate($entry));

            return;
        }

        $this->sales->postFolioEntry($entry, null, $this->journalDate($entry));
    }

    /** Tanggal jurnal mengikuti tanggal transaksi asal, bukan tanggal saat backfill dijalankan. */
    private function journalDate(FolioEntry $entry): string
    {
        return $entry->created_at->timezone('Asia/Jakarta')->toDateString();
    }
}
