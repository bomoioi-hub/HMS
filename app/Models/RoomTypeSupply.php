<?php

namespace App\Models;

use Database\Factories\RoomTypeSupplyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomTypeSupply extends Model
{
    /** @use HasFactory<RoomTypeSupplyFactory> */
    use HasFactory;

    protected $fillable = [
        'room_type_id',
        'inventory_item_id',
        'quantity_per_clean',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity_per_clean' => 'decimal:3'];
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
