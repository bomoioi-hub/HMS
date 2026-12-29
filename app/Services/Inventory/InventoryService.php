<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\InventoryItem;
use App\Models\JournalEntry;
use App\Models\Room;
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

    /**
     * Pemakaian barang. Jika $room diisi, biaya dicatat untuk kamar tersebut, misalnya linen atau perlengkapan kamar.
     */
    public function issue(InventoryItem $item, string $quantity, User $actor, ?string $note = null, ?Room $room = null): StockMovement
    {
        $this->assertCanManage($actor);

        return $this->postIssue($item, $quantity, $actor, $note, $room);
    }

    /**
     * Pemakaian linen atau perlengkapan oleh staf housekeeping saat membersihkan kamar. Izin
     * inventory.manage tidak diperlukan, sehingga pemanggil wajib memeriksa hak atas tugasnya.
     */
    public function issueForCleaning(InventoryItem $item, string $quantity, User $actor, Room $room, string $note): StockMovement
    {
        return $this->postIssue($item, $quantity, $actor, $note, $room);
    }

    private function postIssue(InventoryItem $item, string $quantity, User $actor, ?string $note, ?Room $room): StockMovement
    {
        $quantityMilli = $this->positiveMilli($quantity);

        return DB::transaction(function () use ($item, $quantityMilli, $note, $actor, $room) {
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
            $costCents = $this->averageCostCents($quantityMilli, $onHandMilli, $valueCents);

            $movement = StockMovement::create([
                'inventory_item_id' => $item->id,
                'room_id' => $room?->id,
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
                    'Pemakaian '.$item->name.' '.Money::fromMilli($quantityMilli).' '.$item->unit.($room ? ' untuk kamar '.$room->number : ''),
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

    /**
     * Mengubah nama, satuan, dan stok minimum. Saldo dan biaya tidak pernah berubah di sini,
     * karena keduanya hanya boleh berubah lewat penerimaan, pemakaian, atau stock opname.
     */
    public function updateItem(InventoryItem $item, string $name, string $unit, ?string $minimumQuantity, User $actor): InventoryItem
    {
        $this->assertCanManage($actor);

        if ($minimumQuantity !== null && Money::toMilli($minimumQuantity) < 0) {
            throw new BusinessRuleException('Stok minimum tidak boleh negatif.');
        }

        $item->update([
            'name' => $name,
            'unit' => $unit,
            'minimum_quantity' => $minimumQuantity,
        ]);

        $this->audit->log('inventory.item_updated', $item, [
            'item' => $item->code,
            'minimum_quantity' => $minimumQuantity,
        ]);

        return $item;
    }

    /**
     * Menonaktifkan atau mengaktifkan kembali barang. Barang nonaktif tidak dapat diterima,
     * dipakai, atau dihitung, tetapi riwayat dan saldonya tetap tersimpan.
     */
    public function setActive(InventoryItem $item, bool $active, User $actor): InventoryItem
    {
        $this->assertCanManage($actor);

        $item->update(['is_active' => $active]);

        $this->audit->log('inventory.item_status_changed', $item, [
            'item' => $item->code,
            'is_active' => $active,
        ]);

        return $item;
    }

    /**
     * Stock opname: menyesuaikan saldo sistem dengan hasil hitung fisik. Selisih kurang dibebankan
     * dengan biaya rata-rata, lalu dijurnal ke Beban Selisih Stock Opname. Selisih lebih dinilai dengan
     * biaya rata-rata saat ini. Jika saldo sebelumnya kosong, biaya satuan wajib diisi.
     * Mengembalikan null jika hasil hitung sama dengan saldo sistem.
     */
    public function count(InventoryItem $item, string $countedQuantity, ?string $unitCost, User $actor, ?string $note = null): ?StockMovement
    {
        $this->assertCanManage($actor);

        $countedMilli = Money::toMilli($countedQuantity);
        if ($countedMilli < 0) {
            throw new BusinessRuleException('Hasil hitung tidak boleh negatif.');
        }

        $unitCostCents = $unitCost === null ? null : Money::toCents($unitCost);
        if ($unitCostCents !== null && $unitCostCents < 0) {
            throw new BusinessRuleException('Biaya satuan tidak boleh negatif.');
        }

        return DB::transaction(function () use ($item, $countedMilli, $unitCostCents, $note, $actor) {
            $item = $this->lockItem($item);

            $onHandMilli = $this->onHandMilli($item);
            $valueCents = $this->valueCents($item);
            $differenceMilli = $countedMilli - $onHandMilli;

            if ($differenceMilli === 0) {
                return null;
            }

            $isLoss = $differenceMilli < 0;
            $quantityMilli = abs($differenceMilli);

            if ($isLoss) {
                $costCents = $this->averageCostCents($quantityMilli, $onHandMilli, $valueCents);
            } elseif ($onHandMilli > 0) {
                $costCents = $this->averageCostCents($quantityMilli, $onHandMilli, $valueCents);
            } elseif ($unitCostCents !== null && $unitCostCents > 0) {
                // Quantity dalam seperseribu satuan, biaya dalam sen per satuan: dibulatkan setengah ke atas.
                $costCents = intdiv($quantityMilli * $unitCostCents + 500, 1000);
            } else {
                throw new BusinessRuleException('Saldo sistem kosong. Isi biaya satuan untuk selisih lebih '.$item->name.'.');
            }

            $movement = StockMovement::create([
                'inventory_item_id' => $item->id,
                'type' => $isLoss ? 'adjustment_out' : 'adjustment_in',
                'quantity' => Money::fromMilli($quantityMilli),
                'amount' => Money::fromCents($costCents),
                'note' => $this->cleanNote($note ?? 'Stock opname'),
                'created_by' => $actor->id,
                'created_at' => Carbon::now(),
            ]);

            $item->update([
                'on_hand' => Money::fromMilli($countedMilli),
                'stock_value' => Money::fromCents($isLoss ? $valueCents - $costCents : $valueCents + $costCents),
            ]);

            if ($costCents > 0) {
                $debitAccount = $isLoss ? Account::INVENTORY_ADJUSTMENT : Account::INVENTORY;
                $creditAccount = $isLoss ? Account::INVENTORY : Account::INVENTORY_ADJUSTMENT;

                $this->journal->record(
                    'Stock opname '.$item->name.' ('.($isLoss ? 'selisih kurang' : 'selisih lebih').' '.Money::fromMilli($quantityMilli).' '.$item->unit.')',
                    [
                        ['account_id' => $this->journal->accountId($debitAccount), 'debit' => Money::fromCents($costCents), 'credit' => '0.00'],
                        ['account_id' => $this->journal->accountId($creditAccount), 'debit' => '0.00', 'credit' => Money::fromCents($costCents)],
                    ],
                    JournalEntry::SOURCE_STOCK_MOVEMENT,
                    $movement->id,
                    $actor,
                );
            }

            $this->audit->log('inventory.counted', $movement, ['item' => $item->code, 'difference' => Money::fromMilli($differenceMilli)]);

            return $movement;
        });
    }

    /** Biaya untuk sejumlah kuantitas (dalam seperseribu satuan) dari saldo bernilai $valueCents, dibulatkan ke sen. */
    private function averageCostCents(int $quantityMilli, int $onHandMilli, int $valueCents): int
    {
        return intdiv($quantityMilli * $valueCents + intdiv($onHandMilli, 2), $onHandMilli);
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
