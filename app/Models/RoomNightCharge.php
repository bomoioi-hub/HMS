<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penanda bahwa sewa satu malam sudah dibukukan ke folio. Satu malam hanya dapat dibukukan satu kali.
 * Entri folio kosong untuk tarif nol dan untuk malam yang dibebankan sebelum pembukuan per malam berlaku.
 */
class RoomNightCharge extends Model
{
    public $timestamps = false;

    protected $fillable = ['reservation_id', 'night', 'folio_entry_id', 'created_at'];

    protected function casts(): array
    {
        return [
            'night' => 'date',
            'created_at' => 'datetime',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function folioEntry(): BelongsTo
    {
        return $this->belongsTo(FolioEntry::class);
    }
}
