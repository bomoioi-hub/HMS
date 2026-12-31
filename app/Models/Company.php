<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perusahaan, agen perjalanan, atau instansi yang tagihan tamunya dapat dialihkan ke city ledger.
 * Piutangnya dihitung dari tagihan dikurangi pembayaran, bukan disimpan.
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    public const TYPE_LABELS = [
        'corporate' => 'Perusahaan',
        'travel_agent' => 'Agen perjalanan',
        'ota' => 'OTA',
        'government' => 'Instansi pemerintah',
    ];

    protected $fillable = [
        'code', 'name', 'type', 'contact_name', 'phone', 'email', 'billing_address',
        'credit_limit', 'payment_terms_days', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CityLedgerInvoice::class);
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
