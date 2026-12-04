<?php

namespace App\Services\Betting;

interface FixtureLookup
{
    public function find(int $fixtureId): ?FixtureQuote;
}
