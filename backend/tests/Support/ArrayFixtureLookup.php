<?php

namespace Tests\Support;

use App\Services\Betting\FixtureLookup;
use App\Services\Betting\FixtureQuote;

final class ArrayFixtureLookup implements FixtureLookup
{
    private ?\Throwable $error = null;

    /** @param array<int, FixtureQuote> $fixtures */
    public function __construct(private array $fixtures) {}

    public function find(int $fixtureId): ?FixtureQuote
    {
        if ($this->error !== null) {
            throw $this->error;
        }

        return $this->fixtures[$fixtureId] ?? null;
    }

    public function throwOnFind(\Throwable $error): void
    {
        $this->error = $error;
    }

    /** @param array<int, FixtureQuote> $fixtures */
    public function replace(array $fixtures): void
    {
        $this->fixtures = $fixtures;
    }
}
