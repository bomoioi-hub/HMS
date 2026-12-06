<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomIssue extends Model
{
    public const TYPE_MAINTENANCE = 'maintenance';
    public const TYPE_DISCREPANCY = 'discrepancy';
    public const STATUS_OPEN = 'open';
    public const STATUS_RESOLVED = 'resolved';

    /** @var array<string, string> */
    public const TYPE_LABELS = [
        self::TYPE_MAINTENANCE => 'Pemeliharaan',
        self::TYPE_DISCREPANCY => 'Selisih kamar',
    ];

    protected $fillable = [
        'room_id', 'issue_type', 'description', 'status', 'reported_by',
        'resolved_by', 'resolution_note', 'resolved_at',
    ];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
