<?php

namespace App\Services\Folio;

use App\Models\Folio;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Accounting\Money;
use App\Services\Tax\TaxService;
use Illuminate\Support\Carbon;

/**
 * Membebankan sewa kamar beserta service charge dan PBJT ke folio.
 * Dipakai saat check-in dan saat menginap diperpanjang, agar perhitungannya selalu sama.
 */
class RoomChargeService
{
    public function __construct(
        private readonly FolioService $folios,
        private readonly TaxService $tax,
    ) {}

    /**
     * Tarif service charge dan PBJT wajib sudah dikonfigurasi. Tanpa keduanya transaksi ditolak,
     * agar biaya tidak dibukukan dengan angka yang belum ditetapkan.
     */
    public function post(Folio $folio, string $label, int $nights, string $ratePerNight, User $actor): void
    {
        $roomCharge = Money::fromCents($nights * Money::toCents($ratePerNight));

        if (Money::toCents($roomCharge) <= 0) {
            return;
        }

        $today = Carbon::now('Asia/Jakarta');
        $serviceRate = $this->tax->requireRate(TaxCategory::SERVICE_CHARGE, config('hms.tax_region'), $today);
        $taxRate = $this->tax->requireRate(TaxCategory::HOTEL, config('hms.tax_region'), $today);

        $this->folios->post(
            $folio,
            'charge',
            'room',
            $label.' — '.$nights.' malam × Rp '.number_format((float) $ratePerNight, 0, ',', '.'),
            $roomCharge,
            $actor,
        );

        // Service charge dicatat terpisah dari sewa kamar. Nominal nol tidak dicatat,
        // karena folio menolak nominal nol.
        $serviceCharge = $this->tax->calculate($roomCharge, $serviceRate);
        if (Money::toCents($serviceCharge) > 0) {
            $this->folios->post(
                $folio,
                'charge',
                'service',
                'Service charge '.$serviceRate->rate_percent.'% atas sewa kamar',
                $serviceCharge,
                $actor,
            );
        }

        // PBJT dihitung dari sewa kamar ditambah service charge.
        $taxBase = Money::fromCents(Money::toCents($roomCharge) + Money::toCents($serviceCharge));
        $roomTax = $this->tax->calculate($taxBase, $taxRate);

        if (Money::toCents($roomTax) > 0) {
            $this->folios->post(
                $folio,
                'charge',
                TaxCategory::HOTEL,
                'PBJT Jasa Perhotelan '.$taxRate->rate_percent.'% atas sewa kamar dan service charge',
                $roomTax,
                $actor,
            );
        }
    }
}
