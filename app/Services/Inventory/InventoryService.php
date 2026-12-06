<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penerimaan dan pemakaian persediaan dengan biaya rata-rata bergerak. Setiap pergerakan
 * dijurnal: penerimaan mendebit persediaan, pemakaian mendebit beban dan mengkredit persediaan.
 *
 * Pembulatan biaya pemakaian dilakukan dalam bilangan bulat (sen dan seperseribu satuan),
 * sehingga nilai persediaan selalu cocok dengan jurnal hingga sen terakhir.
 */
class InventoryService
{
    public function __construct(
        private readonly JournalService $journal,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Penerimaan tunai atau nontunai dengan $paymentMethod terisi. Pembelian kredit mengosongkan
     * $paymentMethod dan wajib menyebutkan pemasok, sehingga tercatat sebagai utang usaha.
     */
    public function receive(
        InventoryItem $item,
        string $quantity,
        string $totalCost,
        ?string $paymentMethod,
        User $actor,
        ?string $note = null,
        ?Supplier $supplier = null,
    ): StockMovement {
        $this->assertCanManage($actor);

        $quantityMilli = $this->positiveMilli($quantity);
        $costCents = Money::toCents($totalCost);
        if ($costCents <= 0) {
            throw new BusinessRuleException('Total biaya penerimaan harus lebih besar dari nol.');
        }

        if ($paymentMethod === null && $supplier === null) {
            throw new BusinessRuleException('Pembelian kredit wajib memilih pemasok.');
        }

        if ($paymentMethod !== null && $supplier !== null) {
            throw new BusinessRuleException('Pemasok hanya dicatat untuk pembelian kredit. Pembelian tunai tidak memerlukan pemasok.');
        }

        $creditAccount = match ($paymentMethod) {
            'cash' => Account::CASH,
            'card', 'transfer', 'qris' => Account::BANK,
            null => Account::ACCOUNTS_PAYABLE,
            default => throw new BusinessRuleException('Metode pembayaran penerimaan tidak dikenal.'),
        };

        return DB::transaction(function () use ($item, $quantityMilli, $costCents, $paymentMethod, $creditAccount, $note, $supplier, $actor) {
            $item = $this->lockItem($item);

            if ($supplier !== null) {
                // Mengunci pemasok agar penerimaan kredit dan pembayaran paralel tidak saling melewati batas utang.
                $supplier = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
                if (! $supplier->is_active) {
                    throw new BusinessRuleException('Pemasok '.$supplier->name.' tidak aktif.');
                }
            }

            $movement = StockMovement::create([
                'inventory_item_id' => $item->id,
                'supplier_id' => $supplier?->id,
                'type' => StockMovement::RECEIPT,
                'quantity' => Money::fromMilli($quantityMilli),
                'amount' => Money::fromCents($costCents),
                'payment_method' => $paymentMethod,
                'note' => $this->cleanNote($note),
                'created_by' => $actor->id,
                'created_at' => Carbon::now(),
            ]);

            $item->update([
                'on_hand' => Money::fromMilli($this->onHandMilli($item) + $quantityMilli),
                'stock_value' => Money::fromCents($this->valueCents($item) + $costCents),
            ]);

            $this->journal->record(
                'Penerimaan '.$item->name.' '.Money::fromMilli($quantityMilli).' '.$item->unit.($supplier ? ' dari '.$supplier->name : ''),
                [
                    ['account_id' => $this->journal->accountId(Account::INVENTORY), 'debit' => Money::fromCents($costCents), 'credit' => '0.00'],
                    ['account_id' => $this->journal->accountId($creditAccount), 'debit' => '0.00', 'credit' => Money::fromCents($costCents)],
                ],
                JournalEntry::SOURCE_STOCK_MOVEMENT,
                $movement->id,
                $actor,
            );

            $this->audit->log('inventory.received', $movement, ['item' => $item->code, 'amount' => $movement->amount]);

            return $movement;
        });
    }

    public function issue(InventoryItem $item, string $quantity, User $actor, ?string $note = null): StockMovement
    {
        $this->assertCanManage($actor);

        $quantityMilli = $this->positiveMilli($quantity);

        return DB::transaction(function () use ($item, $quantityMilli, $note, $actor) {
            $item = $this->lockItem($item);

            $onHandMilli = $this->onHandMilli($item);
            if ($quantityMilli > $onHandMilli) {
                throw new BusinessRuleException(
                    'Stok '.$item->name.' tidak cukup. Tersedia '.Money::fromMilli($onHandMilli).' '.$item->unit.'.'
                );
            }

            $valueCents = $this->valueCents($item);
            // Biaya pemakaian = kuantitas × nilai / saldo, dibulatkan ke sen. Pemakaian seluruh saldo
            // otomatis mengeluarkan seluruh nilai, sehingga tidak ada sisa pembulatan.
            $costCents = intdiv($quantityMilli * $valueCents + intdiv($onHandMilli, 2), $onHandMilli);

            $movement = StockMovement::create([
                'inventory_item_id' => $item->id,
                'type' => StockMovement::ISSUE,
                'quantity' => Money::fromMilli($quantityMilli),
                'amount' => Money::fromCents($costCents),
                'note' => $this->cleanNote($note),
                'created_by' => $actor->id,
                'created_at' => Carbon::now(),
            ]);

            $item->update([
                'on_hand' => Money::fromMilli($onHandMilli - $quantityMilli),
                'stock_value' => Money::fromCents($valueCents - $costCents),
            ]);

            if ($costCents > 0) {
                $this->journal->record(
                    'Pemakaian '.$item->name.' '.Money::fromMilli($quantityMilli).' '.$item->unit,
                    [
                        ['account_id' => $this->journal->accountId(Account::INVENTORY_EXPENSE), 'debit' => Money::fromCents($costCents), 'credit' => '0.00'],
                        ['account_id' => $this->journal->accountId(Account::INVENTORY), 'debit' => '0.00', 'credit' => Money::fromCents($costCents)],
                    ],
                    JournalEntry::SOURCE_STOCK_MOVEMENT,
                    $movement->id,
                    $actor,
                );
            }

            $this->audit->log('inventory.issued', $movement, ['item' => $item->code, 'amount' => $movement->amount]);

            return $movement;
        });
    }

    /** Membuat barang baru dengan saldo nol. Saldo hanya berubah lewat penerimaan dan pemakaian. */
    public function createItem(string $code, string $name, string $unit, User $actor): InventoryItem
    {
        $this->assertCanManage($actor);

        if (! preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/', $code)) {
            throw new BusinessRuleException('Kode barang hanya boleh huruf kapital, angka, dan tanda hubung, maksimal 20 karakter.');
        }

        return InventoryItem::create([
            'code' => $code,
            'name' => $name,
            'unit' => $unit,
            'on_hand' => '0.000',
            'stock_value' => '0.00',
            'is_active' => true,
        ]);
    }

    private function lockItem(InventoryItem $item): InventoryItem
    {
        $locked = InventoryItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

        if (! $locked->is_active) {
            throw new BusinessRuleException('Barang '.$locked->name.' tidak aktif.');
        }

        return $locked;
    }

    private function onHandMilli(InventoryItem $item): int
    {
        return Money::toMilli($item->on_hand);
    }

    private function valueCents(InventoryItem $item): int
    {
        return Money::toCents($item->stock_value);
    }

    private function positiveMilli(string $quantity): int
    {
        $milli = Money::toMilli($quantity);
        if ($milli <= 0) {
            throw new BusinessRuleException('Kuantitas harus lebih besar dari nol.');
        }

        return $milli;
    }

    private function cleanNote(?string $note): ?string
    {
        return filled($note) ? mb_substr(trim($note), 0, 255) : null;
    }

    private function assertCanManage(User $actor): void
    {
        if (! $actor->can('inventory.manage')) {
            throw new BusinessRuleException('Anda tidak berwenang mencatat pergerakan persediaan.');
        }
    }
}
