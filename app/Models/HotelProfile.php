<?php

namespace App\Models;

use Database\Factories\HotelProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Profil hotel yang tampil di layout dan halaman login. Hanya ada satu baris; id-nya
 * tidak dijadikan patokan karena sequence database tidak ikut di-rollback.
 * Logo disimpan sebagai base64 agar tidak bergantung pada symlink penyimpanan publik.
 */
#[Fillable(['name', 'logo_mime', 'logo_base64'])]
#[Hidden(['logo_base64'])]
class HotelProfile extends Model
{
    /** @use HasFactory<HotelProfileFactory> */
    use HasFactory;

    /**
     * Mengambil profil hotel yang pertama, dan membuatnya dari konfigurasi bila belum ada.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate(
            [],
            ['name' => config('hms.hotel_name')],
        );
    }

    public function hasLogo(): bool
    {
        return $this->logo_base64 !== null && $this->logo_mime !== null;
    }
}
