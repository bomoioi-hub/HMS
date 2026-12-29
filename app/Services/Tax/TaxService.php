<?php

namespace App\Services\Tax;

use App\Exceptions\BusinessRuleException;
use App\Models\TaxCategory;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola dan menerapkan tarif PBJT. Tidak ada persentase pajak yang ditulis di kode.
 * Setiap tarif wajib memiliki dasar hukum dan hanya boleh berada di dalam rentang kategori.
 */
class TaxService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** Tarif yang berlaku pada tanggal tertentu untuk kategori dan wilayah, atau null. */
    public function activeRate(string $categoryCode, string $region, CarbonInterface $date): ?TaxRate
    {
        $day = $date->toDateString();

        return TaxRate::query()
            ->whereHas('category', fn ($q) => $q->where('code', $categoryCode))
            ->where('region_name', $region)
            ->where('effective_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day))
            ->with('category')
            ->first();
    }

    /** Sama seperti activeRate, tetapi menolak transaksi bila tarif belum dikonfigurasi. */
    public function requireRate(string $categoryCode, string $region, CarbonInterface $date): TaxRate
    {
        $rate = $this->activeRate($categoryCode, $region, $date);

        if (! $rate) {
            throw new BusinessRuleException(
                'Tarif PBJT untuk '.$region.' belum dikonfigurasi pada '.$date->format('d-m-Y').'. Lengkapi di menu Pajak sebelum melanjutkan.'
            );
        }

        return $rate;
    }

    /**
     * Pajak dihitung dari dasar pengenaan dan dibulatkan ke dua desimal dengan perhitungan
     * string desimal dari basis data, sehingga tidak ada kesalahan float pada nominal rupiah.
     */
    public function calculate(string $baseAmount, TaxRate $rate): string
    {
        $tax = round(((float) $baseAmount) * ((float) $rate->rate_percent) / 100, 2);

        return number_format($tax, 2, '.', '');
    }

    public function createRate(TaxCategory $category, string $region, string $ratePercent, string $from, ?string $to, string $legalReference, User $actor): TaxRate
    {
        $rate = (float) $ratePercent;

        if ($rate < (float) $category->band_min_percent || $rate > (float) $category->band_max_percent) {
            throw new BusinessRuleException(sprintf(
                'Tarif %s%% di luar rentang yang diizinkan untuk %s (%s%% sampai %s%%).',
                $ratePercent,
                $category->name,
                $category->band_min_percent,
                $category->band_max_percent,
            ));
        }

        if (trim($legalReference) === '') {
            throw new BusinessRuleException('Dasar hukum tarif (peraturan daerah) wajib diisi.');
        }

        try {
            return DB::transaction(function () use ($category, $region, $ratePercent, $from, $to, $legalReference, $actor) {
                $taxRate = TaxRate::create([
                    'tax_category_id' => $category->id,
                    'region_name' => $region,
                    'rate_percent' => $ratePercent,
                    'effective_from' => $from,
                    'effective_to' => $to,
                    'legal_reference' => $legalReference,
                    'created_by' => $actor->id,
                ]);

                $this->audit->log('tax.rate_created', $taxRate, [
                    'category' => $category->code,
                    'region' => $region,
                    'rate' => $ratePercent,
                    'by' => $actor->name,
                ]);

                return $taxRate;
            });
        } catch (QueryException $e) {
            // 23P01: rentang tanggal tumpang tindih untuk kategori dan wilayah yang sama.
            if ($e->getCode() === '23P01') {
                throw new BusinessRuleException('Rentang tanggal tumpang tindih dengan tarif lain untuk kategori dan wilayah ini.');
            }

            throw $e;
        }
    }
}
