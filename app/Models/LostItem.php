<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LostItem extends Model
{
    public const STATUS_STORED = 'stored';
    public const STATUS_RELEASED = 'released';
    public const STATUS_DISPOSED = 'disposed';

    protected $fillable = [
        'room_id', 'description', 'location_note', 'status', 'found_by',
        'claimed_by_name', 'released_by', 'found_at', 'released_at',
    ];

    protected function casts(): array
    {
        return [
            'found_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function finder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'found_by');
    }
}
