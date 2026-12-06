<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfidCard extends Model
{
    use HasFactory;

    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const REVOKED = 'revoked';
    public const EXPIRED = 'expired';
    public const RETURNED = 'returned';
    public const REPLACED = 'replaced';
    public const LOST = 'lost';
    public const DAMAGED = 'damaged';

    public const STATUS_LABELS = [
        self::PENDING => 'Menunggu Verifikasi',
        self::ACTIVE => 'Aktif',
        self::REVOKED => 'Dicabut',
        self::EXPIRED => 'Kedaluwarsa',
        self::RETURNED => 'Dikembalikan',
        self::REPLACED => 'Diganti',
        self::LOST => 'Hilang',
        self::DAMAGED => 'Rusak',
    ];

    protected $fillable = [
        'reference_hash',
        'reference_encrypted',
        'reference_masked',
        'status',
        'reservation_id',
        'room_id',
        'access_profile',
        'valid_from',
        'valid_until',
        'is_simulation',
        'issued_by',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
    ];

    /**
     * Referensi kartu hanya tersedia di level model dan selalu terenkripsi
     * di basis data. Jangan pernah menampilkannya di antarmuka.
     */
    protected $hidden = ['reference_encrypted', 'reference_hash'];

    protected function casts(): array
    {
        return [
            'reference_encrypted' => 'encrypted',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'revoked_at' => 'datetime',
            'is_simulation' => 'boolean',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
