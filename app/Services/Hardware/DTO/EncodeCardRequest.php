<?php

namespace App\Services\Hardware\DTO;

use DateTimeInterface;

final readonly class EncodeCardRequest
{
    public function __construct(
        public string $idempotencyKey,
        public string $roomNumber,
        public DateTimeInterface $validFrom,
        public DateTimeInterface $validUntil,
        public string $accessProfile,
        /** Hanya dipakai simulasi untuk menguji jalur kegagalan. */
        public bool $simulateFailure = false,
    ) {
    }
}
