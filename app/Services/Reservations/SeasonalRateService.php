<?php

namespace App\Services\Reservations;

use App\Exceptions\BusinessRuleException;
use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola kalender tarif musiman dan menentukan tarif per malam untuk setiap tanggal menginap.
 * Malam yang tidak termasuk periode mana pun memakai tarif dasar tipe kamar.
 */
class SeasonalRateService
{
    /** Kode SQLSTATE PostgreSQL untuk pelanggaran exclusion constraint. */
    private const EXCLUSION_VIOLATION = '23P01';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws BusinessRuleException jika periode tidak valid atau bertabrakan dengan periode lain.
     */
    public function createPeriod(
        RoomType $roomType,
        string $name,
        string $startDate,
        string $endDate,
        string $ratePerNight,
        User $actor,
    ): SeasonalRate {
        return $this->savePeriod(null, $roomType, $name, $startDate, $endDate, $ratePerNight, $actor);
    }

    /**
     * Mengubah periode. Reservasi yang sudah dibuat tetap memakai tarif yang disimpan saat itu.
     *
     * @throws BusinessRuleException jika periode tidak valid atau bertabrakan dengan periode lain.
     */
    public function updatePeriod(
        SeasonalRate $period,
        string $name,
        string $startDate,
        string $endDate,
        string $ratePerNight,
        User $actor,
    ): SeasonalRate {
        return $this->savePeriod($period, $period->roomType, $name, $startDate, $endDate, $ratePerNight, $actor);
    }

    public function deletePeriod(SeasonalRate $period): void
    {
        DB::transaction(function () use ($period) {
            $this->audit->log('seasonal_rate.deleted', $period, [
                'room_type_id' => $period->room_type_id,
                'start' => $period->start_date->toDateString(),
                'end' => $period->end_date->toDateString(),
                'rate' => number_format((float) $period->rate_per_night, 2, '.', ''),
            ]);

            $period->delete();
        });
    }

    private function savePeriod(
        ?SeasonalRate $existing,
        RoomType $roomType,
        string $name,
        string $startDate,
        string $endDate,
        string $ratePerNight,
        User $actor,
    ): SeasonalRate {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay();

        if ($end->lessThan($start)) {
            throw new BusinessRuleException('Tanggal akhir periode tidak boleh sebelum tanggal awal.');
        }

        if ((float) $ratePerNight <= 0) {
            throw new BusinessRuleException('Tarif per malam harus lebih dari nol.');
        }

        try {
            return DB::transaction(function () use ($existing, $roomType, $name, $start, $end, $ratePerNight, $actor) {
                $attributes = [
                    'name' => trim($name),
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'rate_per_night' => $ratePerNight,
                ];

                if ($existing) {
                    $existing->update($attributes);
                    $period = $existing;
                    $action = 'seasonal_rate.updated';
                } else {
                    $period = SeasonalRate::create($attributes + [
                        'room_type_id' => $roomType->id,
                        'created_by' => $actor->id,
                    ]);
                    $action = 'seasonal_rate.created';
                }

                $this->audit->log($action, $period, [
                    'room_type' => $roomType->code,
                    'start' => $period->start_date->toDateString(),
                    'end' => $period->end_date->toDateString(),
                    'rate' => number_format((float) $ratePerNight, 2, '.', ''),
                ]);

                return $period;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === self::EXCLUSION_VIOLATION) {
                throw new BusinessRuleException(
                    'Periode bertabrakan dengan periode tarif lain untuk tipe kamar '.$roomType->name.'.'
                );
            }

            throw $e;
        }
    }

    /**
     * Tarif per malam untuk setiap tanggal malam, dengan kunci tanggal Y-m-d.
     * Malam check-out tidak termasuk.
     *
     * @return array<string, string>
     */
    public function nightlyRates(RoomType $roomType, Carbon $checkIn, Carbon $checkOut): array
    {
        $firstNight = $checkIn->copy()->startOfDay();
        $lastNight = $checkOut->copy()->startOfDay()->subDay();

        if ($lastNight->lessThan($firstNight)) {
            return [];
        }

        $periods = SeasonalRate::query()
            ->where('room_type_id', $roomType->id)
            ->whereDate('start_date', '<=', $lastNight->toDateString())
            ->whereDate('end_date', '>=', $firstNight->toDateString())
            ->orderBy('start_date')
            ->get();

        $baseRate = number_format((float) $roomType->base_rate, 2, '.', '');
        $rates = [];

        for ($night = $firstNight->copy(); $night->lessThanOrEqualTo($lastNight); $night->addDay()) {
            $day = $night->toDateString();
            $period = $periods->first(
                fn (SeasonalRate $p) => $p->start_date->toDateString() <= $day && $p->end_date->toDateString() >= $day
            );

            $rates[$day] = $period
                ? number_format((float) $period->rate_per_night, 2, '.', '')
                : $baseRate;
        }

        return $rates;
    }

    /**
     * Satu tarif yang berlaku untuk seluruh malam, atau null jika tarif berbeda antar malam.
     *
     * @param  array<string, string>  $nightlyRates
     */
    public function uniformRate(array $nightlyRates): ?string
    {
        $distinct = array_values(array_unique($nightlyRates));

        return count($distinct) === 1 ? $distinct[0] : null;
    }

    /** Tarif setelah diskon persen, dibulatkan ke dua desimal. */
    public function discounted(string $rate, string $discountPercent): string
    {
        return number_format(round((float) $rate * (100 - (float) $discountPercent) / 100, 2), 2, '.', '');
    }
}
