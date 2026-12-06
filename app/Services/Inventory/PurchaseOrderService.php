<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessRuleException;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pesanan pembelian. Penerimaan barang diteruskan ke InventoryService sebagai pembelian kredit atas pemasok pesanan,
 * sehingga jurnal dan utang pemasok tetap dicatat di satu tempat.
 */
class PurchaseOrderService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<int, array{item: InventoryItem, quantity: string}>  $lines
     */
    public function create(Supplier $supplier, array $lines, User $actor, ?string $note = null): PurchaseOrder
    {
        $this->assertCanManage($actor);

        if (! $supplier->is_active) {
            throw new BusinessRuleException('Pemasok tidak aktif dan tidak dapat menerima pesanan baru.');
        }

        if ($lines === []) {
            throw new BusinessRuleException('Pesanan pembelian harus memiliki minimal satu barang.');
        }

        $itemIds = array_map(fn (array $line) => $line['item']->id, $lines);
        if (count($itemIds) !== count(array_unique($itemIds))) {
            throw new BusinessRuleException('Barang yang sama tidak boleh muncul dua kali dalam satu pesanan.');
        }

        return DB::transaction(function () use ($supplier, $lines, $actor, $note) {
            $order = PurchaseOrder::create([
                'number' => 'PO-'.now('Asia/Jakarta')->format('Ymd').'-'.Str::upper(Str::random(5)),
                'supplier_id' => $supplier->id,
                'status' => PurchaseOrder::PENDING_APPROVAL,
                'note' => $this->cleanNote($note),
                'created_by' => $actor->id,
            ]);

            foreach ($lines as $line) {
                $milli = Money::toMilli($line['quantity']);
                if ($milli <= 0) {
                    throw new BusinessRuleException('Kuantitas pesanan harus lebih besar dari nol.');
                }

                PurchaseOrderLine::create([
                    'purchase_order_id' => $order->id,
                    'inventory_item_id' => $line['item']->id,
                    'ordered_quantity' => Money::fromMilli($milli),
                    'received_quantity' => '0.000',
                ]);
            }

            return $order;
        });
    }

    /**
     * Menerima sebagian atau seluruh sisa pesanan untuk satu baris. Total biaya dicatat sebagai utang pemasok pesanan.
     */
    public function receiveLine(PurchaseOrderLine $line, string $quantity, string $totalCost, User $actor, ?string $note = null): StockMovement
    {
        $this->assertCanManage($actor);

        return DB::transaction(function () use ($line, $quantity, $totalCost, $actor, $note) {
            $order = PurchaseOrder::whereKey($line->purchase_order_id)->lockForUpdate()->firstOrFail();
            $lockedLine = PurchaseOrderLine::whereKey($line->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== PurchaseOrder::OPEN) {
                throw new BusinessRuleException('Hanya pesanan yang sudah disetujui dan masih terbuka yang dapat diterima.');
            }

            $quantityMilli = Money::toMilli($quantity);
            if ($quantityMilli <= 0) {
                throw new BusinessRuleException('Kuantitas penerimaan harus lebih besar dari nol.');
            }

            $remainingMilli = Money::toMilli($lockedLine->ordered_quantity) - Money::toMilli($lockedLine->received_quantity);
            if ($quantityMilli > $remainingMilli) {
                throw new BusinessRuleException('Jumlah melebihi sisa pesanan: '.Money::fromMilli($remainingMilli).'.');
            }

            $movement = $this->inventory->receive(
                $lockedLine->item,
                $quantity,
                $totalCost,
                null,
                $actor,
                'Penerimaan '.$order->number.($note ? ' - '.$note : ''),
                $order->supplier,
            );

            $lockedLine->update([
                'received_quantity' => Money::fromMilli(Money::toMilli($lockedLine->received_quantity) + $quantityMilli),
            ]);

            if ($this->isFullyReceived($order)) {
                $order->update(['status' => PurchaseOrder::RECEIVED]);
            }

            return $movement;
        });
    }

    /**
     * Pemberi persetujuan tidak boleh menyetujui pesanannya sendiri, meskipun memiliki izin purchasing.approve.
     */
    public function approve(PurchaseOrder $order, User $approver): PurchaseOrder
    {
        $this->assertCanApprove($approver);

        return DB::transaction(function () use ($order, $approver) {
            $locked = $this->lockOrder($order);
            $this->assertPendingDecision($locked, $approver);

            $locked->update([
                'status' => PurchaseOrder::OPEN,
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            return $locked;
        });
    }

    public function reject(PurchaseOrder $order, User $approver, string $reason): PurchaseOrder
    {
        $this->assertCanApprove($approver);

        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('Alasan penolakan pesanan wajib diisi.');
        }

        return DB::transaction(function () use ($order, $approver, $reason) {
            $locked = $this->lockOrder($order);
            $this->assertPendingDecision($locked, $approver);

            $locked->update([
                'status' => PurchaseOrder::REJECTED,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'decision_note' => mb_substr($reason, 0, 255),
            ]);

            return $locked;
        });
    }

    /** Pesanan dapat dibatalkan selama belum diterima, baik saat menunggu persetujuan maupun saat sudah terbuka. */
    public function cancel(PurchaseOrder $order, User $actor): PurchaseOrder
    {
        $this->assertCanManage($actor);

        return DB::transaction(function () use ($order) {
            $locked = $this->lockOrder($order);

            if (! in_array($locked->status, [PurchaseOrder::PENDING_APPROVAL, PurchaseOrder::OPEN], true)) {
                throw new BusinessRuleException('Hanya pesanan yang menunggu persetujuan atau masih terbuka yang dapat dibatalkan.');
            }

            $hasReceipt = $locked->lines()->get()->contains(
                fn (PurchaseOrderLine $line) => Money::toMilli($line->received_quantity) > 0,
            );
            if ($hasReceipt) {
                throw new BusinessRuleException('Pesanan yang sudah memiliki penerimaan barang tidak dapat dibatalkan.');
            }

            $locked->update(['status' => PurchaseOrder::CANCELLED]);

            return $locked;
        });
    }

    private function lockOrder(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function assertPendingDecision(PurchaseOrder $order, User $approver): void
    {
        if ($order->status !== PurchaseOrder::PENDING_APPROVAL) {
            throw new BusinessRuleException('Hanya pesanan yang menunggu persetujuan yang dapat diputuskan.');
        }

        if ($order->created_by === $approver->id) {
            throw new BusinessRuleException('Pesanan tidak dapat disetujui atau ditolak oleh pembuatnya sendiri.');
        }
    }

    private function assertCanApprove(User $actor): void
    {
        if (! $actor->can('purchasing.approve')) {
            throw new BusinessRuleException('Anda tidak berwenang menyetujui pesanan pembelian.');
        }
    }

    private function isFullyReceived(PurchaseOrder $order): bool
    {
        return $order->lines()->get()->every(
            fn (PurchaseOrderLine $line) => Money::toMilli($line->received_quantity) >= Money::toMilli($line->ordered_quantity),
        );
    }

    private function cleanNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }

    private function assertCanManage(User $actor): void
    {
        if (! $actor->can('inventory.manage')) {
            throw new BusinessRuleException('Anda tidak berwenang mengelola pesanan pembelian.');
        }
    }
}
