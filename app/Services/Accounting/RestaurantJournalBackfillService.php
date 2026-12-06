<?php

namespace App\Services\Accounting;

use App\Exceptions\BusinessRuleException;
use App\Models\JournalEntry;
use App\Models\RestaurantOrder;
use App\Models\TaxRate;
use App\Services\Restaurant\RestaurantOrderService;
use App\Services\Tax\TaxService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menjurnal pesanan restoran yang lunas sebelum modul akuntansi aktif. Subtotal dihitung ulang dari butir pesanan,
 * dan PBJT diverifikasi dengan tarif yang tersimpan. Pesanan yang tidak konsisten dilaporkan dan tidak dijurnal.
 * Pesanan yang dibebankan ke kamar tidak diproses di sini, karena jurnalnya sudah dibentuk oleh entri folio.
 */
class RestaurantJournalBackfillService
{
    private const METHODS = ['cash', 'card', 'transfer', 'qris'];

    public function __construct(
        private readonly SalesPostingService $sales,
        private readonly RestaurantOrderService $restaurant,
        private readonly TaxService $tax,
    ) {}

    /**
     * @return array{journaled: int, skipped: int, failed: list<array{order_id: int, reason: string}>}
     */
    public function run(bool $dryRun = false): array
    {
        $result = ['journaled' => 0, 'skipped' => 0, 'failed' => []];

        RestaurantOrder::query()
            ->where('status', RestaurantOrder::STATUS_PAID)
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('journal_entries')
                    ->whereColumn('journal_entries.source_id', 'restaurant_orders.id')
                    ->where('journal_entries.source_type', JournalEntry::SOURCE_RESTAURANT_ORDER);
            })
            ->orderBy('id')
            ->chunkById(200, function ($orders) use (&$result, $dryRun) {
                foreach ($orders as $order) {
                    try {
                        $amounts = $this->verifiedAmounts($order);

                        if (Money::toCents($amounts['subtotal']) === 0) {
                            $result['skipped']++;

                            continue;
                        }

                        if ($dryRun) {
                            $result['journaled']++;

                            continue;
                        }

                        DB::transaction(fn () => $this->sales->postRestaurantPayment(
                            $order,
                            $order->payment_method,
                            $amounts['subtotal'],
                            $amounts['service'],
                            $amounts['tax'],
                            null,
                            $amounts['date'],
                        ));
                        $result['journaled']++;
                    } catch (Throwable $e) {
                        $result['failed'][] = ['order_id' => $order->id, 'reason' => $e->getMessage()];
                    }
                }
            });

        return $result;
    }

    /**
     * @return array{subtotal: string, service: string, tax: string, date: string}
     */
    private function verifiedAmounts(RestaurantOrder $order): array
    {
        if (! in_array($order->payment_method, self::METHODS, true)) {
            throw new BusinessRuleException('Metode pembayaran pesanan tidak tercatat.');
        }

        $subtotal = $this->restaurant->subtotal($order);
        $service = $order->service_amount ?? '0.00';
        $tax = $order->tax_amount ?? '0.00';

        if ($order->service_tax_rate_id !== null) {
            $serviceRate = TaxRate::findOrFail($order->service_tax_rate_id);
            $expectedService = $this->tax->calculate($subtotal, $serviceRate);

            if (Money::toCents($expectedService) !== Money::toCents($service)) {
                throw new BusinessRuleException('Service charge tersimpan tidak sesuai dengan tarif dan subtotal. Pesanan perlu diperiksa sebelum dijurnal.');
            }
        }

        if ($order->tax_rate_id !== null) {
            $rate = TaxRate::findOrFail($order->tax_rate_id);
            $taxBase = number_format(round((float) $subtotal + (float) $service, 2), 2, '.', '');
            $expectedTax = $this->tax->calculate($taxBase, $rate);

            if (Money::toCents($expectedTax) !== Money::toCents($tax)) {
                throw new BusinessRuleException('PBJT tersimpan tidak sesuai dengan tarif dan subtotal. Pesanan perlu diperiksa sebelum dijurnal.');
            }
        }

        return [
            'subtotal' => $subtotal,
            'service' => $service,
            'tax' => $tax,
            'date' => ($order->closed_at ?? $order->created_at)->timezone('Asia/Jakarta')->toDateString(),
        ];
    }
}
