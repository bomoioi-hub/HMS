<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kitchen Order Ticket: satu lembar pesanan yang dikirim ke satu stasiun (dapur atau bar). */
class KotTicket extends Model
{
    protected $fillable = ['restaurant_order_id', 'station', 'sequence_no', 'sent_by', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RestaurantOrderItem::class, 'kot_ticket_id');
    }
}
