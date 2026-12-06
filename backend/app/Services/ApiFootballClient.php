<?php

namespace App\Services;

use App\Services\Betting\OfficialFixture;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ApiFootballClient
{
    /**
     * O plano Free libera 100 requisições por dia. O teto fica em 90:
     * o quadro em regime usa cerca de 58 consultas e a reserva de 24 por ID
     * não cabe junto num teto de 80. As odds pré-jogo usam no máximo 8
     * dessas consultas de lista, na mesma cota.
     */
    private const DAILY_LIMIT = 90;

    private const MINUTE_LIMIT = 8;

    /**
     * O quadro e as competições param neste ponto.
     * As 24 requisições restantes ficam na mesma cota, para consulta por ID.
     */
    private const LIST_DAILY_LIMIT = 66;

    private const LIST_MINUTE_LIMIT = 6;

    private const ODDS_DAILY_CAP = 8;

    /**
     * Igual ao teto de lista por minuto. Uma atualização cabe em um minuto
     * (catálogo, três páginas de mapping e as ligas) e ainda deixa folga
     * para consulta por ID, que segue até 8. O catálogo /odds/bets não
     * aceita page; a paginação do plano Free vale para /odds/mapping e /odds.
     */
    private const ODDS_MINUTE_CAP = 6;

    public const ODDS_COVERAGE_KEY = 'api-football:odds:coverage';

    private const FIXTURE_CACHE_FRESH_SECONDS = 90;

    private const FIXTURE_CACHE_FINAL_HOURS = 6;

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
     * A consulta do dia já devolve o mundo inteiro. O cache do dia guarda
     * no máximo este número de jogos ao vivo, preferindo as ligas do quadro.
     * A página Ao vivo não usa este teto: ela recebe o feed live=all inteiro.
     */
    private const LIVE_LIMIT = 4;

    /**
     * Placar, minuto e troca dos jogos ao vivo. Uma consulta cobre o quadro.
     * O jogo que terminou sai e outro que ainda está rolando ocupa a vaga.
     * O intervalo precisa continuar atualizando: aos 75 pedidos o ritmo cai
     * para 90 segundos. A reserva de liquidação começa só aos 88.
     */
    private const LIVE_SCORE_SECONDS = 30;

    private const LIVE_SCORE_SLOW_FROM = 75;

    private const LIVE_SCORE_SLOW_SECONDS = 90;

    private const LIVE_SCORE_QUOTA_STOP = 88;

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
                $day = $this->withLiveClock($this->onlyAllowedFixtures($this->remember(
                    $key,
                    $this->fixtureListTtl($date),
                    'fixtures',
                    [
                        'date' => $date,
                        'timezone' => self::FIXTURE_TIMEZONE,
                    ],
                    fn (array $response): array => $this->rememberDateFixtures($response),
                    15,
                    true,
                )), $key);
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

        return $this->onlyOpenFixtures($this->refreshLiveScores($this->uniqueFixtures($fixtures)));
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
            15,
            true,
        ));
    }

    /**
     * Partida pelo ID. O status curto original da API fica em `short`.
     * Com $shared, a liquidação reaproveita o cache por ID.
     * Aposta e cancelamento passam false e consultam a API direto.
     *
     * @return array<string, mixed>|null
     */
    public function fixture(int $id, bool $shared = true): ?array
    {
        if ($id < 1) {
            return null;
        }

        if (! $shared) {
            $mapped = $this->fetchOfficialFixture($id);

            if ($mapped !== null) {
                $this->rememberFixture($mapped);
            }

            return $mapped;
        }

        $cached = $this->readFixture($id);

        if ($cached !== null) {
            return $cached;
        }

        try {
            return $this->store()->withoutOverlapping(
                $this->fixtureCacheKey($id).':lock',
                function () use ($id): ?array {
                    $cached = $this->readFixture($id);

                    if ($cached !== null) {
                        return $cached;
                    }

                    $mapped = $this->fetchOfficialFixture($id);

                    if ($mapped !== null) {
                        $this->rememberFixture($mapped);
                    }

                    return $mapped;
                },
                20,
                15,
            );
        } catch (LockTimeoutException) {
            throw new ApiFootballException(
                'Não foi possível reservar uma consulta à API-Football. Tente novamente.',
                503,
            );
        }
    }

    /**
     * @param  array<string, string>  $query
     * @param  callable(array<int, mixed>): list<array<string, mixed>>  $map
     * @return list<array<string, mixed>>
     */
    private function remember(string $key, \DateTimeInterface $ttl, string $path, array $query, callable $map, int $timeout = 15, bool $forList = false): array
    {
        $cached = $this->read($key);

        if ($cached !== null) {
            return $cached;
        }

        try {
            return $this->store()->withoutOverlapping($key.':lock', function () use ($key, $ttl, $path, $query, $map, $timeout, $forList): array {
                $cached = $this->read($key);

                if ($cached !== null) {
                    return $cached;
                }

                $mapped = $map($this->fetch($path, $query, $timeout, $forList));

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
    private function fetch(string $path, array $query, int $timeout = 15, bool $forList = false, bool $forOdds = false): array
    {
        return $this->pull($path, $query, $timeout, $forList, $forOdds)['response'];
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function pull(string $path, array $query, int $timeout = 15, bool $forList = false, bool $forOdds = false): array
    {
        $apiKey = config('services.api_football.key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new ApiFootballException('A chave da API-Football não está configurada.', 503);
        }

        $quota = $this->reserveQuota($forList, $forOdds);

        if ($quota === 'day') {
            throw new ApiFootballException(
                'Limite diário da API-Football atingido e não há dados em cache.',
                429,
            );
        }

        if ($quota === 'minute') {
            throw new ApiFootballException('Limite por minuto da API-Football atingido.', 429);
        }

        if ($quota === 'odds') {
            throw new ApiFootballException('Não há cota disponível para atualizar as odds pré-jogo.', 429);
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

        $body = $response->json();

        if ($response->status() === 429 || $this->providerQuotaError($body)) {
            $this->saturateQuotaFromProvider($body);

            throw new ApiFootballException('Limite por minuto da API-Football atingido.', 429);
        }

        if (! $response->successful()) {
            throw new ApiFootballException('A API-Football não respondeu como esperado.', 502);
        }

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

        return $body;
    }

    private function reserveQuota(bool $forList, bool $forOdds = false): string
    {
        if ($forOdds) {
            $forList = true;
        }

        $key = 'api-football:quota:'.now()->toDateString();
        $minuteKey = 'api-football:quota:minute:'.now()->format('YmdHi');
        $oddsKey = 'api-football:quota:odds:'.now()->toDateString();
        $oddsMinuteKey = 'api-football:quota:odds:minute:'.now()->format('YmdHi');
        $expiresAt = now()->endOfDay();
        $minuteExpiresAt = now()->addMinute()->startOfMinute();

        try {
            return $this->store()->withoutOverlapping('api-football:quota', function () use ($key, $minuteKey, $oddsKey, $oddsMinuteKey, $expiresAt, $minuteExpiresAt, $forList, $forOdds): string {
                $current = $this->store()->get($key, 0);
                $current = is_numeric($current) ? (int) $current : 0;
                $minute = $this->store()->get($minuteKey, 0);
                $minute = is_numeric($minute) ? (int) $minute : 0;
                $oddsDay = $this->store()->get($oddsKey, 0);
                $oddsDay = is_numeric($oddsDay) ? (int) $oddsDay : 0;
                $oddsMinute = $this->store()->get($oddsMinuteKey, 0);
                $oddsMinute = is_numeric($oddsMinute) ? (int) $oddsMinute : 0;

                if ($current >= self::DAILY_LIMIT || ($forList && $current >= self::LIST_DAILY_LIMIT)) {
                    return 'day';
                }

                if ($minute >= self::MINUTE_LIMIT || ($forList && $minute >= self::LIST_MINUTE_LIMIT)) {
                    return 'minute';
                }

                if ($forOdds && ($oddsDay >= self::ODDS_DAILY_CAP || $oddsMinute >= self::ODDS_MINUTE_CAP)) {
                    return 'odds';
                }

                $this->store()->put($key, $current + 1, $expiresAt);
                $this->store()->put($minuteKey, $minute + 1, $minuteExpiresAt);

                if ($forOdds) {
                    $this->store()->put($oddsKey, $oddsDay + 1, $expiresAt);
                    $this->store()->put($oddsMinuteKey, $oddsMinute + 1, $minuteExpiresAt);
                }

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

    private function fixtureListTtl(string $date): \DateTimeInterface
    {
        $today = now(self::FIXTURE_TIMEZONE)->toDateString();

        if ($date === $today) {
            return now()->addMinutes(30);
        }

        $tomorrow = now(self::FIXTURE_TIMEZONE)->addDay()->toDateString();

        if ($date === $tomorrow) {
            return now()->addHours(3);
        }

        return now()->addHours(12);
    }

    private function fixtureCacheKey(int $id): string
    {
        return 'api-football:fixture:'.$id;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readFixture(int $id): ?array
    {
        try {
            $value = $this->store()->get($this->fixtureCacheKey($id));
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }

        if (! is_array($value) || ! array_key_exists('short', $value) || ! isset($value['regulation'])) {
            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $fixture
     */
    private function rememberFixture(array $fixture): void
    {
        $final = in_array(OfficialFixture::decide($fixture)->action, ['grade', 'void'], true);
        $ttl = $final
            ? now()->addHours(self::FIXTURE_CACHE_FINAL_HOURS)
            : now()->addSeconds(self::FIXTURE_CACHE_FRESH_SECONDS);

        try {
            $this->store()->put($this->fixtureCacheKey((int) $fixture['id']), $fixture, $ttl);
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchOfficialFixture(int $id): ?array
    {
        $response = $this->fetch('fixtures', [
            'id' => (string) $id,
        ], 8);

        $item = $response[0] ?? null;

        if (! is_array($item)) {
            return null;
        }

        $mapped = $this->mapOfficialFixture($item);

        if ($mapped === null || ! $this->competitionAllowed($mapped)) {
            return null;
        }

        return $mapped;
    }

    /**
     * @param  array<int, mixed>  $response
     * @return list<array<string, mixed>>
     */
    private function rememberDateFixtures(array $response): array
    {
        foreach ($response as $item) {
            if (! is_array($item)) {
                continue;
            }

            $official = $this->mapOfficialFixture($item);

            if ($official === null || ! $this->competitionAllowed($official)) {
                continue;
            }

            $this->rememberFixture($official);
        }

        return $this->onlyAllowedFixtures($this->mapFixtures($response));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function mapOfficialFixture(array $item): ?array
    {
        $mapped = $this->mapFixture($item);

        if ($mapped === null) {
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
     * @param  array<string, mixed>  $fixture
     */
    private function competitionAllowed(array $fixture): bool
    {
        $allowed = array_flip(self::ALLOWED_COMPETITION_IDS);

        return isset($allowed[(int) ($fixture['competition']['id'] ?? 0)]);
    }

    private function providerQuotaError(mixed $body): bool
    {
        if (! is_array($body)) {
            return false;
        }

        $errors = $body['errors'] ?? null;

        if (! is_array($errors) || $errors === []) {
            return false;
        }

        foreach ($errors as $key => $value) {
            if ((string) $key === 'plan') {
                continue;
            }

            if (in_array((string) $key, ['rateLimit', 'requests'], true)) {
                return true;
            }

            if (is_string($value) && preg_match('/rate limit|request limit|too many requests/i', $value) === 1) {
                return true;
            }
        }

        return false;
    }

    private function providerLimitIsDaily(mixed $body): bool
    {
        if (! is_array($body) || ! is_array($body['errors'] ?? null)) {
            return false;
        }

        foreach ($body['errors'] as $value) {
            if (is_string($value) && preg_match('/\b(day|daily)\b|per day|for the day/i', $value) === 1) {
                return true;
            }
        }

        return false;
    }

    private function saturateQuotaFromProvider(mixed $body): void
    {
        $minuteKey = 'api-football:quota:minute:'.now()->format('YmdHi');
        $dayKey = 'api-football:quota:'.now()->toDateString();
        $daily = $this->providerLimitIsDaily($body);

        try {
            $this->store()->withoutOverlapping('api-football:quota', function () use ($minuteKey, $dayKey, $daily): void {
                $this->store()->put($minuteKey, self::MINUTE_LIMIT, now()->addMinute()->startOfMinute());

                if ($daily) {
                    $this->store()->put($dayKey, self::DAILY_LIMIT, now()->endOfDay());
                }
            }, 10, 5);
        } catch (LockTimeoutException|QueryException) {
            // A exceção 429 ainda sobe e interrompe a liquidação.
        }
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
        $primary = [];
        $extra = [];

        foreach ($fixtures as $fixture) {
            $competitionId = (int) ($fixture['competition']['id'] ?? 0);

            if (isset($allowedIds[$competitionId])) {
                $primary[] = $fixture;

                continue;
            }

            if (($fixture['status'] ?? '') === 'live') {
                $extra[] = $fixture;
            }
        }

        $rest = [];
        $live = [];

        foreach ($primary as $fixture) {
            if (($fixture['status'] ?? '') === 'live') {
                $live[] = $fixture;

                continue;
            }

            $rest[] = $fixture;
        }

        if ($live === []) {
            array_push($live, ...$extra);
        }

        return array_merge($rest, array_slice($live, 0, self::LIVE_LIMIT));
    }

    /**
     * O minuto da API é o do instante da consulta. O retrato de hoje fica em
     * cache, então o relógio soma o tempo decorrido desde essa consulta.
     *
     * @param  list<array<string, mixed>>  $fixtures
     * @return list<array<string, mixed>>
     */
    private function withLiveClock(array $fixtures, string $key): array
    {
        $today = now(self::FIXTURE_TIMEZONE)->toDateString();

        if (! str_ends_with($key, $today)) {
            return $fixtures;
        }

        $fallback = $this->cachedObservation($key);

        foreach ($fixtures as $index => $fixture) {
            if (($fixture['status'] ?? '') !== 'live') {
                continue;
            }

            if (is_string($fixture['clocked_at'] ?? null) && $fixture['clocked_at'] !== '') {
                continue;
            }

            if ($fallback !== null) {
                $fixtures[$index]['clocked_at'] = $fallback;
            }
        }

        return $fixtures;
    }

    private function cachedObservation(string $key): ?string
    {
        try {
            $row = DB::table('cache')->where('key', config('cache.prefix').$key)->first();
        } catch (QueryException) {
            return null;
        }

        if ($row === null || ! is_numeric($row->expiration ?? null)) {
            return null;
        }

        $observed = (int) $row->expiration - (30 * 60);

        if ($observed > now()->getTimestamp()) {
            return null;
        }

        return \Illuminate\Support\Carbon::createFromTimestamp($observed)->toIso8601String();
    }

    /**
     * @param  list<array<string, mixed>>  $fixtures
     * @return list<array<string, mixed>>
     */
    private function uniqueFixtures(array $fixtures): array
    {
        $unique = [];

        foreach ($fixtures as $fixture) {
            $unique[(int) ($fixture['id'] ?? 0)] = $fixture;
        }

        return array_values($unique);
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
     * @param  list<array<string, mixed>>  $fixtures
     * @return list<array<string, mixed>>
     */
    private function refreshLiveScores(array $fixtures): array
    {
        $ids = [];

        foreach ($fixtures as $fixture) {
            if (($fixture['status'] ?? '') !== 'live') {
                continue;
            }

            $id = (int) ($fixture['id'] ?? 0);

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if ($ids === []) {
            return $fixtures;
        }

        $current = $this->store()->get('api-football:quota:'.now()->toDateString(), 0);
        $used = is_numeric($current) ? (int) $current : 0;

        if ($used >= self::LIVE_SCORE_QUOTA_STOP) {
            return $fixtures;
        }

        $seconds = $used >= self::LIVE_SCORE_SLOW_FROM
            ? self::LIVE_SCORE_SLOW_SECONDS
            : self::LIVE_SCORE_SECONDS;

        try {
            $fresh = $this->remember(
                'api-football:live-scores',
                now()->addSeconds($seconds),
                'fixtures',
                ['live' => 'all'],
                fn (array $response): array => $this->mapFixtures($response),
                8,
                false,
            );
        } catch (ApiFootballException) {
            return $fixtures;
        }

        $liveById = [];

        foreach ($fresh as $row) {
            if (! is_array($row) || ($row['status'] ?? '') !== 'live') {
                continue;
            }

            $id = (int) ($row['id'] ?? 0);

            if ($id > 0) {
                $liveById[$id] = $row;
            }
        }

        $seen = [];

        foreach ($fixtures as $index => $fixture) {
            $id = (int) ($fixture['id'] ?? 0);

            if ($id > 0) {
                $seen[$id] = true;
            }

            if (($fixture['status'] ?? '') !== 'live') {
                continue;
            }

            $row = $liveById[$id] ?? null;

            if (! is_array($row)) {
                $fixtures[$index]['status'] = 'finished';

                continue;
            }

            $fixtures[$index]['status'] = $row['status'];
            $fixtures[$index]['minute'] = $row['minute'];
            $fixtures[$index]['phase'] = $row['phase'];
            $fixtures[$index]['score'] = $row['score'];
            $fixtures[$index]['clocked_at'] = $row['clocked_at'];
        }

        foreach ($liveById as $id => $row) {
            if (! isset($seen[$id])) {
                $fixtures[] = $row;
            }
        }

        return $fixtures;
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
        $mappedStatus = $this->mapStatus($status);
        $minute = null;
        $phase = null;

        if ($mappedStatus === 'live' && is_array($fixture['status'] ?? null)) {
            $minute = $this->mapScore($fixture['status']['elapsed'] ?? null);
            $phase = $this->mapPhase($status);
        }

        return [
            'id' => (int) $fixture['id'],
            'kickoff' => (string) $fixture['date'],
            'status' => $mappedStatus,
            'minute' => $minute,
            'phase' => $phase,
            'clocked_at' => $mappedStatus === 'live' ? now()->toIso8601String() : null,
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
        $this->rememberOddsCoverage($response);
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

    /**
     * @param  array<int, mixed>  $response
     */
    private function rememberOddsCoverage(array $response): void
    {
        $coverage = [];

        foreach ($response as $item) {
            if (! is_array($item)) {
                continue;
            }

            $league = $item['league'] ?? null;

            if (! is_array($league) || ! isset($league['id']) || ! is_numeric($league['id'])) {
                continue;
            }

            $id = (int) $league['id'];

            if (! in_array($id, self::ALLOWED_COMPETITION_IDS, true)) {
                continue;
            }

            $flag = $this->currentSeasonOdds($item['seasons'] ?? null);

            if (is_bool($flag)) {
                $coverage[$id] = $flag;
            }
        }

        try {
            $this->store()->put(self::ODDS_COVERAGE_KEY, $coverage, now()->addDay());
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }
    }

    private function currentSeasonOdds(mixed $seasons): ?bool
    {
        if (! is_array($seasons)) {
            return null;
        }

        foreach ($seasons as $season) {
            if (! is_array($season) || ($season['current'] ?? false) !== true) {
                continue;
            }

            $coverage = $season['coverage'] ?? null;

            if (! is_array($coverage) || ! array_key_exists('odds', $coverage) || ! is_bool($coverage['odds'])) {
                return null;
            }

            return $coverage['odds'];
        }

        return null;
    }

    private function mapPhase(string $short): ?string
    {
        return match ($short) {
            '1H', '2H', 'ET', 'LIVE' => 'play',
            'HT', 'BT' => 'break',
            'INT' => 'interrupted',
            'P' => 'penalties',
            default => null,
        };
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

    /**
     * @return array<int, bool>
     */
    public function oddsCoverage(): array
    {
        try {
            $value = $this->store()->get(self::ODDS_COVERAGE_KEY);
        } catch (QueryException) {
            throw new ApiFootballException('O armazenamento de cache da API não está disponível.', 503);
        }

        if (! is_array($value)) {
            return [];
        }

        $coverage = [];

        foreach ($value as $id => $flag) {
            if (! is_numeric($id) || ! is_bool($flag)) {
                continue;
            }

            $coverage[(int) $id] = $flag;
        }

        return $coverage;
    }

    public function competitionIsAllowed(int $id): bool
    {
        return in_array($id, self::ALLOWED_COMPETITION_IDS, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function oddsCatalog(): array
    {
        return $this->pull('odds/bets', [], 15, true, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function oddsMappingPage(int $page): array
    {
        $this->assertFreePage($page);

        return $this->pull('odds/mapping', ['page' => (string) $page], 15, true, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function prematchOddsByLeague(int $league, int $season, int $bet, int $page): array
    {
        $this->assertFreePage($page);

        return $this->pull('odds', [
            'league' => (string) $league,
            'season' => (string) $season,
            'bet' => (string) $bet,
            'page' => (string) $page,
        ], 15, true, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function prematchOddsByFixture(int $fixture, int $bet): array
    {
        return $this->pull('odds', [
            'fixture' => (string) $fixture,
            'bet' => (string) $bet,
        ], 8, true, true);
    }

    private function assertFreePage(int $page): void
    {
        if ($page < 1 || $page > 3) {
            throw new \InvalidArgumentException('A página solicitada está fora do plano Free.');
        }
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
