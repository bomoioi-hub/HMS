<?php

namespace App\Services\Hardware\DTO;

final readonly class RevokeCardRequest
{
    public function __construct(
        public string $idempotencyKey,
        public string $cardReference,
        public string $roomNumber,
    ) {
    }
}
