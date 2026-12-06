<?php

namespace Tests\Feature;

use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\ApiFootballClient;
use App\Services\ApiFootballException;
use App\Services\Betting\Credits;
use App\Services\Betting\FixtureLookup;
use App\Services\Betting\FixtureQuote;
use App\Services\Betting\PrematchSelectionOdds;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Support\ArrayFixtureLookup;
use Tests\TestCase;

class PrematchOddsTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = 1550224;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.api_football.key' => 'teste',
            'services.api_football.url' => 'https://api.example.test',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-05T12:00:00+00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_prematch_odds_come_from_one_complete_bookmaker(): void
    {
        $half = $this->book(3, 'Betfair', ['Home' => '9.99', 'Draw' => '9.99', 'Away' => '9.99'], '1x2 (1st Half)');
        $winner = $this->book(3, 'Betfair', ['Home' => '1.10', 'Draw' => '5.00', 'Away' => '9.00']);
        $winner['bets'][] = $half['bets'][0];
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(8, 'Bet365', ['Home' => '1.40', 'Draw' => '4.33', 'Away' => '8.50']),
            $winner,
        ])]);

        $quote = app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true);

        $this->assertNotNull($quote);
        $this->assertSame('1.10', $quote->home);
        $this->assertSame('5.00', $quote->draw);
        $this->assertSame('9.00', $quote->away);
        $this->assertSame(3, $quote->bookmakerId);
        $this->assertSame('Betfair', $quote->bookmakerName);
        $this->assertSame('Match Winner', $quote->market);
        $this->assertSame('prematch', $quote->origin);
        $this->assertTrue($quote->isCurrent());
        $this->artisan('odds:refresh')->assertOk();
        $this->assertNoLiveOrFourthPage();
    }

    public function test_bookmaker_prices_are_stored_with_two_decimal_places(): void
    {
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(4, 'Casa', ['Home' => '1.083', 'Draw' => '3.333', 'Away' => '9.5']),
        ])]);

        $quote = app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true);

        $this->assertNotNull($quote);
        $this->assertSame('1.08', $quote->home);
        $this->assertSame('3.33', $quote->draw);
        $this->assertSame('9.50', $quote->away);
    }

    public function test_a_price_that_rounds_to_one_or_below_is_unavailable(): void
    {
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(4, 'Casa', ['Home' => '1.004', 'Draw' => '3.00', 'Away' => '4.00']),
        ])]);

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true));
    }

    public function test_known_lack_of_coverage_does_not_request_odds(): void
    {
        Cache::store('database')->put(ApiFootballClient::ODDS_COVERAGE_KEY, [135 => false], now()->addDay());
        $this->fakeApi();

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true));
        $this->assertNoPriceRequest();
    }

    public function test_a_fixture_missing_from_mapping_has_no_quote(): void
    {
        $this->fakeApi(mapping: [$this->mappingRow(999)]);

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true));
        $this->assertNoPriceRequest();
    }

    public function test_a_market_missing_one_selection_is_unavailable(): void
    {
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(4, 'Casa', ['Home' => '1.40', 'Away' => '8.50']),
        ])]);

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true));
    }

    public function test_no_bookmaker_with_the_three_selections_is_unavailable(): void
    {
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(2, 'Casa A', ['Home' => '1.40', 'Draw' => '3.20']),
            $this->book(9, 'Casa B', ['Home' => '1.50', 'Away' => '6.00']),
        ])]);

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true));
    }

    public function test_an_expired_quote_is_not_used_as_a_fallback(): void
    {
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(4, 'Casa', ['Home' => '1.40', 'Draw' => '3.20', 'Away' => '6.00']),
        ], '2026-12-05T08:00:00+00:00')]);

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true));
        Cache::store('database')->put('api-football:odds:prematch:'.self::FIXTURE, [
            'fixture_id' => self::FIXTURE,
            'home' => '1.40',
            'draw' => '3.20',
            'away' => '6.00',
            'bookmaker_id' => 4,
            'bookmaker_name' => 'Casa',
            'market' => 'Match Winner',
            'updated_at' => '2026-12-05T08:00:00+00:00',
            'origin' => 'prematch',
        ], now()->addHour());

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE));
        $this->assertNull(Cache::store('database')->get('api-football:odds:prematch:'.self::FIXTURE));
    }

    public function test_a_quote_without_an_update_is_unavailable(): void
    {
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(4, 'Casa', ['Home' => '1.40', 'Draw' => '3.20', 'Away' => '6.00']),
        ], null)]);

        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true));
        $this->assertNull(Cache::store('database')->get('api-football:odds:prematch:'.self::FIXTURE));
    }

    public function test_a_quote_is_valid_at_three_hours_and_unavailable_a_second_later(): void
    {
        $update = Carbon::now()->subHours(3)->toIso8601String();
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(4, 'Casa', ['Home' => '1.70', 'Draw' => '3.40', 'Away' => '5.20']),
        ], $update)]);

        $quote = app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true);

        $this->assertNotNull($quote);
        $this->assertSame('1.70', $quote->home);
        Carbon::setTestNow(Carbon::now()->addSecond());
        $this->assertNull(app(PrematchSelectionOdds::class)->quote(self::FIXTURE));
    }

    public function test_a_changed_quote_needs_a_new_key_and_the_old_key_cannot_create_another_ticket(): void
    {
        $this->fakeApi(odds: [$this->oddsItem(self::FIXTURE, [
            $this->book(4, 'Casa', ['Home' => '1.40', 'Draw' => '3.20', 'Away' => '6.00']),
        ])]);
        $user = $this->openAccount();
        $this->bindFixture(self::FIXTURE);
        $shown = app(PrematchSelectionOdds::class)->quote(self::FIXTURE, true);
        $this->assertSame('1.40', $shown?->home);
        $sent = count(Http::recorded());
        Cache::store('database')->put('api-football:odds:prematch:'.self::FIXTURE, [
            'fixture_id' => self::FIXTURE,
            'home' => '1.80',
            'draw' => '3.20',
            'away' => '6.00',
            'bookmaker_id' => 4,
            'bookmaker_name' => 'Casa',
            'market' => 'Match Winner',
            'updated_at' => '2026-12-05T12:00:00+00:00',
            'origin' => 'prematch',
        ], now()->addHour());

        $conflict = $this->postOdd('1.40')->assertConflict();
        $conflict->assertJsonPath('message', 'A cotação mudou. Atualize o cupom antes de confirmar.')
            ->assertJsonPath('odds.0.odd', '1.80')
            ->assertJsonPath('odds.0.bookmaker', 'Casa')
            ->assertJsonPath('odds.0.origin', 'prematch');
        $this->assertCount($sent, Http::recorded());
        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());

        $repeated = $this->postOdd('1.40')->assertConflict();
        $repeated->assertJsonPath('odds.0.odd', '1.80');
        $this->assertSame(0, Ticket::query()->count());

        $reused = $this->postOdd('1.80')->assertConflict();
        $this->assertSame('A chave de idempotência já foi usada em outro bilhete.', $reused->json('message'));
        $this->assertArrayNotHasKey('odds', $reused->json());
        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());

        $created = $this->postOdd('1.80', 'bet-2')->assertCreated();
        $created->assertJsonPath('selections.0.odd', '1.80')
            ->assertJsonPath('selections.0.bookmaker_name', 'Casa')
            ->assertJsonPath('selections.0.odds_origin', 'prematch');
        $this->postOdd('1.80', 'bet-2')->assertOk()->assertJsonPath('id', $created->json('id'));

        $this->assertBalance($user, '2490.00');
        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame(1, WalletEntry::query()->where('ticket_id', $created->json('id'))->count());

        $oldKey = $this->postOdd('1.80')->assertConflict();
        $this->assertSame('A chave de idempotência já foi usada em outro bilhete.', $oldKey->json('message'));
        $this->assertArrayNotHasKey('odds', $oldKey->json());
        $changedAgain = $this->postOdd('1.40', 'bet-2')->assertConflict();
        $this->assertArrayNotHasKey('odds', $changedAgain->json());
        $this->assertBalance($user, '2490.00');
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_a_manipulated_odd_is_rejected_without_a_debit(): void
    {
        $this->fakeApi();
        $user = $this->openAccount();
        $this->bindFixture(self::FIXTURE);

        $this->postOdd('99.00')->assertConflict()
            ->assertJsonPath('odds.0.odd', '1.10');

        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_live_fixture_cannot_be_bet_even_with_a_matching_odd(): void
    {
        Http::preventStrayRequests();
        $user = $this->openAccount();
        $this->bindFixture(self::FIXTURE, 'live', CarbonImmutable::now()->addHour());

        $live = $this->postOdd('1.10')->assertUnprocessable();
        $this->assertSame('A partida já começou.', $live->json('errors')['selections.0.fixture_id'][0]);

        $this->assertCount(0, Http::recorded());
        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_bet_after_kickoff_is_rejected(): void
    {
        Http::preventStrayRequests();
        $user = $this->openAccount();
        $this->bindFixture(self::FIXTURE, 'scheduled', CarbonImmutable::now()->subMinute());

        $started = $this->postOdd('1.10')->assertUnprocessable();
        $this->assertSame('A partida já começou.', $started->json('errors')['selections.0.fixture_id'][0]);

        $this->assertCount(0, Http::recorded());
        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_multiple_with_one_unavailable_selection_is_refused(): void
    {
        $this->fakeApi();
        $user = $this->openAccount();
        $this->app->instance(FixtureLookup::class, new ArrayFixtureLookup([
            self::FIXTURE => $this->scheduled(self::FIXTURE),
            1550225 => $this->scheduled(1550225),
        ]));

        $response = $this->withHeader('Idempotency-Key', 'multi-1')->postJson('/api/tickets', [
            'stake' => '10.00',
            'selections' => [
                ['fixture_id' => self::FIXTURE, 'market' => 'result', 'selection' => 'home', 'odd' => '1.10'],
                ['fixture_id' => 1550225, 'market' => 'result', 'selection' => 'home', 'odd' => '1.10'],
            ],
        ])->assertUnprocessable();
        $this->assertSame(
            'O mercado não está disponível para apostas.',
            $response->json('errors')['selections.1.fixture_id'][0] ?? null,
        );

        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());
        $this->assertSame(0, WalletEntry::query()->where('type', WalletEntryType::StakeDebit)->count());
    }

    public function test_an_odds_api_failure_does_not_create_a_ticket(): void
    {
        $this->fakeApi(oddsStatus: 500);
        $user = $this->openAccount();
        $this->bindFixture(self::FIXTURE);

        $this->postOdd('1.10')->assertStatus(502);
        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_the_daily_limit_rejects_the_bet_without_a_debit(): void
    {
        Cache::store('database')->put('api-football:quota:'.now()->toDateString(), 90, now()->endOfDay());
        Http::preventStrayRequests();
        $user = $this->openAccount();
        $this->bindFixture(self::FIXTURE);

        $this->postOdd('1.10')->assertStatus(429)
            ->assertJsonPath('message', 'Limite diário da API-Football atingido e não há dados em cache.');

        $this->assertCount(0, Http::recorded());
        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_the_minute_limit_rejects_the_bet_without_a_debit(): void
    {
        Cache::store('database')->put(
            'api-football:quota:minute:'.now()->format('YmdHi'),
            8,
            now()->addMinute(),
        );
        Http::preventStrayRequests();
        $user = $this->openAccount();
        $this->bindFixture(self::FIXTURE);

        $this->postOdd('1.10')->assertStatus(429)
            ->assertJsonPath('message', 'Limite por minuto da API-Football atingido.');

        $this->assertCount(0, Http::recorded());
        $this->assertBalance($user, '2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_the_odds_ceiling_does_not_spend_the_id_reserve(): void
    {
        Cache::store('database')->put('api-football:quota:'.now()->toDateString(), 10, now()->endOfDay());
        Cache::store('database')->put('api-football:quota:odds:'.now()->toDateString(), 8, now()->endOfDay());
        Http::fake([
            '*' => Http::response([
                'errors' => [],
                'response' => [$this->apiFixture(1001)],
            ]),
        ]);

        $this->assertNotNull(app(ApiFootballClient::class)->fixture(1001));

        try {
            app(ApiFootballClient::class)->prematchOddsByFixture(1001, 1);
            $this->fail('A cota de odds deveria impedir a consulta.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }

        $this->assertSame(1, count(Http::recorded()));
        $this->assertSame(11, Cache::store('database')->get('api-football:quota:'.now()->toDateString()));
        $this->assertSame(8, Cache::store('database')->get('api-football:quota:odds:'.now()->toDateString()));

        Cache::store('database')->put('api-football:quota:'.now()->toDateString(), 66, now()->endOfDay());
        $this->assertNotNull(app(ApiFootballClient::class)->fixture(1002));

        try {
            app(ApiFootballClient::class)->prematchOddsByLeague(135, 2026, 1, 1);
            $this->fail('A reserva de lista deveria impedir outra consulta de odds.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
            $this->assertStringContainsString('diário', $exception->getMessage());
        }
    }

    public function test_mapping_stops_at_page_three(): void
    {
        $mapping = [];

        for ($id = 1; $id <= 300; $id++) {
            $mapping[] = $this->mappingRow($id, kickoff: '2026-12-05T08:00:00+00:00');
        }

        $this->fakeApi(mapping: $mapping);
        app(PrematchSelectionOdds::class)->refresh();

        $pages = [];

        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('odds/live', $request->url());

            if (! str_contains($request->url(), 'odds/mapping')) {
                continue;
            }

            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $pages[] = (int) ($query['page'] ?? 0);
        }

        $this->assertSame([1, 2, 3], $pages);
        $this->expectException(InvalidArgumentException::class);
        app(ApiFootballClient::class)->oddsMappingPage(4);
    }

    public function test_the_board_shows_real_prematch_odds(): void
    {
        $this->fakeApi(board: $this->apiFixture(self::FIXTURE));

        $this->getJson('/api/fixtures')->assertOk()
            ->assertJsonPath('data.0.id', self::FIXTURE)
            ->assertJsonPath('data.0.betting', 'open')
            ->assertJsonPath('data.0.odds.origin', 'prematch')
            ->assertJsonPath('data.0.odds.home', '1.10')
            ->assertJsonPath('data.0.odds.bookmaker.name', 'Betfair')
            ->assertJsonPath('data.0.odds.market', 'Match Winner');
        $this->assertNoLiveOrFourthPage();

        foreach (Http::recorded() as [$request]) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';

            if (str_ends_with($path, '/odds/bets')) {
                $this->assertSame('', (string) parse_url($request->url(), PHP_URL_QUERY));
            }
        }
    }

    public function test_the_board_stays_up_when_the_odds_api_fails(): void
    {
        $this->fakeApi(board: $this->apiFixture(self::FIXTURE), oddsStatus: 500);

        $this->getJson('/api/fixtures')->assertOk()
            ->assertJsonPath('data.0.id', self::FIXTURE)
            ->assertJsonPath('data.0.status', 'scheduled')
            ->assertJsonPath('data.0.odds', null)
            ->assertJsonPath('data.0.betting', 'unavailable');

        $this->getJson('/api/fixtures')->assertOk()
            ->assertJsonPath('data.0.betting', 'unavailable');

        $oddsCalls = 0;

        foreach (Http::recorded() as [$request]) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';

            if (preg_match('#/odds$#', $path) === 1) {
                $oddsCalls++;
            }
        }

        $this->assertSame(1, $oddsCalls);
    }

    public function test_a_live_match_stays_on_the_board_without_a_price(): void
    {
        $this->fakeApi(board: $this->apiFixture(self::FIXTURE, '1H', '2026-12-05T11:00:00+00:00', elapsed: 70));

        $this->getJson('/api/fixtures')->assertOk()
            ->assertJsonPath('data.0.status', 'live')
            ->assertJsonPath('data.0.minute', 70)
            ->assertJsonPath('data.0.score.home', 2)
            ->assertJsonPath('data.0.betting', 'closed')
            ->assertJsonPath('data.0.odds', null);
    }

    public function test_odds_queries_put_imminent_matches_ahead_of_lower_league_ids(): void
    {
        $this->fakeApi(mapping: [
            $this->mappingRow(301, 39, '2026-12-07T18:00:00+00:00'),
            $this->mappingRow(302, 135, '2026-12-05T18:00:00+00:00'),
            $this->mappingRow(303, 61, '2026-12-10T18:00:00+00:00'),
        ], odds: [
            $this->oddsItem(301, [$this->book(4, 'Casa', ['Home' => '1.40', 'Draw' => '3.20', 'Away' => '6.00'])]),
            $this->oddsItem(302, [$this->book(4, 'Casa', ['Home' => '1.50', 'Draw' => '3.20', 'Away' => '6.00'])]),
            $this->oddsItem(303, [$this->book(4, 'Casa', ['Home' => '1.60', 'Draw' => '3.20', 'Away' => '6.00'])]),
        ]);

        app(PrematchSelectionOdds::class)->refresh();

        $this->assertSame([135, 39, 61], $this->leagueOrder());
        $this->assertNoLiveOrFourthPage();
    }

    public function test_later_competitions_rotate_by_utc_day_and_a_finished_page_is_not_repeated(): void
    {
        $mapping = [
            $this->mappingRow(401, 140, '2026-12-08T18:00:00+00:00'),
            $this->mappingRow(402, 78, '2026-12-08T20:00:00+00:00'),
        ];
        $odds = [
            $this->oddsItem(401, [$this->book(4, 'Casa', ['Home' => '1.40', 'Draw' => '3.20', 'Away' => '6.00'])]),
            $this->oddsItem(402, [$this->book(4, 'Casa', ['Home' => '1.70', 'Draw' => '3.20', 'Away' => '6.00'])]),
        ];
        $this->fakeApi(mapping: $mapping, odds: $odds);

        app(PrematchSelectionOdds::class)->refresh();
        $this->assertSame([140, 78], $this->leagueOrder());

        app(PrematchSelectionOdds::class)->refresh();
        $this->assertSame([140, 78], $this->leagueOrder());

        Carbon::setTestNow(Carbon::parse('2026-12-06T11:00:00+00:00'));
        app(PrematchSelectionOdds::class)->refresh();

        $this->assertSame([140, 78, 78, 140], $this->leagueOrder());
    }

    public function test_a_full_odds_page_continues_on_the_next_page_without_repeating_the_first(): void
    {
        $filler = [];

        for ($id = 1; $id <= 10; $id++) {
            $filler[] = $this->oddsItem(9000 + $id, [
                $this->book(4, 'Casa', ['Home' => '1.40', 'Draw' => '3.20', 'Away' => '6.00']),
            ]);
        }

        $this->fakeApi(mapping: [
            $this->mappingRow(self::FIXTURE, 135, '2026-12-08T18:00:00+00:00'),
        ], odds: $filler);

        app(PrematchSelectionOdds::class)->refresh();

        $this->assertSame([1, 2], $this->oddsPages());

        $recorded = count(Http::recorded());
        app(PrematchSelectionOdds::class)->refresh();

        $this->assertCount($recorded, Http::recorded());
    }

    private function openAccount(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    private function bindFixture(int $id, string $status = 'scheduled', ?CarbonImmutable $kickoff = null): void
    {
        $this->app->instance(FixtureLookup::class, new ArrayFixtureLookup([
            $id => $this->scheduled($id, $status, $kickoff),
        ]));
    }

    private function scheduled(int $id, string $status = 'scheduled', ?CarbonImmutable $kickoff = null): FixtureQuote
    {
        return new FixtureQuote(
            id: $id,
            status: $status,
            kickoff: $kickoff ?? CarbonImmutable::now()->addHours(5),
            competitionId: 135,
            competitionName: 'Serie A',
            homeTeam: 'Inter',
            awayTeam: 'Milan',
        );
    }

    private function postOdd(string $odd, string $key = 'bet-1'): \Illuminate\Testing\TestResponse
    {
        return $this->withHeader('Idempotency-Key', $key)->postJson('/api/tickets', [
            'stake' => '10.00',
            'selections' => [[
                'fixture_id' => self::FIXTURE,
                'market' => 'result',
                'selection' => 'home',
                'odd' => $odd,
            ]],
        ]);
    }

    private function assertBalance(User $user, string $expected): void
    {
        $this->assertSame($expected, Credits::canonical($user->wallet()->firstOrFail()->balance));
    }

    private function assertNoLiveOrFourthPage(): void
    {
        foreach (Http::recorded() as [$request]) {
            $this->assertStringNotContainsString('odds/live', $request->url());
            $this->assertStringNotContainsString('page=4', $request->url());
        }
    }

    /**
     * @return list<int>
     */
    private function leagueOrder(): array
    {
        $leagues = [];

        foreach (Http::recorded() as [$request]) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';

            if (preg_match('#/odds$#', $path) !== 1) {
                continue;
            }

            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            if (isset($query['league'])) {
                $leagues[] = (int) $query['league'];
            }
        }

        return $leagues;
    }

    /**
     * @return list<int>
     */
    private function oddsPages(): array
    {
        $pages = [];

        foreach (Http::recorded() as [$request]) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';

            if (preg_match('#/odds$#', $path) !== 1) {
                continue;
            }

            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $pages[] = (int) ($query['page'] ?? 0);
        }

        return $pages;
    }

    private function assertNoPriceRequest(): void
    {
        foreach (Http::recorded() as [$request]) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
            $this->assertSame(0, preg_match('#/odds$#', $path), $request->url());
        }
    }

    /**
     * @param  list<array<string, mixed>>|null  $mapping
     * @param  list<array<string, mixed>>|null  $odds
     * @param  array<string, mixed>|null  $board
     */
    private function fakeApi(?array $mapping = null, ?array $odds = null, int $oddsStatus = 200, ?array $board = null): void
    {
        $mapping ??= [$this->mappingRow(self::FIXTURE)];
        $odds ??= [$this->oddsItem(self::FIXTURE, [
            $this->book(8, 'Bet365', ['Home' => '1.40', 'Draw' => '4.33', 'Away' => '8.50']),
            $this->book(3, 'Betfair', ['Home' => '1.10', 'Draw' => '5.00', 'Away' => '9.00']),
        ])];

        Http::preventStrayRequests();
        Http::fake(function ($request) use ($mapping, $odds, $oddsStatus, $board) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            if (str_contains($path, 'odds/live')) {
                return Http::response(['errors' => ['live' => 'blocked'], 'response' => []], 500);
            }

            if (str_ends_with($path, '/odds/bets')) {
                return Http::response(['errors' => [], 'response' => [
                    ['id' => 1, 'name' => 'Match Winner'],
                    ['id' => 13, 'name' => '1x2 (1st Half)'],
                ]]);
            }

            if (str_ends_with($path, '/odds/mapping')) {
                $page = (int) ($query['page'] ?? 1);
                $chunks = array_chunk($mapping, 100);

                return Http::response([
                    'errors' => [],
                    'paging' => ['current' => $page, 'total' => 40],
                    'response' => array_values($chunks[$page - 1] ?? []),
                ]);
            }

            if (preg_match('#/odds$#', $path) === 1) {
                if ($oddsStatus !== 200) {
                    return Http::response('falha', $oddsStatus);
                }

                return Http::response(['errors' => [], 'response' => $odds]);
            }

            if (str_contains($path, 'fixtures')) {
                $date = (string) ($query['date'] ?? '');

                if ($board !== null && $date === '2026-12-05') {
                    return Http::response(['errors' => [], 'response' => [$board]]);
                }

                return Http::response([
                    'errors' => ['plan' => 'Free plans do not have access to this date'],
                    'response' => [],
                ]);
            }

            return Http::response(['errors' => [], 'response' => []], 200);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function mappingRow(int $id, int $league = 135, string $kickoff = '2026-12-06T17:00:00+00:00'): array
    {
        return [
            'league' => ['id' => $league, 'season' => 2026],
            'fixture' => ['id' => $id, 'date' => $kickoff],
            'update' => '2026-12-05T12:00:00+00:00',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $books
     * @return array<string, mixed>
     */
    private function oddsItem(int $id, array $books, ?string $update = '2026-12-05T12:00:00+00:00'): array
    {
        $item = [
            'fixture' => ['id' => $id],
            'bookmakers' => $books,
        ];

        if ($update !== null) {
            $item['update'] = $update;
        }

        return $item;
    }

    /**
     * @param  array<string, string>  $prices
     * @return array<string, mixed>
     */
    private function book(int $id, string $name, array $prices, string $market = 'Match Winner'): array
    {
        $values = [];

        foreach ($prices as $label => $odd) {
            $values[] = ['value' => $label, 'odd' => $odd];
        }

        return [
            'id' => $id,
            'name' => $name,
            'bets' => [[
                'id' => 1,
                'name' => $market,
                'values' => $values,
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function apiFixture(int $id, string $short = 'NS', ?string $kickoff = null, int $league = 135, ?int $elapsed = null): array
    {
        $live = $short === '1H';

        return [
            'fixture' => [
                'id' => $id,
                'date' => $kickoff ?? '2026-12-06T17:00:00+00:00',
                'status' => ['short' => $short, 'elapsed' => $elapsed],
            ],
            'league' => ['id' => $league, 'name' => 'Serie A', 'country' => 'Italy'],
            'teams' => [
                'home' => ['id' => 1, 'name' => 'Inter'],
                'away' => ['id' => 2, 'name' => 'Milan'],
            ],
            'goals' => ['home' => $live ? 2 : null, 'away' => $live ? 0 : null],
            'score' => [
                'halftime' => ['home' => null, 'away' => null],
                'fulltime' => ['home' => null, 'away' => null],
                'extratime' => ['home' => null, 'away' => null],
                'penalty' => ['home' => null, 'away' => null],
            ],
        ];
    }
}
