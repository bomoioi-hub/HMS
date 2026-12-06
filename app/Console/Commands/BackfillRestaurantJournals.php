<?php

namespace App\Console\Commands;

use App\Services\Accounting\RestaurantJournalBackfillService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('accounting:backfill-restaurant {--dry-run : Hitung pesanan yang akan dijurnal tanpa menulis apa pun}')]
#[Description('Menjurnal pesanan restoran lunas yang belum tercatat di pembukuan.')]
class BackfillRestaurantJournals extends Command
{
    /**
     * Pesanan yang tidak konsisten dilaporkan dan tidak dijurnal. Perintah ini aman dijalankan ulang.
     */
    public function handle(RestaurantJournalBackfillService $backfill): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $backfill->run($dryRun);

        $this->info(($dryRun ? 'Akan dijurnal: ' : 'Dijurnal: ').$result['journaled'].' pesanan.');
        $this->line('Dilewati karena nilainya nol: '.$result['skipped'].' pesanan.');

        foreach ($result['failed'] as $failure) {
            $this->error('Gagal pesanan '.$failure['order_id'].': '.$failure['reason']);
        }

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
