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
 * Pesanan pembelian dengan persetujuan berjenjang. Pesanan di atas ambang nilai memerlukan persetujuan tingkat kedua.
 * Penerimaan barang diteruskan ke InventoryService sebagai pembelian kredit atas pemasok pesanan.
 */
class PurchaseOrderService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * @param  array<int, array{item: InventoryItem, quantity: string, unit_cost?: string|null}>  $lines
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

        $threshold = $this->secondApprovalThresholdCents();
        $hasUnitCost = array_map(fn (array $line) => ! empty($line['unit_cost'] ?? null), $lines);
        if ($threshold !== null && in_array(false, $hasUnitCost, true)) {
            throw new BusinessRuleException('Harga estimasi per barang wajib diisi karena pesanan ini dapat memerlukan persetujuan tingkat kedua.');
        }

        return DB::transaction(function () use ($supplier, $lines, $actor, $note) {
            $estimatedCents = 0;
            $prepared = [];

            foreach ($lines as $line) {
                $quantityMilli = Money::toMilli($line['quantity']);
                if ($quantityMilli <= 0) {
                    throw new BusinessRuleException('Kuantitas pesanan harus lebih besar dari nol.');
                }

                $unitCostCents = empty($line['unit_cost'] ?? null) ? null : Money::toCents($line['unit_cost']);
                if ($unitCostCents !== null) {
                    $estimatedCents += $this->lineCents($quantityMilli, $unitCostCents);
                }

                $prepared[] = [
                    'line' => $line,
                    'quantityMilli' => $quantityMilli,
                    'unitCostCents' => $unitCostCents,
                ];
            }

            $order = PurchaseOrder::create([
                'number' => 'PO-'.now('Asia/Jakarta')->format('Ymd').'-'.Str::upper(Str::random(5)),
                'supplier_id' => $supplier->id,
                'status' => PurchaseOrder::PENDING_APPROVAL,
                'estimated_total' => Money::fromCents($estimatedCents),
                'note' => $this->cleanNote($note),
                'created_by' => $actor->id,
            ]);

            foreach ($prepared as $entry) {
                PurchaseOrderLine::create([
                    'purchase_order_id' => $order->id,
                    'inventory_item_id' => $entry['line']['item']->id,
                    'ordered_quantity' => Money::fromMilli($entry['quantityMilli']),
                    'estimated_unit_cost' => $entry['unitCostCents'] === null ? null : Money::fromCents($entry['unitCostCents']),
                    'received_quantity' => '0.000',
                ]);
            }

            return $order;
        });
    }

    /**
     * Penerimaan barang per baris. Hanya pesanan yang sudah disetujui penuh yang dapat diterima.
     */
    public function receiveLine(PurchaseOrderLine $line, string $quantity, string $totalCost, User $actor, ?string $note = null): StockMovement
    {
        $this->assertCanManage($actor);

        return DB::transaction(function () use ($line, $quantity, $totalCost, $actor, $note) {
            $order = $this->lockOrder($line->purchase_order_id);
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
     * Persetujuan tingkat pertama. Jika estimasi nilai mencapai ambang, pesanan menunggu persetujuan tingkat kedua.
     */
    public function approve(PurchaseOrder $order, User $approver): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $approver) {
            $locked = $this->lockOrder($order->id);

            if ($locked->status === PurchaseOrder::PENDING_APPROVAL) {
                $this->assertCanApprove($approver, 'purchasing.approve');
                $this->assertDifferentApprover($locked, $approver);

                if ($this->requiresSecondApproval($locked)) {
                    $locked->update([
                        'status' => PurchaseOrder::PENDING_SECOND_APPROVAL,
                        'first_approved_by' => $approver->id,
                        'first_approved_at' => now(),
                    ]);

                    return $locked;
                }

                $locked->update(['status' => PurchaseOrder::OPEN, 'approved_by' => $approver->id, 'approved_at' => now()]);

                return $locked;
            }

            if ($locked->status === PurchaseOrder::PENDING_SECOND_APPROVAL) {
                $this->assertCanApprove($approver, 'purchasing.approve_high');
                $this->assertDifferentApprover($locked, $approver);

                if ($locked->first_approved_by === $approver->id) {
                    throw new BusinessRuleException('Persetujuan tingkat kedua harus diberikan oleh orang yang berbeda dari persetujuan tingkat pertama.');
                }

                $locked->update(['status' => PurchaseOrder::OPEN, 'approved_by' => $approver->id, 'approved_at' => now()]);

                return $locked;
            }

            throw new BusinessRuleException('Pesanan ini tidak sedang menunggu persetujuan.');
        });
    }

    /** Penolakan mengikuti tingkat persetujuan yang sedang berjalan, dengan izin yang sesuai. */
    public function reject(PurchaseOrder $order, User $approver, string $reason): PurchaseOrder
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('Alasan penolakan pesanan wajib diisi.');
        }

        return DB::transaction(function () use ($order, $approver, $reason) {
            $locked = $this->lockOrder($order->id);

            $permission = match ($locked->status) {
                PurchaseOrder::PENDING_APPROVAL => 'purchasing.approve',
                PurchaseOrder::PENDING_SECOND_APPROVAL => 'purchasing.approve_high',
                default => throw new BusinessRuleException('Hanya pesanan yang menunggu persetujuan yang dapat ditolak.'),
            };

            $this->assertCanApprove($approver, $permission);
            $this->assertDifferentApprover($locked, $approver);

            if ($locked->first_approved_by === $approver->id) {
                throw new BusinessRuleException('Pemberi persetujuan tingkat pertama tidak dapat menolak pada tingkat kedua.');
            }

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
            $locked = $this->lockOrder($order->id);

            if (! in_array($locked->status, [PurchaseOrder::PENDING_APPROVAL, PurchaseOrder::PENDING_SECOND_APPROVAL, PurchaseOrder::OPEN], true)) {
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

    /** Ambang dalam sen, atau null jika persetujuan tingkat kedua dinonaktifkan. */
    public function secondApprovalThresholdCents(): ?int
    {
        $threshold = config('hms.purchasing.second_approval_threshold');

        return $threshold === null || $threshold === '' ? null : Money::toCents($threshold);
    }

    private function requiresSecondApproval(PurchaseOrder $order): bool
    {
        $threshold = $this->secondApprovalThresholdCents();

        return $threshold !== null && Money::toCents($order->estimated_total) >= $threshold;
    }

    /** Hasil kali jumlah (seperseribu) dan harga per barang (sen), dibulatkan ke sen terdekat dengan bilangan bulat. */
    private function lineCents(int $quantityMilli, int $unitCostCents): int
    {
        return intdiv($quantityMilli * $unitCostCents + 500, 1000);
    }

    private function lockOrder(int $orderId): PurchaseOrder
    {
        return PurchaseOrder::whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    /** Pembuat pesanan tidak boleh menyetujui atau menolak pesanannya sendiri. */
    private function assertDifferentApprover(PurchaseOrder $order, User $approver): void
    {
        if ($order->created_by === $approver->id) {
            throw new BusinessRuleException('Pesanan tidak dapat disetujui atau ditolak oleh pembuatnya sendiri.');
        }
    }

    private function assertCanApprove(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw new BusinessRuleException('Anda tidak berwenang menyetujui pesanan pembelian pada tingkat ini.');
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
