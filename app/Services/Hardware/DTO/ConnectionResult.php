<?php

namespace App\Services\Hardware\DTO;

final readonly class ConnectionResult
{
    public function __construct(
        public bool $online,
        public string $message,
        public bool $isSimulation,
    ) {
    }
}
