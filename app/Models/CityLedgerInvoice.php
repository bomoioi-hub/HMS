<?php

namespace App\Models;

use App\Services\Accounting\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class CityLedgerInvoice extends Model
{
    protected $fillable = [
        'number', 'company_id', 'reservation_id', 'folio_entry_id', 'amount',
        'invoice_date', 'due_date', 'voided_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'invoice_date' => 'date',
            'due_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CityLedgerPayment::class)->orderBy('id');
    }

    /** @param  Builder<self>  $query */
    public function scopeNotVoided(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public static function generateNumber(): string
    {
        return 'CL-'.Carbon::now('Asia/Jakarta')->format('Ymd').'-'.Str::upper(Str::random(5));
    }

    /** Sisa tagihan dalam sen. Jumlah pembayaran dari withSum dipakai bila sudah dimuat. */
    public function outstandingCents(): int
    {
        if ($this->voided_at !== null) {
            return 0;
        }

        $paid = array_key_exists('payments_sum_amount', $this->attributes)
            ? $this->attributes['payments_sum_amount']
            : $this->payments()->sum('amount');

        return Money::toCents($this->amount) - Money::toCents($paid ?? 0);
    }
}
