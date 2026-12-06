<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pesanan pembelian kepada pemasok. Penerimaan barang tetap dicatat sebagai pergerakan persediaan dan utang pemasok.
 */
class PurchaseOrder extends Model
{
    public const PENDING_APPROVAL = 'pending_approval';

    public const OPEN = 'open';

    public const RECEIVED = 'received';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::PENDING_APPROVAL => 'Menunggu persetujuan',
        self::OPEN => 'Disetujui, terbuka',
        self::RECEIVED => 'Diterima',
        self::REJECTED => 'Ditolak',
        self::CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = ['number', 'supplier_id', 'status', 'note', 'created_by', 'approved_by', 'approved_at', 'decision_note'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
