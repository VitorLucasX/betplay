<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ApiFootballClient
{
    private const DAILY_LIMIT = 90;

    private const MINUTE_LIMIT = 8;

    private const FIXTURE_WINDOW_DAYS = 7;

    private const FIXTURE_TIMEZONE = 'America/Sao_Paulo';

    /**
     * IDs confirmados no payload /leagues da API-Football.
     * A ordem é a ordem exibida no BET PLAY.
     *
     * @var list<int>
     */
    private const ALLOWED_COMPETITION_IDS = [71, 72, 73, 13, 11, 2, 3, 39, 140, 135, 78, 61];

    /**
     * @return list<array<string, mixed>>
     */
    public function fixtures(): array
    {
        [$from, $to] = $this->fixtureWindow();
        $fixtures = [];
        $unavailableFrom = $this->unavailableFrom();
        $quotaExhausted = false;

        foreach ($this->fixtureDates($from, $to) as $date) {
            if (is_string($unavailableFrom) && $date >= $unavailableFrom) {
                break;
            }

            $key = 'api-football:fixtures:'.$date;

            if ($quotaExhausted && $this->read($key) === null && $this->read($key.':last') === null) {
                continue;
            }

            try {
                $day = $this->onlyAllowedFixtures($this->remember(
                    $key,
                    now()->addMinutes(30),
                    'fixtures',
                    [
                        'date' => $date,
                        'timezone' => self::FIXTURE_TIMEZONE,
                    ],
                    fn (array $response): array => $this->onlyAllowedFixtures($this->mapFixtures($response)),
                ));
            } catch (ApiFootballDateLimitException $exception) {
                $this->rememberUnavailableFrom($exception->date);
                break;
            } catch (ApiFootballException $exception) {
                if ($exception->statusCode() !== 429) {
                    throw $exception;
                }

                $quotaExhausted = true;
                $last = $this->read($key.':last');

                if ($last !== null) {
                    array_push($fixtures, ...$this->onlyAllowedFixtures($last));
                }

                continue;
            }

            $this->keepLast($key, $day);
            array_push($fixtures, ...$day);
        }

        if ($fixtures === [] && $quotaExhausted) {
            throw new ApiFootballException(
                'Limite diário da API-Football atingido e não há dados em cache.',
                429,
            );
        }

        return $this->onlyOpenFixtures($fixtures);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function competitions(): array
    {
        return $this->onlyAllowedCompetitions($this->remember(
            'api-football:competitions',
            now()->addDay(),
            'leagues',
            [],
            fn (array $response): array => $this->mapCompetitions($response),
        ));
    }

    /**
     * Partida pelo ID, fora do cache de 30 minutos do quadro.
     * O status curto original da API fica em `short`.
     *
     * @return array<string, mixed>|null
     */
    public function fixture(int $id): ?array
    {
        if ($id < 1) {
            return null;
        }

        $response = $this->fetch('fixtures', [
            'id' => (string) $id,
        ], 8);

        $item = $response[0] ?? null;

        if (! is_array($item)) {
            return null;
        }

        $mapped = $this->mapFixture($item);

        if ($mapped === null) {
            return null;
        }

        $allowed = array_flip(self::ALLOWED_COMPETITION_IDS);

        if (! isset($allowed[(int) ($mapped['competition']['id'] ?? 0)])) {
            return null;
        }

        $fixture = is_array($item['fixture'] ?? null) ? $item['fixture'] : [];
        $status = is_array($fixture['status'] ?? null) ? $fixture['status'] : [];
        $goals = is_array($item['goals'] ?? null) ? $item['goals'] : [];
        $score = is_array($item['score'] ?? null) ? $item['score'] : [];
        $teams = is_array($item['teams'] ?? null) ? $item['teams'] : [];
        $home = is_array($teams['home'] ?? null) ? $teams['home'] : [];
        $away = is_array($teams['away'] ?? null) ? $teams['away'] : [];
        $mapped['short'] = (string) ($status['short'] ?? '');
        $mapped['regulation'] = $this->scorePair($score['fulltime'] ?? null);
        $mapped['halftime'] = $this->scorePair($score['halftime'] ?? null);
        $mapped['extratime'] = $this->scorePair($score['extratime'] ?? null);
        $mapped['penalty'] = $this->scorePair($score['penalty'] ?? null);
        $mapped['goals'] = [
            'home' => $this->mapScore($goals['home'] ?? null),
            'away' => $this->mapScore($goals['away'] ?? null),
        ];
        $mapped['winner'] = [
            'home' => is_bool($home['winner'] ?? null) ? $home['winner'] : null,
            'away' => is_bool($away['winner'] ?? null) ? $away['winner'] : null,
        ];
        $mapped['updated_at'] = $this->mapInstant($fixture['updated_at'] ?? $fixture['updated'] ?? null);

        return $mapped;
    }

    /**
     * @param  array<string, string>  $query
     * @param  callable(array<int, mixed>): list<array<string, mixed>>  $map
     * @return list<array<string, mixed>>
     */
    private function remember(string $key, \DateTimeInterface $ttl, string $path, array $query, callable $map, int $timeout = 15): array
    {
        $cached = $this->read($key);

        if ($cached !== null) {
            return $cached;
        }

        try {
            return $this->store()->withoutOverlapping($key.':lock', function () use ($key, $ttl, $path, $query, $map, $timeout): array {
                $cached = $this->read($key);

                if ($cached !== null) {
                    return $cached;
                }

                $mapped = $map($this->fetch($path, $query, $timeout));

                try {
                    $this->store()->put($key, $mapped, $ttl);
                } catch (QueryException) {
                    throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
                }

                return $mapped;
            }, 20, 15);
        } catch (LockTimeoutException) {
            throw new ApiFootballException(
                'Não foi possível reservar uma consulta à API-Football. Tente novamente.',
                503,
            );
        }
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function read(string $key): ?array
    {
        try {
            if (! $this->store()->has($key)) {
                return null;
            }

            $value = $this->store()->get($key);
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }

        return is_array($value) ? array_values($value) : null;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<int, mixed>
     */
    private function fetch(string $path, array $query, int $timeout = 15): array
    {
        $apiKey = config('services.api_football.key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new ApiFootballException('A chave da API-Football não está configurada.', 503);
        }

        $quota = $this->reserveQuota();

        if ($quota === 'day') {
            throw new ApiFootballException(
                'Limite diário da API-Football atingido e não há dados em cache.',
                429,
            );
        }

        if ($quota === 'minute') {
            throw new ApiFootballException('Limite por minuto da API-Football atingido.', 429);
        }

        try {
            $response = Http::baseUrl((string) config('services.api_football.url'))
                ->withHeaders(['x-apisports-key' => $apiKey])
                ->acceptJson()
                ->timeout($timeout)
                ->get($path, $query);
        } catch (ConnectionException) {
            throw new ApiFootballException('Não foi possível consultar a API-Football.', 502);
        }

        if (! $response->successful()) {
            throw new ApiFootballException('A API-Football não respondeu como esperado.', 502);
        }

        $body = $response->json();

        if (! is_array($body) || ! isset($body['response']) || ! is_array($body['response'])) {
            throw new ApiFootballException('A API-Football não respondeu como esperado.', 502);
        }

        $errors = $body['errors'] ?? [];

        if ($errors !== [] && $errors !== null) {
            $date = $query['date'] ?? null;

            if (is_string($date) && $this->dateOutsidePlan($errors)) {
                throw new ApiFootballDateLimitException($date);
            }

            throw new ApiFootballException('A API-Football não respondeu como esperado.', 502);
        }

        return $body['response'];
    }

    private function reserveQuota(): string
    {
        $key = 'api-football:quota:'.now()->toDateString();
        $minuteKey = 'api-football:quota:minute:'.now()->format('YmdHi');
        $expiresAt = now()->endOfDay();
        $minuteExpiresAt = now()->addMinute()->startOfMinute();

        try {
            return $this->store()->withoutOverlapping('api-football:quota', function () use ($key, $minuteKey, $expiresAt, $minuteExpiresAt): string {
                $current = $this->store()->get($key, 0);
                $current = is_numeric($current) ? (int) $current : 0;
                $minute = $this->store()->get($minuteKey, 0);
                $minute = is_numeric($minute) ? (int) $minute : 0;

                if ($current >= self::DAILY_LIMIT) {
                    return 'day';
                }

                if ($minute >= self::MINUTE_LIMIT) {
                    return 'minute';
                }

                $this->store()->put($key, $current + 1, $expiresAt);
                $this->store()->put($minuteKey, $minute + 1, $minuteExpiresAt);

                return 'ok';
            }, 10, 5);
        } catch (LockTimeoutException) {
            throw new ApiFootballException(
                'Não foi possível reservar uma consulta à API-Football. Tente novamente.',
                503,
            );
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    private function store(): Repository
    {
        return Cache::store('database');
    }

    /**
     * @param  list<array<string, mixed>>  $competitions
     * @return list<array<string, mixed>>
     */
    private function onlyAllowedCompetitions(array $competitions): array
    {
        $byId = [];

        foreach ($competitions as $competition) {
            $byId[(int) ($competition['id'] ?? 0)] = $competition;
        }

        $allowed = [];

        foreach (self::ALLOWED_COMPETITION_IDS as $id) {
            if (isset($byId[$id])) {
                $allowed[] = $byId[$id];
            }
        }

        return $allowed;
    }

    /**
     * @param  list<array<string, mixed>>  $fixtures
     * @return list<array<string, mixed>>
     */
    private function onlyAllowedFixtures(array $fixtures): array
    {
        $allowedIds = array_flip(self::ALLOWED_COMPETITION_IDS);

        return array_values(array_filter(
            $fixtures,
            fn (array $fixture): bool => isset($allowedIds[(int) ($fixture['competition']['id'] ?? 0)]),
        ));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function fixtureWindow(): array
    {
        $today = now(self::FIXTURE_TIMEZONE)->startOfDay();

        return [
            $today->toDateString(),
            $today->copy()->addDays(self::FIXTURE_WINDOW_DAYS)->toDateString(),
        ];
    }

    /**
     * from/to exige league e season. O plano gratuito não libera a temporada atual
     * e também recusa datas fora de uma janela curta. Essas datas ficam registradas
     * até o fim do dia para não repetir a consulta.
     *
     * @return list<string>
     */
    private function fixtureDates(string $from, string $to): array
    {
        $cursor = \Illuminate\Support\Carbon::parse($from, self::FIXTURE_TIMEZONE)->startOfDay();
        $end = \Illuminate\Support\Carbon::parse($to, self::FIXTURE_TIMEZONE)->startOfDay();
        $dates = [];

        while ($cursor->lessThanOrEqualTo($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    private function dateOutsidePlan(mixed $errors): bool
    {
        if (! is_array($errors)) {
            return false;
        }

        $plan = $errors['plan'] ?? null;

        return is_string($plan) && str_contains($plan, 'do not have access to this date');
    }

    private function unavailableFrom(): ?string
    {
        try {
            $value = $this->store()->get('api-football:fixtures:unavailable-from');
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /**
     * @param  list<array<string, mixed>>  $fixtures
     */
    private function keepLast(string $key, array $fixtures): void
    {
        try {
            $this->store()->put($key.':last', $fixtures, now()->addDay());
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    private function rememberUnavailableFrom(string $date): void
    {
        try {
            $this->store()->put(
                'api-football:fixtures:unavailable-from',
                $date,
                now(self::FIXTURE_TIMEZONE)->endOfDay(),
            );
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $fixtures
     * @return list<array<string, mixed>>
     */
    private function onlyOpenFixtures(array $fixtures): array
    {
        $now = now();

        return array_values(array_filter(
            $fixtures,
            function (array $fixture) use ($now): bool {
                $status = (string) ($fixture['status'] ?? '');

                if ($status === 'live') {
                    return true;
                }

                if ($status !== 'scheduled') {
                    return false;
                }

                $kickoff = $fixture['kickoff'] ?? null;

                if (! is_string($kickoff) || $kickoff === '') {
                    return false;
                }

                try {
                    return \Illuminate\Support\Carbon::parse($kickoff)->greaterThan($now);
                } catch (\Throwable) {
                    return false;
                }
            },
        ));
    }

    /**
     * @param  array<int, mixed>  $response
     * @return list<array<string, mixed>>
     */
    private function mapFixtures(array $response): array
    {
        $fixtures = [];

        foreach ($response as $item) {
            if (! is_array($item)) {
                continue;
            }

            $fixture = $this->mapFixture($item);

            if ($fixture !== null) {
                $fixtures[] = $fixture;
            }
        }

        return $fixtures;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function mapFixture(array $item): ?array
    {
        $fixture = $item['fixture'] ?? null;
        $league = $item['league'] ?? null;
        $teams = $item['teams'] ?? null;
        $goals = is_array($item['goals'] ?? null) ? $item['goals'] : [];

        if (! is_array($fixture) || ! is_array($league) || ! is_array($teams)) {
            return null;
        }

        $home = $teams['home'] ?? null;
        $away = $teams['away'] ?? null;

        if (! is_array($home) || ! is_array($away)) {
            return null;
        }

        if (! isset($fixture['id'], $fixture['date'], $league['id'], $league['name'], $home['id'], $home['name'], $away['id'], $away['name'])) {
            return null;
        }

        $status = is_array($fixture['status'] ?? null) ? (string) ($fixture['status']['short'] ?? '') : '';

        return [
            'id' => (int) $fixture['id'],
            'kickoff' => (string) $fixture['date'],
            'status' => $this->mapStatus($status),
            'competition' => [
                'id' => (int) $league['id'],
                'name' => (string) $league['name'],
                'country' => (string) ($league['country'] ?? ''),
            ],
            'home' => [
                'id' => (int) $home['id'],
                'name' => (string) $home['name'],
                'logo' => $this->mapLogo($home['logo'] ?? null),
            ],
            'away' => [
                'id' => (int) $away['id'],
                'name' => (string) $away['name'],
                'logo' => $this->mapLogo($away['logo'] ?? null),
            ],
            'score' => [
                'home' => $this->mapScore($goals['home'] ?? null),
                'away' => $this->mapScore($goals['away'] ?? null),
            ],
        ];
    }

    /**
     * @param  array<int, mixed>  $response
     * @return list<array<string, mixed>>
     */
    private function mapCompetitions(array $response): array
    {
        $competitions = [];

        foreach ($response as $item) {
            if (! is_array($item)) {
                continue;
            }

            $competition = $this->mapCompetition($item);

            if ($competition !== null) {
                $competitions[] = $competition;
            }
        }

        return $competitions;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function mapCompetition(array $item): ?array
    {
        $league = $item['league'] ?? null;
        $country = is_array($item['country'] ?? null) ? $item['country'] : [];

        if (! is_array($league) || ! isset($league['id'], $league['name'])) {
            return null;
        }

        return [
            'id' => (int) $league['id'],
            'name' => (string) $league['name'],
            'type' => $this->mapCompetitionType((string) ($league['type'] ?? '')),
            'country' => (string) ($country['name'] ?? ''),
            'season' => $this->currentSeason($item['seasons'] ?? null),
        ];
    }

    private function mapStatus(string $short): string
    {
        return match ($short) {
            '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE', 'INT' => 'live',
            'FT', 'AET', 'PEN' => 'finished',
            'CANC', 'ABD', 'AWD', 'WO' => 'cancelled',
            default => 'scheduled',
        };
    }

    private function mapCompetitionType(string $type): string
    {
        return match ($type) {
            'League' => 'league',
            'Cup' => 'cup',
            default => 'other',
        };
    }

    private function currentSeason(mixed $seasons): ?int
    {
        if (! is_array($seasons)) {
            return null;
        }

        foreach ($seasons as $season) {
            if (is_array($season) && ($season['current'] ?? false) === true && isset($season['year']) && is_numeric($season['year'])) {
                return (int) $season['year'];
            }
        }

        return null;
    }

    private function mapLogo(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $logo = trim($value);

        if ($logo === '' || ! str_starts_with($logo, 'https://')) {
            return null;
        }

        return $logo;
    }

    private function mapScore(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @return array{home: int|null, away: int|null}
     */
    private function scorePair(mixed $node): array
    {
        if (! is_array($node)) {
            return ['home' => null, 'away' => null];
        }

        return [
            'home' => $this->mapScore($node['home'] ?? null),
            'away' => $this->mapScore($node['away'] ?? null),
        ];
    }

    private function mapInstant(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($value)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }
}
