<?php

namespace App\Models;

use Database\Factories\PurchaseOrderLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris pesanan pembelian untuk satu barang persediaan. Jumlah yang diterima tidak boleh melebihi jumlah yang dipesan.
 */
class PurchaseOrderLine extends Model
{
    /** @use HasFactory<PurchaseOrderLineFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['purchase_order_id', 'inventory_item_id', 'ordered_quantity', 'estimated_unit_cost', 'received_quantity'];

    protected function casts(): array
    {
        return [
            'ordered_quantity' => 'decimal:3',
            'estimated_unit_cost' => 'decimal:2',
            'received_quantity' => 'decimal:3',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
