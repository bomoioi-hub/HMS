<?php

namespace App\Console\Commands;

use App\Services\Accounting\FolioJournalBackfillService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('accounting:backfill-folio {--dry-run : Hitung entri yang akan dijurnal tanpa menulis apa pun}')]
#[Description('Menjurnal entri folio yang belum tercatat di pembukuan, termasuk pembalikannya.')]
class BackfillFolioJournals extends Command
{
    /**
     * Jalankan backfill dan tampilkan ringkasan. Perintah ini aman dijalankan ulang karena hanya memproses entri yang belum punya jurnal.
     */
    public function handle(FolioJournalBackfillService $backfill): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $backfill->run($dryRun);

        $this->info(($dryRun ? 'Akan dijurnal: ' : 'Dijurnal: ').$result['journaled'].' entri.');

        foreach ($result['failed'] as $failure) {
            $this->error('Gagal entri '.$failure['entry_id'].': '.$failure['reason']);
        }

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
