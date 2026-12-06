<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use HasFactory;

    public const VACANT_CLEAN = 'vacant_clean';
    public const OCCUPIED = 'occupied';
    public const RESERVED = 'reserved';
    public const VACANT_DIRTY = 'vacant_dirty';
    public const CLEANING_IN_PROGRESS = 'cleaning_in_progress';
    public const INSPECTED_READY = 'inspected_ready';
    public const OUT_OF_ORDER = 'out_of_order';
    public const OUT_OF_SERVICE = 'out_of_service';

    /**
     * Label Bahasa Indonesia untuk setiap status kamar.
     *
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::VACANT_CLEAN => 'Kosong Bersih',
        self::OCCUPIED => 'Terisi',
        self::RESERVED => 'Dipesan',
        self::VACANT_DIRTY => 'Kosong Kotor',
        self::CLEANING_IN_PROGRESS => 'Sedang Dibersihkan',
        self::INSPECTED_READY => 'Sudah Diinspeksi',
        self::OUT_OF_ORDER => 'Rusak (Out of Order)',
        self::OUT_OF_SERVICE => 'Tidak Dipakai (Out of Service)',
    ];

    /**
     * Warna pada peta kamar, mengikuti palet navy dan abu-abu.
     *
     * @var array<string, string>
     */
    public const STATUS_COLORS = [
        self::VACANT_CLEAN => 'emerald',
        self::OCCUPIED => 'navy',
        self::RESERVED => 'sky',
        self::VACANT_DIRTY => 'amber',
        self::CLEANING_IN_PROGRESS => 'violet',
        self::INSPECTED_READY => 'teal',
        self::OUT_OF_ORDER => 'rose',
        self::OUT_OF_SERVICE => 'slate',
    ];

    /**
     * Transisi status yang diizinkan. Status tidak boleh berpindah melompati alur kebersihan.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::VACANT_CLEAN => [self::OCCUPIED, self::RESERVED, self::VACANT_DIRTY, self::OUT_OF_ORDER, self::OUT_OF_SERVICE],
        self::RESERVED => [self::OCCUPIED, self::VACANT_CLEAN, self::OUT_OF_ORDER],
        self::OCCUPIED => [self::VACANT_DIRTY, self::OUT_OF_ORDER],
        self::VACANT_DIRTY => [self::CLEANING_IN_PROGRESS, self::OUT_OF_ORDER],
        self::CLEANING_IN_PROGRESS => [self::INSPECTED_READY, self::VACANT_DIRTY],
        self::INSPECTED_READY => [self::VACANT_CLEAN, self::CLEANING_IN_PROGRESS],
        self::OUT_OF_ORDER => [self::VACANT_DIRTY, self::VACANT_CLEAN, self::OUT_OF_SERVICE],
        self::OUT_OF_SERVICE => [self::OUT_OF_ORDER, self::VACANT_DIRTY],
    ];

    protected $fillable = [
        'number',
        'floor',
        'room_type_id',
        'bed_configuration',
        'status',
        'facilities',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'floor' => 'integer',
            'facilities' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function canTransitionTo(string $newStatus): bool
    {
        return in_array($newStatus, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
