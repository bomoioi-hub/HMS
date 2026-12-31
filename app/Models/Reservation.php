<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Reservation extends Model
{
    use HasFactory;

    public const CONFIRMED = 'confirmed';

    public const CHECKED_IN = 'checked_in';

    public const CHECKED_OUT = 'checked_out';

    public const CANCELLED = 'cancelled';

    public const NO_SHOW = 'no_show';

    /** Status yang menahan kamar (harus konsisten dengan exclusion constraint). */
    public const BLOCKING_STATUSES = [self::CONFIRMED, self::CHECKED_IN];

    public const STATUS_LABELS = [
        self::CONFIRMED => 'Terkonfirmasi',
        self::CHECKED_IN => 'Sudah Check-in',
        self::CHECKED_OUT => 'Sudah Check-out',
        self::CANCELLED => 'Dibatalkan',
        self::NO_SHOW => 'Tidak Datang (No-show)',
    ];

    protected $fillable = [
        'code',
        'guest_id',
        'company_id',
        'room_type_id',
        'room_id',
        'check_in_date',
        'check_out_date',
        'adults',
        'children',
        'status',
        'source',
        'rate_per_night',
        'discount_percent',
        'actual_check_out_date',
        'deposit_amount',
        'group_code',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'check_in_date' => 'date',
            'check_out_date' => 'date',
            'rate_per_night' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'actual_check_out_date' => 'date',
            'deposit_amount' => 'decimal:2',
            'adults' => 'integer',
            'children' => 'integer',
        ];
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function rfidCards(): HasMany
    {
        return $this->hasMany(RfidCard::class);
    }

    /** Malam yang sewanya sudah dibukukan ke folio. */
    public function nightCharges(): HasMany
    {
        return $this->hasMany(RoomNightCharge::class);
    }

    public static function generateCode(): string
    {
        return 'RSV-'.Carbon::now('Asia/Jakarta')->format('Ymd').'-'.Str::upper(Str::random(5));
    }

    /**
     * Jumlah malam menginap. Tanggal check-out tidak dihitung sebagai malam.
     */
    public function nights(): int
    {
        return (int) $this->check_in_date->diffInDays($this->check_out_date);
    }

    public function totalRoomCharge(): string
    {
        // Dibulatkan ke dua desimal. Ekstensi bcmath tidak diasumsikan tersedia di server.
        return number_format(round((float) $this->rate_per_night * $this->nights(), 2), 2, '.', '');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
