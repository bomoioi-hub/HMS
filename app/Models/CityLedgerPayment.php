<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CityLedgerPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['city_ledger_invoice_id', 'amount', 'payment_method', 'reference', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CityLedgerInvoice::class, 'city_ledger_invoice_id');
    }
}
