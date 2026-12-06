<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfidCardIssuance extends Model
{
    use HasFactory;

    public const PENDING = 'pending';

    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    protected $table = 'rfid_card_issuances';

    protected $fillable = [
        'rfid_card_id',
        'reservation_id',
        'room_id',
        'device_id',
        'action',
        'status',
        'idempotency_key',
        'failure_reason',
        'is_simulation',
        'performed_by',
        'card_reference_encrypted',
    ];

    /**
     * Referensi kartu tidak boleh muncul di serialisasi atau log.
     *
     * @var list<string>
     */
    protected $hidden = ['card_reference_encrypted'];

    protected function casts(): array
    {
        return [
            'is_simulation' => 'boolean',
            'card_reference_encrypted' => 'encrypted',
        ];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(RfidCard::class, 'rfid_card_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(HardwareDevice::class, 'device_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
