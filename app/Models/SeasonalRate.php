<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tarif per malam untuk satu tipe kamar pada rentang tanggal tertentu (kedua tanggal termasuk).
 * Malam di luar seluruh periode memakai tarif dasar tipe kamar.
 */
class SeasonalRate extends Model
{
    use HasFactory;

    protected $fillable = [
        'room_type_id',
        'name',
        'start_date',
        'end_date',
        'rate_per_night',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'rate_per_night' => 'decimal:2',
        ];
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
