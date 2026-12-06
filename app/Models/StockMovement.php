<?php

namespace App\Models;

use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    public const RECEIPT = 'receipt';

    public const ISSUE = 'issue';

    public const TYPE_LABELS = [
        self::RECEIPT => 'Penerimaan',
        self::ISSUE => 'Pemakaian',
        'adjustment_in' => 'Koreksi masuk (opname)',
        'adjustment_out' => 'Koreksi keluar (opname)',
    ];

    public $timestamps = false;

    protected $fillable = [
        'inventory_item_id',
        'supplier_id',
        'room_id',
        'type',
        'quantity',
        'amount',
        'payment_method',
        'note',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
