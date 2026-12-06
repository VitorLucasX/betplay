<?php

namespace App\Services\Betting;

use App\Services\ApiFootballClient;
use Carbon\CarbonImmutable;

class ApiFootballFixtureLookup implements FixtureLookup
{
    public function __construct(private readonly ApiFootballClient $client) {}

    public function find(int $fixtureId): ?FixtureQuote
    {
        // Aposta e cancelamento não reaproveitam o cache por ID.
        $fixture = $this->client->fixture($fixtureId, false);

        if ($fixture === null) {
            return null;
        }

        return $this->quote($fixture);
    }

    /**
     * @param  array<string, mixed>  $fixture
     */
    private function quote(array $fixture): ?FixtureQuote
    {
        $competition = $fixture['competition'] ?? null;
        $home = $fixture['home'] ?? null;
        $away = $fixture['away'] ?? null;
        $kickoff = $fixture['kickoff'] ?? null;

        if (! is_array($competition) || ! is_array($home) || ! is_array($away) || ! is_string($kickoff)) {
            return null;
        }

        if (! isset($competition['id'], $competition['name'], $home['name'], $away['name'])) {
            return null;
        }

        try {
            $moment = CarbonImmutable::parse($kickoff);
        } catch (\Throwable) {
            return null;
        }

        return new FixtureQuote(
            id: (int) $fixture['id'],
            status: OpenFixture::fromShort((string) ($fixture['short'] ?? '')),
            kickoff: $moment,
            competitionId: (int) $competition['id'],
            competitionName: (string) $competition['name'],
            homeTeam: (string) $home['name'],
            awayTeam: (string) $away['name'],
        );
    }
}
