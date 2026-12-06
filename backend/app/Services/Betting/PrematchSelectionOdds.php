<?php

namespace App\Services\Betting;

use App\Services\ApiFootballClient;
use App\Services\ApiFootballException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

final class PrematchSelectionOdds implements SelectionOdds
{
    private const MARKET_NAMES = ['match winner', 'fulltime result', '1x2'];

    private const MAPPING_PAGES = 3;

    private const MAPPING_PAGE_SIZE = 100;

    private const ODDS_PAGES = 2;

    private const ODDS_PAGE_SIZE = 10;

    public function __construct(private readonly ApiFootballClient $client) {}

    public function quote(int $fixtureId, bool $refresh = false): ?PrematchQuote
    {
        if ($fixtureId < 1) {
            return null;
        }

        $cached = $this->read($fixtureId);

        if ($cached !== null) {
            return $cached;
        }

        if (! $refresh) {
            return null;
        }

        return $this->fetchFixture($fixtureId);
    }

    public function refresh(): void
    {
        try {
            $this->store()->withoutOverlapping('api-football:odds:refresh', function (): void {
                $this->refreshUnlocked();
            }, 180, 1);
        } catch (LockTimeoutException) {
            return;
        } catch (ApiFootballException) {
            return;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fixtures
     * @return list<array<string, mixed>>
     */
    public function decorate(array $fixtures): array
    {
        $this->refresh();
        $now = CarbonImmutable::now();

        foreach ($fixtures as $index => $fixture) {
            if (! is_array($fixture)) {
                continue;
            }

            $status = (string) ($fixture['status'] ?? '');
            $kickoff = $this->parseInstant($fixture['kickoff'] ?? null);
            $open = $status === 'scheduled' && $kickoff !== null && $kickoff->greaterThan($now);
            $quote = $open ? $this->quote((int) ($fixture['id'] ?? 0)) : null;

            if ($open && $quote !== null) {
                $fixtures[$index]['betting'] = 'open';
                $fixtures[$index]['odds'] = $quote->toArray();

                continue;
            }

            $fixtures[$index]['odds'] = null;
            $fixtures[$index]['betting'] = $open ? 'unavailable' : 'closed';
        }

        return $fixtures;
    }

    private function refreshUnlocked(): void
    {
        if ($this->get($this->cooldownKey()) !== null) {
            return;
        }

        try {
            $market = $this->market();
            $mapped = $this->mapping();
        } catch (ApiFootballException $exception) {
            $this->rememberFailure($exception);

            return;
        }

        if ($market === null || $mapped === null) {
            return;
        }

        $groups = [];

        foreach ($this->eligible($mapped, $this->client->oddsCoverage()) as $row) {
            if ($this->read($row['id']) !== null) {
                continue;
            }

            $groups[sprintf('%05d:%d', $row['league_id'], $row['season'])][] = $row;
        }

        foreach ($this->prioritize($groups) as $pass) {
            foreach ($pass as $rows) {
                try {
                    $this->fetchNextPage($rows[0]['league_id'], $rows[0]['season'], $market, $rows);
                } catch (ApiFootballException $exception) {
                    $this->rememberFailure($exception);

                    return;
                }
            }
        }
    }

    private function fetchFixture(int $fixtureId): ?PrematchQuote
    {
        $market = $this->market();

        if ($market === null) {
            return null;
        }

        $mapped = $this->mapping();

        if ($mapped === null) {
            return null;
        }

        $row = null;

        foreach ($mapped as $item) {
            if ($item['id'] === $fixtureId) {
                $row = $item;
                break;
            }
        }

        if ($row === null || ($this->client->oddsCoverage()[$row['league_id']] ?? null) === false) {
            return null;
        }

        $kickoff = $this->parseInstant($row['kickoff']);

        if ($kickoff === null || $kickoff->lessThanOrEqualTo(CarbonImmutable::now())) {
            return null;
        }

        $body = $this->client->prematchOddsByFixture($fixtureId, $market['id']);
        $this->storeQuote($fixtureId, $this->quoteFromResponse($body['response'] ?? null, $fixtureId, $market['name']));

        return $this->read($fixtureId);
    }

    /**
     * Partidas das próximas 24 horas vêm primeiro, na ordem do apito.
     * O restante da janela alterna a liga inicial a cada dia UTC.
     * Cada liga recebe uma página antes de qualquer segunda página.
     *
     * @param  array<string, list<array{id: int, league_id: int, season: int, kickoff: string}>>  $groups
     * @return list<list<list<array{id: int, league_id: int, season: int, kickoff: string}>>>
     */
    private function prioritize(array $groups): array
    {
        $now = CarbonImmutable::now();
        $dayIndex = $this->dayIndex($now);
        $bands = [[], [], []];

        foreach ($groups as $rows) {
            $soonest = null;

            foreach ($rows as $row) {
                $kickoff = $this->parseInstant($row['kickoff']);

                if ($kickoff === null) {
                    continue;
                }

                if ($soonest === null || $kickoff->lessThan($soonest)) {
                    $soonest = $kickoff;
                }
            }

            if ($soonest === null) {
                continue;
            }

            $seconds = $soonest->getTimestamp() - $now->getTimestamp();
            $band = $seconds <= 86400 ? 0 : ($seconds <= 259200 ? 1 : 2);
            $bands[$band][] = [
                'rows' => $rows,
                'soonest' => $soonest->getTimestamp(),
                'league_id' => $rows[0]['league_id'],
            ];
        }

        foreach ($bands as $index => $band) {
            usort($band, fn (array $left, array $right): int => $left['soonest'] <=> $right['soonest'] ?: $left['league_id'] <=> $right['league_id']);

            if ($index > 0 && count($band) > 1) {
                $offset = $dayIndex % count($band);
                $band = array_merge(array_slice($band, $offset), array_slice($band, 0, $offset));
            }

            $bands[$index] = $band;
        }

        $passes = [];

        for ($page = 1; $page <= self::ODDS_PAGES; $page++) {
            $round = [];
            $max = max(count($bands[0]), count($bands[1]), count($bands[2]));

            for ($position = 0; $position < $max; $position++) {
                foreach ($bands as $band) {
                    if (isset($band[$position])) {
                        $round[] = $band[$position]['rows'];
                    }
                }
            }

            if ($round !== []) {
                $passes[] = $round;
            }
        }

        return $passes;
    }

    private function dayIndex(CarbonImmutable $now): int
    {
        $origin = CarbonImmutable::parse('2026-01-01T00:00:00+00:00')->getTimestamp();

        return intdiv($now->utc()->startOfDay()->getTimestamp() - $origin, 86400);
    }

    /**
     * @param  array{id: int, name: string}  $market
     * @param  list<array{id: int, league_id: int, season: int, kickoff: string}>  $rows
     */
    private function fetchNextPage(int $league, int $season, array $market, array $rows): void
    {
        $sweep = $this->readSweep($league, $season, $market['id']);

        if ($sweep !== null && $sweep['done']) {
            return;
        }

        $page = $sweep['next'] ?? 1;

        if ($page > self::ODDS_PAGES) {
            return;
        }

        $wanted = [];

        foreach ($rows as $row) {
            $wanted[$row['id']] = true;
        }

        $body = $this->client->prematchOddsByLeague($league, $season, $market['id'], $page);
        $items = is_array($body['response'] ?? null) ? $body['response'] : [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $fixtureId = (int) ($item['fixture']['id'] ?? 0);

            if (! isset($wanted[$fixtureId])) {
                continue;
            }

            $this->storeQuote($fixtureId, $this->quoteFromItem($item, $market['name']));
        }

        $done = $page >= self::ODDS_PAGES || count($items) < self::ODDS_PAGE_SIZE;
        $this->rememberSweep($league, $season, $market['id'], $page, $done, $this->sweepUntil($items));
    }

    /**
     * @param  array<int, mixed>  $items
     */
    private function sweepUntil(array $items): CarbonImmutable
    {
        $latest = null;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $updated = $this->parseInstant($item['update'] ?? null);

            if ($updated !== null && ($latest === null || $updated->greaterThan($latest))) {
                $latest = $updated;
            }
        }

        $publication = ($latest ?? CarbonImmutable::now())->addHours(3);
        $hold = CarbonImmutable::now()->addHours(3);

        return $publication->greaterThan($hold) ? $publication : $hold;
    }

    /**
     * @return array{next: int, done: bool}|null
     */
    private function readSweep(int $league, int $season, int $bet): ?array
    {
        $key = $this->sweepKey($league, $season, $bet);
        $cached = $this->get($key);

        if (! is_array($cached) || ! isset($cached['next'], $cached['done'], $cached['until']) || ! is_numeric($cached['next']) || ! is_bool($cached['done'])) {
            return null;
        }

        $until = $this->parseInstant($cached['until']);

        if ($until === null || $until->lessThanOrEqualTo(CarbonImmutable::now())) {
            $this->forget($key);

            return null;
        }

        return ['next' => (int) $cached['next'], 'done' => $cached['done']];
    }

    private function rememberSweep(int $league, int $season, int $bet, int $page, bool $done, CarbonImmutable $until): void
    {
        $this->put($this->sweepKey($league, $season, $bet), [
            'next' => $done ? $page : $page + 1,
            'done' => $done,
            'until' => $until->toIso8601String(),
        ], $until);
    }

    private function sweepKey(int $league, int $season, int $bet): string
    {
        return 'api-football:odds:sweep:'.$league.':'.$season.':'.$bet;
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function market(): ?array
    {
        $cached = $this->get($this->catalogKey());

        if (is_array($cached)) {
            return $this->marketFromCache($cached);
        }

        $body = $this->client->oddsCatalog();
        $response = is_array($body['response'] ?? null) ? $body['response'] : [];
        $found = $this->findMarket($response);

        $this->put($this->catalogKey(), $found ?? ['id' => null, 'name' => null], now()->addDay());

        return $found;
    }

    /**
     * @param  array<string, mixed>  $cached
     * @return array{id: int, name: string}|null
     */
    private function marketFromCache(array $cached): ?array
    {
        if (! isset($cached['id'], $cached['name']) || ! is_numeric($cached['id']) || ! is_string($cached['name']) || $cached['name'] === '') {
            return null;
        }

        return ['id' => (int) $cached['id'], 'name' => $cached['name']];
    }

    /**
     * @param  array<int, mixed>  $bets
     * @return array{id: int, name: string}|null
     */
    private function findMarket(array $bets): ?array
    {
        $byName = [];

        foreach ($bets as $bet) {
            if (! is_array($bet) || ! isset($bet['id'], $bet['name']) || ! is_numeric($bet['id']) || ! is_string($bet['name'])) {
                continue;
            }

            $byName[strtolower(trim($bet['name']))] = [
                'id' => (int) $bet['id'],
                'name' => $bet['name'],
            ];
        }

        foreach (self::MARKET_NAMES as $name) {
            if (isset($byName[$name])) {
                return $byName[$name];
            }
        }

        return null;
    }

    /**
     * @return list<array{id: int, league_id: int, season: int, kickoff: string}>|null
     */
    private function mapping(): ?array
    {
        try {
            return $this->store()->withoutOverlapping('api-football:odds:mapping', function (): array {
                return $this->loadMapping();
            }, 60, 15);
        } catch (LockTimeoutException) {
            return $this->assembleMapping();
        }
    }

    /**
     * @return list<array{id: int, league_id: int, season: int, kickoff: string}>
     */
    private function loadMapping(): array
    {
        $rows = [];

        for ($page = 1; $page <= self::MAPPING_PAGES; $page++) {
            $cached = $this->readMappingPage($page);

            if ($cached === null) {
                $body = $this->client->oddsMappingPage($page);
                $response = is_array($body['response'] ?? null) ? $body['response'] : [];
                $parsed = $this->parseMapping($response);
                $cached = [
                    'rows' => $parsed,
                    'last' => count($response) < self::MAPPING_PAGE_SIZE,
                ];
                $this->put($this->mappingKey($page), $cached, now()->addDay());
            }

            array_push($rows, ...$cached['rows']);

            if ($cached['last']) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @return list<array{id: int, league_id: int, season: int, kickoff: string}>|null
     */
    private function assembleMapping(): ?array
    {
        $rows = [];

        for ($page = 1; $page <= self::MAPPING_PAGES; $page++) {
            $cached = $this->readMappingPage($page);

            if ($cached === null) {
                return null;
            }

            array_push($rows, ...$cached['rows']);

            if ($cached['last']) {
                return $rows;
            }
        }

        return $rows;
    }

    /**
     * @return array{rows: list<array{id: int, league_id: int, season: int, kickoff: string}>, last: bool}|null
     */
    private function readMappingPage(int $page): ?array
    {
        $cached = $this->get($this->mappingKey($page));

        if (! is_array($cached) || ! is_array($cached['rows'] ?? null) || ! is_bool($cached['last'] ?? null)) {
            return null;
        }

        $rows = [];

        foreach ($cached['rows'] as $row) {
            if (! is_array($row) || ! isset($row['id'], $row['league_id'], $row['season'], $row['kickoff'])) {
                continue;
            }

            if (! is_numeric($row['id']) || ! is_numeric($row['league_id']) || ! is_numeric($row['season']) || ! is_string($row['kickoff'])) {
                continue;
            }

            $rows[] = [
                'id' => (int) $row['id'],
                'league_id' => (int) $row['league_id'],
                'season' => (int) $row['season'],
                'kickoff' => $row['kickoff'],
            ];
        }

        return ['rows' => $rows, 'last' => $cached['last']];
    }

    /**
     * @param  array<int, mixed>  $response
     * @return list<array{id: int, league_id: int, season: int, kickoff: string}>
     */
    private function parseMapping(array $response): array
    {
        $rows = [];

        foreach ($response as $item) {
            if (! is_array($item)) {
                continue;
            }

            $league = is_array($item['league'] ?? null) ? $item['league'] : [];
            $fixture = is_array($item['fixture'] ?? null) ? $item['fixture'] : [];
            $kickoff = $this->parseInstant($fixture['date'] ?? null);

            if (! isset($league['id'], $league['season'], $fixture['id']) || $kickoff === null) {
                continue;
            }

            if (! is_numeric($league['id']) || ! is_numeric($league['season']) || ! is_numeric($fixture['id'])) {
                continue;
            }

            $rows[] = [
                'id' => (int) $fixture['id'],
                'league_id' => (int) $league['id'],
                'season' => (int) $league['season'],
                'kickoff' => $kickoff->toIso8601String(),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{id: int, league_id: int, season: int, kickoff: string}>  $rows
     * @param  array<int, bool>  $coverage
     * @return list<array{id: int, league_id: int, season: int, kickoff: string}>
     */
    private function eligible(array $rows, array $coverage): array
    {
        $now = CarbonImmutable::now();
        $chosen = [];

        foreach ($rows as $row) {
            if (! $this->client->competitionIsAllowed($row['league_id']) || ($coverage[$row['league_id']] ?? null) === false) {
                continue;
            }

            $kickoff = $this->parseInstant($row['kickoff']);

            if ($kickoff === null || ! $this->inBoardWindow($kickoff, $now)) {
                continue;
            }

            $chosen[$row['id']] = $row;
        }

        return array_values($chosen);
    }

    private function inBoardWindow(CarbonImmutable $kickoff, CarbonImmutable $now): bool
    {
        if ($kickoff->lessThanOrEqualTo($now)) {
            return false;
        }

        $local = $kickoff->setTimezone('America/Sao_Paulo');
        $today = $now->setTimezone('America/Sao_Paulo')->startOfDay();

        return $local->greaterThanOrEqualTo($today) && $local->lessThanOrEqualTo($today->addDays(7)->endOfDay());
    }

    private function quoteFromResponse(mixed $response, int $fixtureId, string $market): ?PrematchQuote
    {
        if (! is_array($response)) {
            return null;
        }

        foreach ($response as $item) {
            if (! is_array($item) || (int) ($item['fixture']['id'] ?? 0) !== $fixtureId) {
                continue;
            }

            return $this->quoteFromItem($item, $market);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function quoteFromItem(array $item, string $market): ?PrematchQuote
    {
        $updatedAt = $this->parseInstant($item['update'] ?? null);
        $fixtureId = (int) ($item['fixture']['id'] ?? 0);
        $books = $item['bookmakers'] ?? null;

        if ($updatedAt === null || $fixtureId < 1 || ! is_array($books)) {
            return null;
        }

        $complete = [];

        foreach ($books as $index => $book) {
            $parsed = $this->completeBook($book, $market);

            if ($parsed === null) {
                continue;
            }

            $parsed['index'] = $index;
            $complete[] = $parsed;
        }

        if ($complete === []) {
            return null;
        }

        usort($complete, fn (array $left, array $right): int => $left['id'] <=> $right['id'] ?: $left['index'] <=> $right['index']);
        $chosen = $complete[0];

        return new PrematchQuote(
            fixtureId: $fixtureId,
            home: $chosen['home'],
            draw: $chosen['draw'],
            away: $chosen['away'],
            bookmakerId: $chosen['id'],
            bookmakerName: $chosen['name'],
            market: $market,
            updatedAt: $updatedAt,
        );
    }

    /**
     * @return array{id: int, name: string, home: string, draw: string, away: string}|null
     */
    private function completeBook(mixed $book, string $market): ?array
    {
        if (! is_array($book) || ! isset($book['id'], $book['name'], $book['bets']) || ! is_numeric($book['id']) || ! is_string($book['name'])) {
            return null;
        }

        if (trim($book['name']) === '' || ! is_array($book['bets'])) {
            return null;
        }

        $values = null;

        foreach ($book['bets'] as $bet) {
            if (! is_array($bet) || ! is_string($bet['name'] ?? null)) {
                continue;
            }

            if (strtolower(trim($bet['name'])) !== strtolower($market)) {
                continue;
            }

            $values = $bet['values'] ?? null;
            break;
        }

        if (! is_array($values)) {
            return null;
        }

        $prices = [];

        foreach ($values as $value) {
            if (! is_array($value) || ! is_string($value['value'] ?? null)) {
                continue;
            }

            $label = strtolower(trim($value['value']));

            if (! in_array($label, ['home', 'draw', 'away'], true) || isset($prices[$label])) {
                continue;
            }

            $odd = $this->canonicalPrice($value['odd'] ?? null);

            if ($odd === null) {
                continue;
            }

            $prices[$label] = $odd;
        }

        if (! isset($prices['home'], $prices['draw'], $prices['away'])) {
            return null;
        }

        return [
            'id' => (int) $book['id'],
            'name' => $book['name'],
            'home' => $prices['home'],
            'draw' => $prices['draw'],
            'away' => $prices['away'],
        ];
    }

    private function canonicalPrice(mixed $odd): ?string
    {
        if (is_int($odd)) {
            $raw = (string) $odd;
        } elseif (is_string($odd)) {
            $raw = trim($odd);
        } else {
            return null;
        }

        if (preg_match('/^\d+(\.\d+)?$/', $raw) !== 1) {
            return null;
        }

        try {
            $canonical = Credits::roundHalfUp($raw);
        } catch (InvalidArgumentException) {
            return null;
        }

        if (Credits::compare($canonical, '1.00') <= 0) {
            return null;
        }

        return $canonical;
    }

    private function storeQuote(int $fixtureId, ?PrematchQuote $quote): void
    {
        if ($quote === null || $quote->fixtureId !== $fixtureId || ! $quote->isCurrent()) {
            $this->forget($this->quoteKey($fixtureId));

            return;
        }

        $this->put($this->quoteKey($fixtureId), $quote->payload(), $quote->updatedAt->addHours(3)->addMinute());
    }

    private function read(int $fixtureId): ?PrematchQuote
    {
        $payload = $this->get($this->quoteKey($fixtureId));

        if (! is_array($payload)) {
            return null;
        }

        $quote = PrematchQuote::fromPayload($payload);

        if ($quote === null || $quote->fixtureId !== $fixtureId || ! $quote->isCurrent()) {
            $this->forget($this->quoteKey($fixtureId));

            return null;
        }

        return $quote;
    }

    private function parseInstant(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/(?:Z|[+-]\d{2}:\d{2})$/', trim($value)) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function quoteKey(int $fixtureId): string
    {
        return 'api-football:odds:prematch:'.$fixtureId;
    }

    private function catalogKey(): string
    {
        return 'api-football:odds:catalog';
    }

    private function cooldownKey(): string
    {
        return 'api-football:odds:cooldown';
    }

    private function rememberFailure(ApiFootballException $exception): void
    {
        if ($exception->statusCode() === 429) {
            return;
        }

        $this->put($this->cooldownKey(), true, now()->addMinutes(15));
    }

    private function mappingKey(int $page): string
    {
        return 'api-football:odds:mapping:page:'.$page;
    }

    private function get(string $key): mixed
    {
        try {
            return $this->store()->get($key);
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    private function put(string $key, mixed $value, \DateTimeInterface $ttl): void
    {
        try {
            $this->store()->put($key, $value, $ttl);
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    private function forget(string $key): void
    {
        try {
            $this->store()->forget($key);
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    private function store(): Repository
    {
        return Cache::store('database');
    }
}
