<?php

namespace App\Models;

use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu kejadian keuangan yang sudah diposting. Jurnal tidak pernah diubah atau dihapus;
 * koreksi dilakukan dengan jurnal pembalik yang merujuk jurnal asal.
 */
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use HasFactory;

    public const SOURCE_FOLIO_ENTRY = 'folio_entry';

    public const SOURCE_RESTAURANT_ORDER = 'restaurant_order';

    public const SOURCE_STOCK_MOVEMENT = 'stock_movement';

    public const SOURCE_SUPPLIER_PAYMENT = 'supplier_payment';

    public const SOURCE_DEPOSIT_SETTLEMENT = 'deposit_settlement';

    public const SOURCE_DEPOSIT_RECLASS = 'deposit_reclass';

    public const SOURCE_CITY_LEDGER_PAYMENT = 'city_ledger_payment';

    protected $fillable = [
        'entry_date',
        'description',
        'source_type',
        'source_id',
        'reversal_of_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
