<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Menulis jejak audit untuk setiap operasi penting. Kunci dan rahasia kartu
 * dibuang sebelum disimpan sebagai lapisan pengaman tambahan.
 */
class AuditLogger
{
    /** Kunci yang tidak boleh pernah masuk ke tabel audit. */
    private const FORBIDDEN_KEYS = [
        'password', 'secret', 'api_key', 'token', 'encryption_key',
        'card_uid', 'card_reference', 'raw_card_data',
    ];

    /**
     * @param  array<string, mixed>  $context
     */
    public function log(string $action, ?Model $subject = null, array $context = []): AuditLog
    {
        return AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'context' => $this->sanitize($context),
            'ip_address' => Request::ip(),
            'created_at' => Carbon::now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitize(array $context): array
    {
        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), self::FORBIDDEN_KEYS, true)) {
                Arr::forget($context, $key);
            }
        }

        return $context;
    }
}
