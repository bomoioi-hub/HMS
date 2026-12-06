<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guest extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_name',
        'id_type',
        'id_number',
        'phone',
        'email',
        'nationality',
        'address',
        'is_vip',
        'corporate_name',
        'notes',
    ];

    /**
     * Nomor identitas dienkripsi di level aplikasi (APP_KEY), sehingga tidak
     * terbaca dari dump database mentah.
     */
    protected function casts(): array
    {
        return [
            'id_number' => 'encrypted',
            'is_vip' => 'boolean',
        ];
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
