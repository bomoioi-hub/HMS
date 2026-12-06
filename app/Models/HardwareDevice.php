<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HardwareDevice extends Model
{
    use HasFactory;

    public const MODE_SIMULATION = 'simulation';
    public const MODE_LIVE = 'live';

    public const STATUS_ONLINE = 'online';
    public const STATUS_OFFLINE = 'offline';
    public const STATUS_WARNING = 'warning';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_INTEGRATION_PENDING = 'integration_pending';
    public const STATUS_SIMULATION_MODE = 'simulation_mode';

    public const STATUS_LABELS = [
        self::STATUS_ONLINE => 'Online',
        self::STATUS_OFFLINE => 'Offline',
        self::STATUS_WARNING => 'Peringatan',
        self::STATUS_MAINTENANCE => 'Pemeliharaan',
        self::STATUS_INTEGRATION_PENDING => 'Integrasi Belum Siap',
        self::STATUS_SIMULATION_MODE => 'Mode Simulasi',
    ];

    protected $fillable = [
        'vendor_id',
        'name',
        'category',
        'model',
        'serial_number',
        'ip_address',
        'protocol',
        'location',
        'mode',
        'status',
        'connection_config',
        'last_seen_at',
        'is_active',
    ];

    /**
     * Konfigurasi koneksi berisi data sensitif sehingga dienkripsi.
     */
    protected function casts(): array
    {
        return [
            'connection_config' => 'encrypted:array',
            'last_seen_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(HardwareVendor::class, 'vendor_id');
    }

    public function commands(): HasMany
    {
        return $this->hasMany(HardwareCommand::class, 'device_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(HardwareLog::class, 'device_id');
    }

    public function isSimulation(): bool
    {
        return $this->mode === self::MODE_SIMULATION;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
