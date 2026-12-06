<?php

namespace App\Services\Inventory;

use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pemasok dan utang usaha. Utang bertambah saat penerimaan kredit dan berkurang saat pembayaran.
 * Saldo utang dihitung dari transaksi, bukan disimpan, sehingga tidak bisa tidak sinkron dengan riwayat.
 */
class SupplierService
{
    public function __construct(
        private readonly JournalService $journal,
        private readonly AuditLogger $audit,
    ) {}

    public function create(string $code, string $name, User $actor): Supplier
    {
        $this->assertCanManage($actor);

        if (! preg_match('/^[A-Z0-9][A-Z0-9-]{1,19}$/', $code)) {
            throw new BusinessRuleException('Kode pemasok hanya boleh huruf kapital, angka, dan tanda hubung, maksimal 20 karakter.');
        }

        return Supplier::create(['code' => $code, 'name' => $name, 'is_active' => true]);
    }

    /** Utang pemasok dalam sen: pembelian kredit dikurangi pembayaran. */
    public function outstandingCents(Supplier $supplier): int
    {
        $purchases = StockMovement::query()
            ->where('supplier_id', $supplier->id)
            ->where('type', StockMovement::RECEIPT)
            ->whereNull('payment_method')
            ->selectRaw('COALESCE(SUM(amount), 0) AS total')
            ->value('total');

        $paid = SupplierPayment::query()
            ->where('supplier_id', $supplier->id)
            ->selectRaw('COALESCE(SUM(amount), 0) AS total')
            ->value('total');

        return Money::toCents($purchases) - Money::toCents($paid);
    }

    /**
     * Utang seluruh pemasok dalam sen, dihitung dengan dua query berkelompok agar halaman daftar tidak melakukan query per pemasok.
     *
     * @return array<int, int> utang dalam sen, dikunci dengan id pemasok
     */
    public function outstandingCentsByIds(): array
    {
        $purchases = StockMovement::query()
            ->where('type', StockMovement::RECEIPT)
            ->whereNull('payment_method')
            ->whereNotNull('supplier_id')
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, COALESCE(SUM(amount), 0) AS total')
            ->pluck('total', 'supplier_id');

        $paid = SupplierPayment::query()
            ->groupBy('supplier_id')
            ->selectRaw('supplier_id, COALESCE(SUM(amount), 0) AS total')
            ->pluck('total', 'supplier_id');

        $result = [];
        foreach ($purchases->keys()->merge($paid->keys())->unique() as $supplierId) {
            $result[$supplierId] = Money::toCents($purchases->get($supplierId, 0)) - Money::toCents($paid->get($supplierId, 0));
        }

        return $result;
    }

    public function outstanding(Supplier $supplier): string
    {
        return Money::fromCents($this->outstandingCents($supplier));
    }

    public function pay(Supplier $supplier, string $amount, string $paymentMethod, User $actor, ?string $note = null): SupplierPayment
    {
        // Pembayaran utang dipisahkan dari pencatatan barang: gudang mencatat penerimaan, bagian keuangan membayar.
        if (! $actor->can('suppliers.pay')) {
            throw new BusinessRuleException('Anda tidak berwenang membayar utang kepada pemasok.');
        }

        $cents = Money::toCents($amount);
        if ($cents <= 0) {
            throw new BusinessRuleException('Nominal pembayaran harus lebih besar dari nol.');
        }

        $cashAccount = match ($paymentMethod) {
            'cash' => Account::CASH,
            'card', 'transfer', 'qris' => Account::BANK,
            default => throw new BusinessRuleException('Metode pembayaran tidak dikenal.'),
        };

        return DB::transaction(function () use ($supplier, $cents, $paymentMethod, $cashAccount, $note, $actor) {
            // Kunci baris pemasok agar pembelian kredit dan pembayaran paralel tidak melampaui utang.
            $supplier = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();

            $outstanding = $this->outstandingCents($supplier);
            if ($cents > $outstanding) {
                throw new BusinessRuleException(
                    'Pembayaran melebihi utang kepada '.$supplier->name.'. Utang saat ini Rp '.Money::display(Money::fromCents($outstanding)).'.'
                );
            }

            $payment = SupplierPayment::create([
                'supplier_id' => $supplier->id,
                'amount' => Money::fromCents($cents),
                'payment_method' => $paymentMethod,
                'note' => filled($note) ? mb_substr(trim($note), 0, 255) : null,
                'created_by' => $actor->id,
                'created_at' => Carbon::now(),
            ]);

            $this->journal->record(
                'Pembayaran utang kepada '.$supplier->name,
                [
                    ['account_id' => $this->journal->accountId(Account::ACCOUNTS_PAYABLE), 'debit' => Money::fromCents($cents), 'credit' => '0.00'],
                    ['account_id' => $this->journal->accountId($cashAccount), 'debit' => '0.00', 'credit' => Money::fromCents($cents)],
                ],
                JournalEntry::SOURCE_SUPPLIER_PAYMENT,
                $payment->id,
                $actor,
            );

            $this->audit->log('supplier.paid', $payment, ['supplier' => $supplier->code, 'amount' => $payment->amount]);

            return $payment;
        });
    }

    private function assertCanManage(User $actor): void
    {
        if (! $actor->can('inventory.manage')) {
            throw new BusinessRuleException('Anda tidak berwenang mengelola pemasok dan pembayaran utang.');
        }
    }
}
