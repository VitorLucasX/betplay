<?php

namespace Tests\Support;

use App\Services\Betting\FixtureDecision;
use App\Services\Betting\OfficialFixture;
use App\Services\Betting\ResultLookup;
use Throwable;

final class MapResultLookup implements ResultLookup
{
    public int $calls = 0;

    /** @var list<int> */
    public array $called = [];

    /** @var array<int, array<string, mixed>|Throwable|null> */
    public array $fixtures = [];

    public function find(int $fixtureId): ?FixtureDecision
    {
        $this->calls++;
        $this->called[] = $fixtureId;
        $fixture = $this->fixtures[$fixtureId] ?? null;

        if ($fixture instanceof Throwable) {
            throw $fixture;
        }

        if ($fixture === null) {
            return null;
        }

        $fixture['id'] = $fixtureId;

        return OfficialFixture::decide($fixture);
    }
}
