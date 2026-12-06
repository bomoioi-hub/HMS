<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HousekeepingTask extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_AWAITING_INSPECTION = 'awaiting_inspection';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** Tugas yang masih membutuhkan tindakan, dijaga unik per kamar oleh indeks basis data. */
    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_IN_PROGRESS, self::STATUS_AWAITING_INSPECTION];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Menunggu dikerjakan',
        self::STATUS_IN_PROGRESS => 'Sedang dikerjakan',
        self::STATUS_AWAITING_INSPECTION => 'Menunggu inspeksi',
        self::STATUS_COMPLETED => 'Selesai',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'room_id',
        'assigned_to',
        'created_by',
        'task_type',
        'status',
        'notes',
        'started_at',
        'cleaned_at',
        'completed_at',
        'supplies_recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'cleaned_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(RoomInspection::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
