<?php

namespace App\Models;

use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Akun dalam bagan akun. Kode akun dipakai sebagai kunci pemetaan dari transaksi operasional,
 * sehingga kode yang sudah dipakai tidak boleh diganti maknanya.
 */
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    public const CASH = '1101';

    public const BANK = '1102';

    public const GUEST_RECEIVABLE = '1201';

    /** Piutang kepada perusahaan dan agen perjalanan atas tagihan tamu yang dialihkan. */
    public const CITY_LEDGER_RECEIVABLE = '1202';

    public const PBJT_PAYABLE = '2101';

    /** Kewajiban kepada tamu atas deposit yang belum diterapkan ke tagihan atau dikembalikan. */
    public const DEPOSIT_LIABILITY = '2201';

    public const ROOM_REVENUE = '4101';

    public const FOOD_BEVERAGE_REVENUE = '4102';

    public const SERVICE_REVENUE = '4103';

    public const OTHER_REVENUE = '4104';

    public const ACCOUNTS_PAYABLE = '2001';

    public const INVENTORY = '1301';

    public const INVENTORY_EXPENSE = '5101';

    public const INVENTORY_ADJUSTMENT = '5102';

    public const TYPE_ASSET = 'asset';

    public const TYPE_LIABILITY = 'liability';

    public const TYPE_EQUITY = 'equity';

    public const TYPE_REVENUE = 'revenue';

    public const TYPE_EXPENSE = 'expense';

    public const TYPE_LABELS = [
        self::TYPE_ASSET => 'Aset',
        self::TYPE_LIABILITY => 'Kewajiban',
        self::TYPE_EQUITY => 'Ekuitas',
        self::TYPE_REVENUE => 'Pendapatan',
        self::TYPE_EXPENSE => 'Beban',
    ];

    protected $fillable = ['code', 'name', 'type', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * Sisi saldo normal: aset dan beban bertambah di debit, sedangkan kewajiban, ekuitas, dan pendapatan bertambah di kredit.
     */
    public function normalSide(): string
    {
        return in_array($this->type, [self::TYPE_ASSET, self::TYPE_EXPENSE], true) ? 'debit' : 'credit';
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
