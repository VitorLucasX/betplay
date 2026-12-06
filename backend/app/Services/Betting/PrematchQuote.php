<?php

namespace App\Services\Betting;

use Carbon\CarbonImmutable;

final readonly class PrematchQuote
{
    public function __construct(
        public int $fixtureId,
        public string $home,
        public string $draw,
        public string $away,
        public int $bookmakerId,
        public string $bookmakerName,
        public string $market,
        public CarbonImmutable $updatedAt,
        public string $origin = 'prematch',
    ) {}

    public function odd(string $selection): ?string
    {
        return match ($selection) {
            'home' => $this->home,
            'draw' => $this->draw,
            'away' => $this->away,
            default => null,
        };
    }

    public function isCurrent(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $now->lessThanOrEqualTo($this->updatedAt->addHours(3));
    }

    /**
     * @return array<string, mixed>
     */
    public function offer(string $selection): array
    {
        return [
            'fixture_id' => $this->fixtureId,
            'selection' => $selection,
            'odd' => $this->odd($selection),
            'bookmaker' => $this->bookmakerName,
            'bookmaker_id' => $this->bookmakerId,
            'market' => $this->market,
            'updated_at' => $this->updatedAt->toIso8601String(),
            'origin' => $this->origin,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'origin' => $this->origin,
            'market' => $this->market,
            'bookmaker' => [
                'id' => $this->bookmakerId,
                'name' => $this->bookmakerName,
            ],
            'updated_at' => $this->updatedAt->toIso8601String(),
            'home' => $this->home,
            'draw' => $this->draw,
            'away' => $this->away,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'fixture_id' => $this->fixtureId,
            'home' => $this->home,
            'draw' => $this->draw,
            'away' => $this->away,
            'bookmaker_id' => $this->bookmakerId,
            'bookmaker_name' => $this->bookmakerName,
            'market' => $this->market,
            'updated_at' => $this->updatedAt->toIso8601String(),
            'origin' => $this->origin,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(array $payload): ?self
    {
        $fixtureId = $payload['fixture_id'] ?? null;
        $bookmakerId = $payload['bookmaker_id'] ?? null;
        $bookmakerName = $payload['bookmaker_name'] ?? null;
        $market = $payload['market'] ?? null;
        $origin = $payload['origin'] ?? null;
        $updatedAt = $payload['updated_at'] ?? null;

        if (! is_numeric($fixtureId) || (int) $fixtureId < 1 || ! is_numeric($bookmakerId)) {
            return null;
        }

        if (! is_string($bookmakerName) || trim($bookmakerName) === '' || ! is_string($market) || trim($market) === '') {
            return null;
        }

        if ($origin !== 'prematch' || ! is_string($updatedAt) || preg_match('/(?:Z|[+-]\d{2}:\d{2})$/', $updatedAt) !== 1) {
            return null;
        }

        try {
            $instant = CarbonImmutable::parse($updatedAt);
        } catch (\Throwable) {
            return null;
        }

        $home = self::usable($payload['home'] ?? null);
        $draw = self::usable($payload['draw'] ?? null);
        $away = self::usable($payload['away'] ?? null);

        if ($home === null || $draw === null || $away === null) {
            return null;
        }

        return new self((int) $fixtureId, $home, $draw, $away, (int) $bookmakerId, $bookmakerName, $market, $instant);
    }

    private static function usable(mixed $odd): ?string
    {
        if (! is_string($odd) || preg_match('/^\d+\.\d{2}$/', $odd) !== 1 || Credits::compare($odd, '1.00') <= 0) {
            return null;
        }

        return $odd;
    }
}
