<?php

namespace App\Services\Betting;

use Carbon\CarbonImmutable;

final readonly class FixtureQuote
{
    public function __construct(
        public int $id,
        public string $status,
        public CarbonImmutable $kickoff,
        public int $competitionId,
        public string $competitionName,
        public string $homeTeam,
        public string $awayTeam,
    ) {}
}
