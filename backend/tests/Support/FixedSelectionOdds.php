<?php

namespace Tests\Support;

use App\Services\Betting\PrematchQuote;
use App\Services\Betting\SelectionOdds;
use Carbon\CarbonImmutable;

final class FixedSelectionOdds implements SelectionOdds
{
    /**
     * @param  array<int, array{home: string, draw: string, away: string}>  $byFixture
     */
    public function __construct(private readonly array $byFixture = []) {}

    public function quote(int $fixtureId, bool $refresh = false): ?PrematchQuote
    {
        $odds = $this->byFixture[$fixtureId] ?? ['home' => '1.50', 'draw' => '1.50', 'away' => '1.50'];

        return new PrematchQuote(
            fixtureId: $fixtureId,
            home: $odds['home'],
            draw: $odds['draw'],
            away: $odds['away'],
            bookmakerId: 1,
            bookmakerName: 'Casa de teste',
            market: 'Match Winner',
            updatedAt: CarbonImmutable::now(),
        );
    }
}
