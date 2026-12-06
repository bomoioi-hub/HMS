<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HardwareCommand extends Model
{
    use HasFactory;

    public const PENDING = 'pending';
    public const SUCCESS = 'success';
    public const FAILED = 'failed';

    protected $fillable = [
        'device_id',
        'idempotency_key',
        'command_type',
        'payload',
        'status',
        'is_simulation',
        'result_message',
        'requested_by',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'is_simulation' => 'boolean',
            'executed_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(HardwareDevice::class, 'device_id');
    }
}
