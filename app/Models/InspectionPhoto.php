<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto disimpan di disk privat (storage/app/private), tidak pernah di folder publik.
 * Hanya path relatif yang disimpan; akses lewat rute yang dijaga izin.
 */
class InspectionPhoto extends Model
{
    protected $fillable = [
        'room_inspection_id',
        'path',
        'mime_type',
        'size_bytes',
        'uploaded_by',
    ];

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(RoomInspection::class, 'room_inspection_id');
    }
}
