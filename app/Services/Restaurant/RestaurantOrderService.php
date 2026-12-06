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
use App\Models\User;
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
    ) {
    }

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
        $this->assertOpen($order);

        if (! $menuItem->is_active || ! $menuItem->is_available) {
            throw new BusinessRuleException($menuItem->name.' sedang tidak tersedia.');
        }

        if ($quantity < 1 || $quantity > 50) {
            throw new BusinessRuleException('Jumlah pesanan harus antara 1 dan 50.');
        }

        $unitPrice = (float) $menuItem->price;
        $lineTotal = number_format(round($unitPrice * $quantity, 2), 2, '.', '');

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
    }

    /**
     * Mengirim item yang belum dikirim sebagai satu KOT per stasiun.
     */
    public function sendKot(RestaurantOrder $order, User $actor): array
    {
        $this->assertCanOrder($actor);
        $this->assertOpen($order);

        return DB::transaction(function () use ($order, $actor) {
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
        $this->assertOpen($item->order);

        if ($item->kitchen_status !== RestaurantOrderItem::PENDING) {
            throw new BusinessRuleException('Item yang sudah dikirim ke dapur tidak dapat dibatalkan.');
        }

        $item->update(['kitchen_status' => RestaurantOrderItem::CANCELLED]);

        return $item->refresh();
    }

    /** Total yang dibayar tamu: subtotal item ditambah PBJT yang sudah ditetapkan. */
    public function total(RestaurantOrder $order): string
    {
        return number_format((float) $this->subtotal($order) + (float) $order->tax_amount, 2, '.', '');
    }

    public function subtotal(RestaurantOrder $order): string
    {
        $sum = $order->items()
            ->where('kitchen_status', '!=', RestaurantOrderItem::CANCELLED)
            ->selectRaw('COALESCE(SUM(line_total), 0) AS total')
            ->value('total');

        return number_format((float) $sum, 2, '.', '');
    }

    public function pay(RestaurantOrder $order, string $method, User $actor): RestaurantOrder
    {
        $this->assertCanPay($actor);
        $this->assertOpen($order);
        $this->assertReadyToClose($order, $method);

        $taxRate = $this->tax->requireRate(TaxCategory::FOOD_BEVERAGE, config('hms.tax_region'), Carbon::now('Asia/Jakarta'));
        $tax = $this->tax->calculate($this->subtotal($order), $taxRate);

        return DB::transaction(function () use ($order, $method, $actor, $taxRate, $tax) {
            $order->update([
                'status' => RestaurantOrder::STATUS_PAID,
                'payment_method' => $method,
                'tax_rate_id' => $taxRate->id,
                'tax_amount' => $tax,
                'closed_at' => now(),
            ]);
            $this->releaseTable($order);

            $this->audit->log('restaurant.order_paid', $order, [
                'subtotal' => $this->subtotal($order),
                'pbjt' => $tax,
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
        $this->assertOpen($order);
        $this->assertReadyToClose($order, null);

        if ($reservation->status !== Reservation::CHECKED_IN) {
            throw new BusinessRuleException('Biaya hanya dapat dibebankan ke tamu yang sedang check-in.');
        }

        $folio = Folio::where('reservation_id', $reservation->id)->first();
        if (! $folio || ! $folio->isOpen()) {
            throw new BusinessRuleException('Folio tamu tidak tersedia.');
        }

        $taxRate = $this->tax->requireRate(TaxCategory::FOOD_BEVERAGE, config('hms.tax_region'), Carbon::now('Asia/Jakarta'));
        $subtotal = $this->subtotal($order);
        $tax = $this->tax->calculate($subtotal, $taxRate);

        return DB::transaction(function () use ($order, $reservation, $folio, $actor, $taxRate, $subtotal, $tax) {
            $this->folios->post($folio, 'charge', 'restaurant', 'Pesanan restoran '.$order->code, $subtotal, $actor);

            if ((float) $tax > 0) {
                $this->folios->post(
                    $folio,
                    'charge',
                    TaxCategory::FOOD_BEVERAGE,
                    'PBJT Makanan dan/atau Minuman '.$taxRate->rate_percent.'% — '.$order->code,
                    $tax,
                    $actor,
                );
            }

            $order->update([
                'status' => RestaurantOrder::STATUS_CHARGED_TO_ROOM,
                'reservation_id' => $reservation->id,
                'tax_rate_id' => $taxRate->id,
                'tax_amount' => $tax,
                'closed_at' => now(),
            ]);
            $this->releaseTable($order);

            $this->audit->log('restaurant.order_charged_to_room', $order, [
                'subtotal' => $subtotal,
                'pbjt' => $tax,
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

    private function assertOpen(RestaurantOrder $order): void
    {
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
