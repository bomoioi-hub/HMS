<?php

namespace App\Services\NightAudit;

use App\Exceptions\BusinessRuleException;
use App\Models\DailyClosing;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menutup tanggal hotel satu per satu secara berurutan. Hanya tanggal yang sudah lewat yang dapat ditutup,
 * sehingga transaksi hari ini tidak pernah terkunci. Setelah ditutup, JournalService menolak jurnal
 * bertanggal pada atau sebelum tanggal tersebut.
 */
class NightAuditService
{
    public function __construct(
        private readonly DailySummaryService $summaries,
        private readonly AuditLogger $audit,
    ) {}

    /** Tanggal berikutnya yang harus ditutup. Penutupan pertama dimulai dari kemarin. */
    public function nextDate(): Carbon
    {
        $last = DailyClosing::lastClosedDate();

        return $last === null
            ? Carbon::yesterday('Asia/Jakarta')
            : Carbon::parse($last, 'Asia/Jakarta')->addDay();
    }

    public function canCloseNow(): bool
    {
        return $this->nextDate()->toDateString() < Carbon::now('Asia/Jakarta')->toDateString();
    }

    /**
     * Reservasi yang harus diselesaikan sebelum tanggal ditutup.
     *
     * @return array{arrivals: Collection<int, Reservation>, departures: Collection<int, Reservation>}
     */
    public function blockers(Carbon $date): array
    {
        $query = fn () => Reservation::query()->with(['guest', 'room'])->orderBy('code');

        return [
            'arrivals' => $query()->where('status', Reservation::CONFIRMED)->whereDate('check_in_date', '<=', $date->toDateString())->get(),
            'departures' => $query()->where('status', Reservation::CHECKED_IN)->whereDate('check_out_date', '<=', $date->toDateString())->get(),
        ];
    }

    /** @param  string  $businessDate  tanggal yang dilihat petugas di layar, agar kiriman ganda tidak menutup dua hari */
    public function close(string $businessDate, ?string $notes, User $actor): DailyClosing
    {
        $date = $this->nextDate();

        if ($date->toDateString() !== Carbon::parse($businessDate)->toDateString()) {
            throw new BusinessRuleException('Tanggal yang harus ditutup berikutnya adalah '.$date->format('d-m-Y').'. Muat ulang halaman.');
        }

        if (! $this->canCloseNow()) {
            throw new BusinessRuleException('Tanggal '.$date->format('d-m-Y').' belum berakhir, sehingga belum dapat ditutup.');
        }

        $blockers = $this->blockers($date);
        if ($blockers['arrivals']->isNotEmpty() || $blockers['departures']->isNotEmpty()) {
            throw new BusinessRuleException('Selesaikan dahulu kedatangan dan keberangkatan yang tertunda sebelum menutup hari.');
        }

        try {
            return DB::transaction(function () use ($date, $notes, $actor) {
                $closing = DailyClosing::create([
                    'business_date' => $date->toDateString(),
                    'summary' => $this->summaries->forDate($date),
                    'notes' => $notes,
                    'closed_by' => $actor->id,
                    'created_at' => Carbon::now(),
                ]);

                $this->audit->log('night_audit.closed', $closing, ['business_date' => $date->toDateString()]);

                return $closing;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('Tanggal '.$date->format('d-m-Y').' sudah ditutup oleh petugas lain.');
        }
    }
}
