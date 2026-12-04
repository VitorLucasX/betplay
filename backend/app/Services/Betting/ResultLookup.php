<?php

namespace App\Services\Betting;

interface ResultLookup
{
    public function find(int $fixtureId): ?FixtureDecision;
}
