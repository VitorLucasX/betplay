<?php

namespace App\Services\Betting;

use App\Services\ApiFootballClient;

class ApiFootballResultLookup implements ResultLookup
{
    public function __construct(private readonly ApiFootballClient $client) {}

    public function find(int $fixtureId): ?FixtureDecision
    {
        $fixture = $this->client->fixture($fixtureId);

        if ($fixture === null) {
            return null;
        }

        return OfficialFixture::decide($fixture);
    }
}
