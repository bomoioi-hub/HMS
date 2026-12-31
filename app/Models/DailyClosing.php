<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil night audit satu tanggal hotel. Ringkasannya dibekukan saat hari ditutup.
 */
class DailyClosing extends Model
{
    public $timestamps = false;

    protected $fillable = ['business_date', 'summary', 'notes', 'closed_by', 'created_at'];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'summary' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** Tanggal terakhir yang sudah ditutup (Y-m-d), atau null jika belum pernah ada penutupan. */
    public static function lastClosedDate(): ?string
    {
        $date = static::query()->max('business_date');

        return $date === null ? null : substr((string) $date, 0, 10);
    }
}
