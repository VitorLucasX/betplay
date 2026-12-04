<?php

namespace App\Services\Betting;

interface SelectionOdds
{
    public function price(int $fixtureId, string $selection): string;
}
