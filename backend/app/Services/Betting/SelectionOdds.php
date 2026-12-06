<?php

namespace App\Services\Betting;

interface SelectionOdds
{
    public function quote(int $fixtureId, bool $refresh = false): ?PrematchQuote;
}
