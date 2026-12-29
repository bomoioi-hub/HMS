<?php

namespace App\Services\Restaurant;

use App\Exceptions\BusinessRuleException;
use App\Models\Folio;
use App\Models\KotTicket;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\RestaurantTable;
use App\Models\TaxCategory;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Accounting\SalesPostingService;
use App\Services\Audit\AuditLogger;
use App\Services\Folio\FolioService;
use App\Services\Tax\TaxService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pesanan restoran dan KOT. Total dihitung di basis data (SUM dengan tipe DECIMAL),
 * sehingga tidak ada pembulatan float pada nominal rupiah.
 */
class RestaurantOrderService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly FolioService $folios,
        private readonly TaxService $tax,
        private readonly SalesPostingService $sales,
    ) {}

    public function open(?RestaurantTable $table, ?string $guestName, User $actor): RestaurantOrder
    {
        if (! $actor->can('restaurant.order')) {
            throw new BusinessRuleException('Anda tidak berwenang membuka pesanan restoran.');
        }

        if (! $table && blank($guestName)) {
            throw new BusinessRuleException('Pesanan tanpa meja wajib mencantumkan nama tamu.');
        }

        return DB::transaction(function () use ($table, $guestName, $actor) {
            if ($table) {
                if (! $table->is_active) {
                    throw new BusinessRuleException('Meja '.$table->code.' tidak aktif.');
                }

                $table = RestaurantTable::whereKey($table->id)->lockForUpdate()->first();
                if ($table->status === RestaurantTable::OCCUPIED) {
                    throw new BusinessRuleException('Meja '.$table->code.' sedang terisi pesanan lain.');
                }
                $table->update(['status' => RestaurantTable::OCCUPIED]);
            }

            $order = RestaurantOrder::create([
                'code' => 'RST-'.strtoupper(Str::random(6)),
                'restaurant_table_id' => $table?->id,
                'guest_name' => $guestName,
                'status' => RestaurantOrder::STATUS_OPEN,
                'created_by' => $actor->id,
            ]);

            $this->audit->log('restaurant.order_opened', $order, ['by' => $actor->name]);

            return $order;
        });
    }

    public function addItem(RestaurantOrder $order, MenuItem $menuItem, int $quantity, ?string $notes, User $actor): RestaurantOrderItem
    {
        $this->assertCanOrder($actor);

        if (! $menuItem->is_active || ! $menuItem->is_available) {
            throw new BusinessRuleException($menuItem->name.' sedang tidak tersedia.');
        }

        if ($quantity < 1 || $quantity > 50) {
            throw new BusinessRuleException('Jumlah pesanan harus antara 1 dan 50.');
        }

        $unitPrice = (float) $menuItem->price;
        $lineTotal = number_format(round($unitPrice * $quantity, 2), 2, '.', '');

        return DB::transaction(function () use ($order, $menuItem, $quantity, $notes, $unitPrice, $lineTotal) {
            $this->lockOpenOrder($order);

            return RestaurantOrderItem::create([
                'restaurant_order_id' => $order->id,
                'menu_item_id' => $menuItem->id,
                'item_name' => $menuItem->name,
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'quantity' => $quantity,
                'line_total' => $lineTotal,
                'station' => $menuItem->station,
                'kitchen_status' => RestaurantOrderItem::PENDING,
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Mengirim item yang belum dikirim sebagai satu KOT per stasiun.
     */
    public function sendKot(RestaurantOrder $order, User $actor): array
    {
        $this->assertCanOrder($actor);

        return DB::transaction(function () use ($order, $actor) {
            $this->lockOpenOrder($order);

            $pending = $order->items()->where('kitchen_status', RestaurantOrderItem::PENDING)->get();

            if ($pending->isEmpty()) {
                throw new BusinessRuleException('Tidak ada item baru yang perlu dikirim ke dapur.');
            }

            $tickets = [];
            foreach ($pending->groupBy('station') as $station => $items) {
                $sequence = (int) $order->tickets()->max('sequence_no') + 1;

                $ticket = KotTicket::create([
                    'restaurant_order_id' => $order->id,
                    'station' => $station,
                    'sequence_no' => $sequence,
                    'sent_by' => $actor->id,
                    'sent_at' => now(),
                ]);

                RestaurantOrderItem::whereIn('id', $items->pluck('id'))->update([
                    'kot_ticket_id' => $ticket->id,
                    'kitchen_status' => RestaurantOrderItem::SENT,
                    'updated_at' => now(),
                ]);

                $tickets[] = $ticket;
            }

            $this->audit->log('restaurant.kot_sent', $order, [
                'tickets' => count($tickets),
                'by' => $actor->name,
            ]);

            return $tickets;
        });
    }

    public function markItemReady(RestaurantOrderItem $item, User $actor): RestaurantOrderItem
    {
        if (! $actor->can('restaurant.kot')) {
            throw new BusinessRuleException('Anda tidak berwenang memperbarui status dapur.');
        }

        if ($item->kitchen_status !== RestaurantOrderItem::SENT) {
            throw new BusinessRuleException('Hanya item yang sedang diproses dapur yang dapat ditandai siap.');
        }

        $item->update(['kitchen_status' => RestaurantOrderItem::READY]);

        return $item->refresh();
    }

    public function markItemServed(RestaurantOrderItem $item, User $actor): RestaurantOrderItem
    {
        $this->assertCanOrder($actor);

        if ($item->kitchen_status !== RestaurantOrderItem::READY) {
            throw new BusinessRuleException('Item hanya dapat disajikan setelah siap saji.');
        }

        $item->update(['kitchen_status' => RestaurantOrderItem::SERVED]);

        return $item->refresh();
    }

    /** Item hanya dapat dibatalkan sebelum dikirim ke dapur. */
    public function cancelPendingItem(RestaurantOrderItem $item, User $actor): RestaurantOrderItem
    {
        $this->assertCanOrder($actor);

        return DB::transaction(function () use ($item) {
            $this->lockOpenOrder($item->order);
            $item->refresh();

            if ($item->kitchen_status !== RestaurantOrderItem::PENDING) {
                throw new BusinessRuleException('Item yang sudah dikirim ke dapur tidak dapat dibatalkan.');
            }

            $item->update(['kitchen_status' => RestaurantOrderItem::CANCELLED]);

            return $item->refresh();
        });
    }

    /** Pesanan tanpa item aktif dapat dibatalkan agar mejanya tidak tertahan. */
    public function cancelEmptyOrder(RestaurantOrder $order, User $actor): RestaurantOrder
    {
        $this->assertCanOrder($actor);

        return DB::transaction(function () use ($order, $actor) {
            $this->lockOpenOrder($order);

            if ($order->items()->where('kitchen_status', '!=', RestaurantOrderItem::CANCELLED)->exists()) {
                throw new BusinessRuleException('Pesanan yang masih memiliki item tidak dapat dibatalkan.');
            }

            $order->update(['status' => RestaurantOrder::STATUS_CANCELLED, 'closed_at' => now()]);
            $this->releaseTable($order);

            $this->audit->log('restaurant.order_cancelled', $order, ['by' => $actor->name]);

            return $order;
        });
    }

    /** Total yang dibayar tamu: subtotal item, service charge, dan PBJT yang sudah ditetapkan. */
    public function total(RestaurantOrder $order): string
    {
        return $this->addAmounts($this->subtotal($order), (string) $order->service_amount, (string) $order->tax_amount);
    }

    public function subtotal(RestaurantOrder $order): string
    {
        $sum = $order->items()
            ->where('kitchen_status', '!=', RestaurantOrderItem::CANCELLED)
            ->selectRaw('COALESCE(SUM(line_total), 0) AS total')
            ->value('total');

        return number_format((float) $sum, 2, '.', '');
    }

    /**
     * Service charge dihitung dari subtotal. PBJT makanan dan minuman dihitung dari subtotal
     * ditambah service charge, sesuai ketentuan dasar pengenaan yang berlaku.
     *
     * @return array{service: string, tax: string, serviceRate: TaxRate, taxRate: TaxRate}
     */
    private function charges(RestaurantOrder $order): array
    {
        $now = Carbon::now('Asia/Jakarta');
        $region = config('hms.tax_region');

        $serviceRate = $this->tax->requireRate(TaxCategory::SERVICE_CHARGE, $region, $now);
        $taxRate = $this->tax->requireRate(TaxCategory::FOOD_BEVERAGE, $region, $now);

        $subtotal = $this->subtotal($order);
        $service = $this->tax->calculate($subtotal, $serviceRate);
        $tax = $this->tax->calculate($this->addAmounts($subtotal, $service), $taxRate);

        return ['service' => $service, 'tax' => $tax, 'serviceRate' => $serviceRate, 'taxRate' => $taxRate];
    }

    private function addAmounts(string ...$amounts): string
    {
        return number_format(round(array_sum(array_map('floatval', $amounts)), 2), 2, '.', '');
    }

    public function pay(RestaurantOrder $order, string $method, User $actor): RestaurantOrder
    {
        $this->assertCanPay($actor);

        return DB::transaction(function () use ($order, $method, $actor) {
            $this->lockOpenOrder($order);
            $this->assertReadyToClose($order, $method);

            $charges = $this->charges($order);
            $subtotal = $this->subtotal($order);

            $order->update([
                'status' => RestaurantOrder::STATUS_PAID,
                'payment_method' => $method,
                'service_amount' => $charges['service'],
                'service_tax_rate_id' => $charges['serviceRate']->id,
                'tax_rate_id' => $charges['taxRate']->id,
                'tax_amount' => $charges['tax'],
                'closed_at' => now(),
            ]);
            $this->releaseTable($order);

            $this->sales->postRestaurantPayment($order, $method, $subtotal, $charges['service'], $charges['tax'], $actor);

            $this->audit->log('restaurant.order_paid', $order, [
                'subtotal' => $subtotal,
                'service' => $charges['service'],
                'pbjt' => $charges['tax'],
                'method' => $method,
                'by' => $actor->name,
            ]);

            return $order->refresh();
        });
    }

    /**
     * Membebankan total pesanan ke folio tamu yang sedang menginap. Pesanan menjadi final.
     */
    public function chargeToRoom(RestaurantOrder $order, Reservation $reservation, User $actor): RestaurantOrder
    {
        $this->assertCanPay($actor);

        if ($reservation->status !== Reservation::CHECKED_IN) {
            throw new BusinessRuleException('Biaya hanya dapat dibebankan ke tamu yang sedang check-in.');
        }

        $folio = Folio::where('reservation_id', $reservation->id)->first();
        if (! $folio || ! $folio->isOpen()) {
            throw new BusinessRuleException('Folio tamu tidak tersedia.');
        }

        return DB::transaction(function () use ($order, $reservation, $folio, $actor) {
            $this->lockOpenOrder($order);
            $this->assertReadyToClose($order, null);

            $charges = $this->charges($order);
            $subtotal = $this->subtotal($order);

            $this->folios->post($folio, 'charge', 'restaurant', 'Pesanan restoran '.$order->code, $subtotal, $actor);

            // Nominal nol tidak dicatat di folio, karena folio menolak nominal nol.
            if ((float) $charges['service'] > 0) {
                $this->folios->post(
                    $folio,
                    'charge',
                    'service',
                    'Service charge '.$charges['serviceRate']->rate_percent.'% — '.$order->code,
                    $charges['service'],
                    $actor,
                );
            }

            if ((float) $charges['tax'] > 0) {
                $this->folios->post(
                    $folio,
                    'charge',
                    TaxCategory::FOOD_BEVERAGE,
                    'PBJT Makanan dan/atau Minuman '.$charges['taxRate']->rate_percent.'% — '.$order->code,
                    $charges['tax'],
                    $actor,
                );
            }

            $order->update([
                'status' => RestaurantOrder::STATUS_CHARGED_TO_ROOM,
                'reservation_id' => $reservation->id,
                'service_amount' => $charges['service'],
                'service_tax_rate_id' => $charges['serviceRate']->id,
                'tax_rate_id' => $charges['taxRate']->id,
                'tax_amount' => $charges['tax'],
                'closed_at' => now(),
            ]);
            $this->releaseTable($order);

            $this->audit->log('restaurant.order_charged_to_room', $order, [
                'subtotal' => $subtotal,
                'service' => $charges['service'],
                'pbjt' => $charges['tax'],
                'by' => $actor->name,
            ]);

            return $order->refresh();
        });
    }

    private function assertReadyToClose(RestaurantOrder $order, ?string $method): void
    {
        if ($method !== null && ! in_array($method, RestaurantOrder::PAYMENT_METHODS, true)) {
            throw new BusinessRuleException('Metode pembayaran tidak dikenal.');
        }

        if ($order->items()->where('kitchen_status', RestaurantOrderItem::PENDING)->exists()) {
            throw new BusinessRuleException('Masih ada item yang belum dikirim ke dapur. Kirim KOT terlebih dahulu.');
        }

        if ((float) $this->subtotal($order) <= 0) {
            throw new BusinessRuleException('Pesanan kosong tidak dapat ditutup.');
        }
    }

    private function releaseTable(RestaurantOrder $order): void
    {
        if ($order->restaurant_table_id) {
            RestaurantTable::whereKey($order->restaurant_table_id)->update(['status' => RestaurantTable::AVAILABLE]);
        }
    }

    /** Status dibaca ulang setelah baris dikunci, agar permintaan ganda tidak menutup pesanan dua kali. */
    private function lockOpenOrder(RestaurantOrder $order): void
    {
        RestaurantOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
        $order->refresh();

        if ($order->status !== RestaurantOrder::STATUS_OPEN) {
            throw new BusinessRuleException('Pesanan '.$order->code.' sudah ditutup.');
        }
    }

    private function assertCanOrder(User $actor): void
    {
        if (! $actor->can('restaurant.order')) {
            throw new BusinessRuleException('Anda tidak berwenang mengubah pesanan restoran.');
        }
    }

    private function assertCanPay(User $actor): void
    {
        if (! $actor->can('restaurant.pay')) {
            throw new BusinessRuleException('Anda tidak berwenang menutup pembayaran restoran.');
        }
    }
}
