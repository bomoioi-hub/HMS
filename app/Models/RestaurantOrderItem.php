<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantOrderItem extends Model
{
    public const PENDING = 'pending';
    public const SENT = 'sent';
    public const READY = 'ready';
    public const SERVED = 'served';
    public const CANCELLED = 'cancelled';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::PENDING => 'Belum dikirim',
        self::SENT => 'Diproses dapur',
        self::READY => 'Siap saji',
        self::SERVED => 'Disajikan',
        self::CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'restaurant_order_id', 'menu_item_id', 'kot_ticket_id', 'item_name', 'unit_price',
        'quantity', 'line_total', 'station', 'kitchen_status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
