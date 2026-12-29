<?php

namespace App\Console\Commands;

use App\Services\Rfid\RfidCardService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('rfid:rekonsiliasi {--dry-run : Hitung penerbitan yang akan diselesaikan tanpa menulis apa pun}')]
#[Description('Menyelesaikan penerbitan kartu RFID yang tertinggal pending setelah encoder mengonfirmasi.')]
class RekonsiliasiPenerbitanKartu extends Command
{
    /**
     * Penerbitan tanpa referensi tersimpan tidak disentuh dan harus diverifikasi secara fisik.
     * Perintah ini aman dijalankan ulang.
     */
    public function handle(RfidCardService $cards): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $cards->reconcilePending($dryRun);

        $this->info(($dryRun ? 'Akan diselesaikan: ' : 'Diselesaikan: ').count($result['completed']).' penerbitan.');
        $this->line('Perlu verifikasi manual: '.count($result['manual']).' penerbitan.');

        foreach ($result['manual'] as $issuanceId) {
            $this->warn('Penerbitan #'.$issuanceId.' tidak dapat diselesaikan otomatis. Verifikasi kartu fisik lalu tindak lanjuti secara manual.');
        }

        return $result['manual'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
