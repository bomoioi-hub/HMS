<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HardwareLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['device_id', 'level', 'message', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(HardwareDevice::class, 'device_id');
    }
}
