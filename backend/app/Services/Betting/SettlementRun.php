<?php

namespace App\Services\Betting;

final readonly class SettlementRun
{
    public function __construct(
        public int $consulted,
        public int $settled,
        public int $failures,
    ) {}
}
