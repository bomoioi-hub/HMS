<?php

namespace App\Services\Hardware\DTO;

final readonly class EncodeCardResult
{
    public function __construct(
        public bool $success,
        public ?string $cardReference,
        public string $message,
        public bool $isSimulation,
    ) {
    }
}
