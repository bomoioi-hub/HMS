<?php

namespace App\Console\Commands;

use App\Exceptions\BusinessRuleException;
use App\Models\Reservation;
use App\Services\Reservations\ReservationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('reservasi:tandai-no-show {--dry-run : Hitung reservasi yang akan ditandai tanpa menulis apa pun}')]
#[Description('Menandai reservasi terkonfirmasi yang tidak datang setelah tanggal masuk lewat.')]
class TandaiReservasiNoShow extends Command
{
    /**
     * Hanya reservasi dengan tanggal masuk sebelum hari ini (zona Asia/Jakarta) yang diproses.
     * Perintah ini aman dijalankan ulang, karena reservasi yang sudah ditandai tidak disentuh lagi.
     */
    public function handle(ReservationService $reservations): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $marked = 0;
        $failed = [];

        Reservation::where('status', Reservation::CONFIRMED)
            ->whereDate('check_in_date', '<', $today)
            ->chunkById(100, function ($chunk) use ($dryRun, $reservations, &$marked, &$failed) {
                foreach ($chunk as $reservation) {
                    if ($dryRun) {
                        $marked++;

                        continue;
                    }

                    try {
                        $reservations->markNoShow($reservation);
                        $marked++;
                    } catch (BusinessRuleException $e) {
                        $failed[] = $reservation->code.': '.$e->getMessage();
                    }
                }
            });

        $this->info(($dryRun ? 'Akan ditandai: ' : 'Ditandai: ').$marked.' reservasi.');

        foreach ($failed as $message) {
            $this->error($message);
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
