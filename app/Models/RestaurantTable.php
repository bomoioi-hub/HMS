<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantTable extends Model
{
    public const AVAILABLE = 'available';
    public const OCCUPIED = 'occupied';

    protected $fillable = ['code', 'name', 'seats', 'status', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'seats' => 'integer'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(RestaurantOrder::class);
    }
}
