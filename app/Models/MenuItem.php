<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    public const STATION_KITCHEN = 'kitchen';
    public const STATION_BAR = 'bar';

    /** @var array<string, string> */
    public const STATION_LABELS = [
        self::STATION_KITCHEN => 'Dapur',
        self::STATION_BAR => 'Bar',
    ];

    protected $fillable = ['category_id', 'code', 'name', 'price', 'station', 'is_available', 'is_active'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_available' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'category_id');
    }
}
