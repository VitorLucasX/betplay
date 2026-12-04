<?php

namespace App\Services\Betting;

final class FictionalSelectionOdds implements SelectionOdds
{
    public function price(int $fixtureId, string $selection): string
    {
        return FictionalOdds::price($fixtureId, $selection);
    }
}
