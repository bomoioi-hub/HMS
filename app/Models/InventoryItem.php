<?php

namespace App\Models;

use Database\Factories\InventoryItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barang persediaan dengan saldo kuantitas dan nilai. Biaya pakai dihitung dengan biaya rata-rata bergerak.
 */
class InventoryItem extends Model
{
    /** @use HasFactory<InventoryItemFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'unit', 'on_hand', 'stock_value', 'is_active'];

    protected function casts(): array
    {
        return [
            'on_hand' => 'decimal:3',
            'stock_value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderByDesc('id');
    }

    /** Biaya rata-rata per satuan, dibulatkan ke sen. Nol jika saldo kosong. */
    public function averageCost(): string
    {
        $quantity = (float) $this->on_hand;

        if ($quantity <= 0) {
            return '0.00';
        }

        return number_format(round((float) $this->stock_value / $quantity, 2), 2, '.', '');
    }
}
