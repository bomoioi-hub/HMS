<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'phone', 'department', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Nilai default di memori, agar instance yang baru dibuat juga dianggap aktif
     * sebelum dimuat ulang dari database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Izin dan rute halaman awal setelah login, menurut urutan prioritas.
     *
     * @var array<string, string>
     */
    private const LANDING_ROUTES = [
        'dashboard.view' => 'dashboard',
        'restaurant.kot' => 'kitchen.index',
        'rooms.view' => 'housekeeping.index',
        'accounting.view' => 'accounting.journal',
        'reports.view' => 'revenue.index',
    ];

    /**
     * Beberapa peran tidak memiliki izin dashboard.view, sehingga halaman awal mengikuti izin pengguna.
     */
    public function landingRoute(): string
    {
        foreach (self::LANDING_ROUTES as $permission => $route) {
            if ($this->can($permission)) {
                return $route;
            }
        }

        return 'dashboard';
    }

    /**
     * Akun nonaktif tidak boleh masuk ke sistem.
     */
    public function canLogin(): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
