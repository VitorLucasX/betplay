<?php

namespace App\Services\Betting;

use Carbon\CarbonImmutable;

final readonly class FixtureDecision
{
    public function __construct(
        public int $fixtureId,
        public string $short,
        public string $action,
        public ?int $home,
        public ?int $away,
        public ?int $halftimeHome,
        public ?int $halftimeAway,
        public ?CarbonImmutable $updatedAt,
    ) {}

    public function label(): string
    {
        if ($this->action === 'void') {
            return 'status='.$this->short;
        }

        $label = $this->home.'-'.$this->away;

        if ($this->halftimeHome !== null && $this->halftimeAway !== null) {
            $label .= ';ht='.$this->halftimeHome.'-'.$this->halftimeAway;
        }

        $label .= ';status='.$this->short;

        if ($this->updatedAt !== null) {
            $label .= ';updated='.$this->updatedAt->toIso8601String();
        }

        return $label;
    }

    public function retryAfterSeconds(): int
    {
        return match ($this->short) {
            'PST' => 600,
            'SUSP', 'INT' => 300,
            'NS', 'TBD' => 300,
            'HT', 'BT' => 180,
            default => 120,
        };
    }
}
