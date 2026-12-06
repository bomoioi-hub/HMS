<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori PBJT beserta rentang tarif yang diizinkan undang-undang. Rentang ini adalah batas
 * hukum, sedangkan tarif yang dipakai ditetapkan per wilayah lewat peraturan daerah.
 */
class TaxCategory extends Model
{
    public const HOTEL = 'pbjt_perhotelan';

    public const FOOD_BEVERAGE = 'pbjt_makanan_minuman';

    public const ENTERTAINMENT = 'pbjt_kesenian_hiburan';

    public const ENTERTAINMENT_SPECIAL = 'pbjt_hiburan_khusus';

    public const SERVICE_CHARGE = 'service_charge';

    protected $fillable = ['code', 'name', 'band_min_percent', 'band_max_percent', 'legal_basis'];

    protected function casts(): array
    {
        return [
            'band_min_percent' => 'decimal:2',
            'band_max_percent' => 'decimal:2',
        ];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(TaxRate::class);
    }
}
