<?php

namespace App\Services\Hardware\DTO;

final readonly class RevokeCardResult
{
    public function __construct(
        public bool $success,
        public string $message,
        public bool $isSimulation,
    ) {
    }
}
