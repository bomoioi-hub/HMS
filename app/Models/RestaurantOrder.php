<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantOrder extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_PAID = 'paid';

    public const STATUS_CHARGED_TO_ROOM = 'charged_to_room';

    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_METHODS = ['cash', 'card', 'transfer', 'qris'];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'Terbuka',
        self::STATUS_PAID => 'Lunas',
        self::STATUS_CHARGED_TO_ROOM => 'Dibebankan ke kamar',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'code', 'restaurant_table_id', 'guest_name', 'reservation_id', 'status',
        'payment_method', 'created_by', 'closed_at', 'service_amount', 'tax_amount', 'tax_rate_id', 'service_tax_rate_id',
    ];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'restaurant_table_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RestaurantOrderItem::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(KotTicket::class);
    }
}
