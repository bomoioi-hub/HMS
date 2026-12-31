<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FolioEntry extends Model
{
    use HasFactory;

    /** Jenis yang menambah tagihan tamu. */
    public const DEBIT_TYPES = ['charge', 'refund', 'deposit_refund'];

    /** Jenis yang mengurangi tagihan tamu. */
    public const CREDIT_TYPES = ['payment', 'deposit', 'credit_note'];

    /** Jenis entri pembalik untuk setiap jenis asal. */
    public const REVERSAL_TYPE = [
        'charge' => 'credit_note',
        'credit_note' => 'charge',
        'payment' => 'refund',
        'refund' => 'payment',
        'deposit' => 'deposit_refund',
        'deposit_refund' => 'deposit',
    ];

    /** Pelunasan folio dengan mengalihkan tagihan ke perusahaan. Hanya dibuat oleh CityLedgerService. */
    public const METHOD_CITY_LEDGER = 'city_ledger';

    public const TYPE_LABELS = [
        'charge' => 'Biaya',
        'payment' => 'Pembayaran',
        'deposit' => 'Deposit',
        'refund' => 'Pengembalian dana',
        'deposit_refund' => 'Pengembalian deposit',
        'credit_note' => 'Nota kredit',
    ];

    protected $fillable = [
        'folio_id',
        'type',
        'category',
        'description',
        'amount',
        'reversal_of_id',
        'payment_method',
        'created_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function isReversal(): bool
    {
        return $this->reversal_of_id !== null;
    }

    public function isReversed(): bool
    {
        return $this->reversal()->exists();
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
