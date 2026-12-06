<?php

namespace App\Console\Commands;

use App\Services\Accounting\DepositReclassService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pembukuan:reklasifikasi-deposit {--dry-run : Hitung deposit yang akan direklasifikasi tanpa menulis apa pun}')]
#[Description('Memindahkan deposit lama dari piutang tamu ke utang deposit tamu.')]
class ReklasifikasiDepositTamu extends Command
{
    public function handle(DepositReclassService $reclass): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $reclass->run($dryRun);

        $this->info(($dryRun ? 'Akan direklasifikasi: ' : 'Direklasifikasi: ').count($result['reclassified']).' deposit.');
        $this->line('Perlu tinjauan manual: '.count($result['manual']).' deposit.');

        foreach ($result['manual'] as $entryId) {
            $this->warn('Deposit #'.$entryId.' memiliki pembalik lama atau tidak memiliki jurnal asal. Tinjau secara manual.');
        }

        return $result['manual'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
