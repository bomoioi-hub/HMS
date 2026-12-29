<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Folio extends Model
{
    use HasFactory;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $fillable = ['reservation_id', 'status', 'closed_at'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FolioEntry::class)->orderBy('id');
    }

    /**
     * Saldo tagihan dihitung langsung dari entri, dalam bentuk string numerik
     * agar presisi desimal PostgreSQL tidak hilang. Nilai positif berarti tamu masih berutang.
     */
    public function balance(): string
    {
        $value = DB::table('folio_entries')
            ->where('folio_id', $this->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN type IN ('charge', 'refund', 'deposit_refund') THEN amount ELSE -amount END), 0) AS balance")
            ->value('balance');

        return number_format((float) $value, 2, '.', '');
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }
}
