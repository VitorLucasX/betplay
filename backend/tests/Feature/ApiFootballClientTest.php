<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ApiFootballClient;
use App\Services\ApiFootballException;
use App\Services\Betting\ApiFootballFixtureLookup;
use App\Services\Betting\ApiFootballResultLookup;
use App\Services\Betting\CancelTicket;
use App\Services\Betting\FixtureLookup;
use App\Services\Betting\OfficialFixture;
use App\Services\Betting\PlaceTicket;
use App\Services\Betting\SelectionOdds;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Tests\Support\FixedSelectionOdds;
use Tests\TestCase;

class ApiFootballClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.api_football.key' => 'teste',
            'services.api_football.url' => 'https://api.example.test',
        ]);
    }

    public function test_two_settlement_lookups_inside_ninety_seconds_use_one_request(): void
    {
        Http::fake([
            '*' => Http::response($this->body($this->item(1001, 'NS'))),
        ]);
        $lookup = app(ApiFootballResultLookup::class);

        $first = $lookup->find(1001);
        $second = $lookup->find(1001);

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame('wait', $first->action);
        $this->assertSame('wait', $second->action);
        Http::assertSentCount(1);
    }

    public function test_a_final_decision_stays_cached_for_six_hours(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        Http::fake([
            '*' => Http::response($this->body($this->item(1001, 'FT', [2, 0], [2, 0], winner: [true, false]))),
        ]);
        $lookup = app(ApiFootballResultLookup::class);

        $this->assertSame('grade', $lookup->find(1001)?->action);
        $this->travel(5)->hours();
        $this->travel(59)->minutes();
        $this->assertSame('grade', $lookup->find(1001)?->action);
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->assertSame('grade', $lookup->find(1001)?->action);
        Http::assertSentCount(2);
    }

    public function test_a_waiting_decision_is_fetched_again_after_ninety_seconds(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));
        Http::fake([
            '*' => Http::response($this->body($this->item(1001, '1H', [1, 0], [1, 0]))),
        ]);
        $lookup = app(ApiFootballResultLookup::class);

        $this->assertSame('wait', $lookup->find(1001)?->action);
        $this->travel(89)->seconds();
        $this->assertSame('wait', $lookup->find(1001)?->action);
        Http::assertSentCount(1);

        $this->travel(2)->seconds();
        $this->assertSame('wait', $lookup->find(1001)?->action);
        Http::assertSentCount(2);
    }

    public function test_the_fixture_cache_keeps_the_fields_needed_to_settle(): void
    {
        $item = $this->item(1001, 'AET', [1, 0], [2, 0], winner: [true, false]);
        $item['score']['extratime'] = ['home' => 2, 'away' => 0];
        $item['score']['penalty'] = ['home' => 4, 'away' => 3];
        Http::fake([
            '*' => Http::response($this->body($item)),
        ]);

        $decision = app(ApiFootballResultLookup::class)->find(1001);
        $cached = Cache::store('database')->get('api-football:fixture:1001');

        $this->assertNotNull($decision);
        $this->assertSame('grade', $decision->action);
        $this->assertSame('AET', $decision->short);
        $this->assertSame(1, $decision->home);
        $this->assertSame(0, $decision->away);
        $this->assertIsArray($cached);
        $this->assertSame('AET', $cached['short']);
        $this->assertSame('finished', $cached['status']);
        $this->assertSame(1, $cached['regulation']['home']);
        $this->assertSame(0, $cached['regulation']['away']);
        $this->assertSame(2, $cached['goals']['home']);
        $this->assertSame(2, $cached['extratime']['home']);
        $this->assertSame(0, $cached['extratime']['away']);
        $this->assertSame(4, $cached['penalty']['home']);
        $this->assertSame(3, $cached['penalty']['away']);
        $this->assertTrue($cached['winner']['home']);
        $this->assertFalse($cached['winner']['away']);
        $this->assertSame('grade', OfficialFixture::decide($cached)->action);
        Http::assertSentCount(1);
    }

    public function test_a_date_query_fills_the_fixture_cache_and_settlement_reuses_it(): void
    {
        Http::fake([
            '*' => Http::response($this->body($this->item(
                1001,
                'FT',
                [2, 0],
                [2, 0],
                '2026-06-15T15:00:00+00:00',
                [true, false],
            ))),
        ]);

        app(ApiFootballClient::class)->fixtures();
        $sent = Http::recorded()->count();
        $cached = Cache::store('database')->get('api-football:fixture:1001');

        $this->assertIsArray($cached);
        $this->assertSame('FT', $cached['short']);
        $this->assertSame(2, $cached['regulation']['home']);
        $this->assertSame(0, $cached['regulation']['away']);

        $decision = app(ApiFootballResultLookup::class)->find(1001);

        $this->assertNotNull($decision);
        $this->assertSame('grade', $decision->action);
        $this->assertSame(2, $decision->home);
        $this->assertSame(0, $decision->away);
        $this->assertSame($sent, Http::recorded()->count());
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'date=')
            && ! str_contains($request->url(), 'id='));
    }

    public function test_placing_a_bet_does_not_reuse_the_fixture_cache(): void
    {
        Http::fake([
            '*' => Http::response($this->body($this->openItem(1557496))),
        ]);
        app(ApiFootballClient::class)->fixture(1557496);
        $this->assertSame(1, Http::recorded()->count());
        $this->app->instance(SelectionOdds::class, new FixedSelectionOdds([
            1557496 => ['home' => '1.50', 'draw' => '1.50', 'away' => '1.50'],
        ]));

        $user = User::factory()->create();
        app(PlaceTicket::class)->place($user, '10.00', [[
            'fixture_id' => 1557496,
            'market' => 'result',
            'selection' => 'home',
            'odd' => '1.50',
        ]], 'direct-place-1');

        $this->assertSame(2, Http::recorded()->count());
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'id=1557496'));
    }

    public function test_cancelling_a_bet_does_not_reuse_the_fixture_cache(): void
    {
        Http::fake([
            '*' => Http::response($this->body($this->openItem(1557496))),
        ]);
        app(ApiFootballClient::class)->fixture(1557496);
        $this->app->instance(SelectionOdds::class, new FixedSelectionOdds([
            1557496 => ['home' => '1.50', 'draw' => '1.50', 'away' => '1.50'],
        ]));
        $user = User::factory()->create();
        $ticket = app(PlaceTicket::class)->place($user, '10.00', [[
            'fixture_id' => 1557496,
            'market' => 'result',
            'selection' => 'home',
            'odd' => '1.50',
        ]], 'direct-cancel-1');
        $sent = Http::recorded()->count();

        app(CancelTicket::class)->cancel($user, $ticket->id);

        $this->assertSame($sent + 1, Http::recorded()->count());
        $this->assertInstanceOf(ApiFootballFixtureLookup::class, app(FixtureLookup::class));
    }

    public function test_list_queries_stop_at_the_daily_reserve_and_id_queries_continue(): void
    {
        Cache::store('database')->put(
            'api-football:quota:'.now()->toDateString(),
            66,
            now()->endOfDay(),
        );
        Http::fake([
            '*' => Http::response($this->body($this->item(1001, 'NS'))),
        ]);
        $client = app(ApiFootballClient::class);

        try {
            $client->competitions();
            $this->fail('As competições não deveriam consumir a reserva.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }

        try {
            $client->fixtures();
            $this->fail('O quadro não deveria consumir a reserva.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }

        Http::assertNothingSent();
        $this->assertNotNull($client->fixture(1001));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'id=1001'));
    }

    public function test_the_board_keeps_the_last_copy_when_the_daily_reserve_is_reached(): void
    {
        $today = now('America/Sao_Paulo')->toDateString();
        Cache::store('database')->put(
            'api-football:quota:'.now()->toDateString(),
            66,
            now()->endOfDay(),
        );
        Cache::store('database')->put('api-football:fixtures:'.$today.':last', [[
            'id' => 10,
            'kickoff' => now()->addHour()->toIso8601String(),
            'status' => 'scheduled',
            'competition' => ['id' => 39, 'name' => 'Premier League'],
            'home' => ['name' => 'Tottenham'],
            'away' => ['name' => 'Fulham'],
        ]], now()->addDay());
        Http::fake();

        $fixtures = app(ApiFootballClient::class)->fixtures();

        Http::assertNothingSent();
        $this->assertSame(10, $fixtures[0]['id']);
    }

    public function test_list_queries_stop_at_six_per_minute_and_id_queries_continue(): void
    {
        Cache::store('database')->put(
            'api-football:quota:minute:'.now()->format('YmdHi'),
            6,
            now()->addMinute(),
        );
        Http::fake([
            '*' => Http::response($this->body($this->item(1001, 'NS'))),
        ]);
        $client = app(ApiFootballClient::class);

        try {
            $client->fixtures();
            $this->fail('O quadro passou de 6 requisições no minuto.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }

        Http::assertNothingSent();
        $this->assertNotNull($client->fixture(1001));
        Http::assertSentCount(1);
    }

    public function test_the_daily_ceiling_still_stops_an_id_query(): void
    {
        Cache::store('database')->put(
            'api-football:quota:'.now()->toDateString(),
            90,
            now()->endOfDay(),
        );
        Http::fake();

        try {
            app(ApiFootballClient::class)->fixture(1001);
            $this->fail('A consulta por ID passou de 90 requisições.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }

        Http::assertNothingSent();
    }

    public function test_finished_matches_stay_off_the_board(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'live=all')) {
                return Http::response($this->body($this->item(
                    2002,
                    '1H',
                    goals: [0, 1],
                    kickoff: now()->subMinutes(20)->toIso8601String(),
                    league: [128, 'Liga Profesional', 'Argentina'],
                )));
            }

            return Http::response($this->bodyMany([
                $this->item(1001, 'FT', [2, 0], [2, 0], kickoff: now()->subHours(3)->toIso8601String()),
                $this->openItem(1002),
                $this->item(2001, 'FT', [1, 1], [1, 1], kickoff: now()->subHours(2)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
                $this->item(2002, '1H', goals: [0, 0], kickoff: now()->subMinutes(20)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
            ]));
        });

        $ids = array_column(app(ApiFootballClient::class)->fixtures(), 'id');

        $this->assertNotContains(1001, $ids);
        $this->assertContains(1002, $ids);
        $this->assertContains(2002, $ids);
        $this->assertNotContains(2001, $ids);
    }

    public function test_a_foreign_live_match_fills_the_board_when_the_allowed_leagues_are_quiet(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        Http::fake([
            '*' => Http::response($this->bodyMany([
                $this->openItem(1001),
                $this->item(2002, '1H', kickoff: now()->subMinutes(30)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
                $this->item(2003, 'NS', kickoff: now()->addHours(2)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
            ])),
        ]);

        $ids = array_column(app(ApiFootballClient::class)->fixtures(), 'id');

        $this->assertContains(1001, $ids);
        $this->assertContains(2002, $ids);
        $this->assertNotContains(2003, $ids);
        $this->assertSame(1, count(array_filter($ids, fn (int $id): bool => $id === 2002)));
    }

    public function test_a_foreign_live_match_stays_when_an_allowed_league_is_already_live(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        Http::fake([
            '*' => Http::response($this->bodyMany([
                $this->item(1001, '2H', kickoff: now()->subHour()->toIso8601String()),
                $this->item(2002, '1H', kickoff: now()->subMinutes(20)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
            ])),
        ]);

        $ids = array_column(app(ApiFootballClient::class)->fixtures(), 'id');

        $this->assertContains(1001, $ids);
        $this->assertContains(2002, $ids);
    }

    public function test_the_live_feed_keeps_every_match_past_the_home_highlight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        $items = [$this->openItem(1001)];

        foreach ([2002, 2003, 2004, 2005, 2006] as $offset => $id) {
            $items[] = $this->item(
                $id,
                '1H',
                kickoff: now()->subMinutes(40 - $offset)->toIso8601String(),
                league: [128, 'Liga Profesional', 'Argentina'],
            );
        }

        Http::fake([
            '*' => Http::response($this->bodyMany($items)),
        ]);

        $fixtures = app(ApiFootballClient::class)->fixtures();
        $live = array_values(array_filter(
            $fixtures,
            fn (array $row): bool => ($row['status'] ?? '') === 'live',
        ));

        $this->assertCount(5, $live);
        $this->assertSame([2002, 2003, 2004, 2005, 2006], array_column($live, 'id'));
        $this->assertSame('play', $live[0]['phase']);
        $this->assertContains(1001, array_column($fixtures, 'id'));
    }

    public function test_a_finished_live_match_is_replaced_by_the_next_live_match(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'live=all')) {
                return Http::response($this->bodyMany([
                    $this->item(2003, '1H', goals: [0, 2], kickoff: now()->subMinutes(18)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
                    $this->item(2004, '2H', goals: [1, 0], kickoff: now()->subMinutes(70)->toIso8601String(), league: [239, 'Liga BetPlay', 'Colombia']),
                ]));
            }

            return Http::response($this->bodyMany([
                $this->openItem(1001),
                $this->item(2002, '2H', goals: [1, 1], kickoff: now()->subMinutes(100)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
            ]));
        });

        $fixtures = app(ApiFootballClient::class)->fixtures();
        $live = array_values(array_filter(
            $fixtures,
            fn (array $row): bool => ($row['status'] ?? '') === 'live',
        ));

        $this->assertSame([2003, 2004], array_column($live, 'id'));
        $this->assertNotContains(2002, array_column($fixtures, 'id'));
        $this->assertContains(1001, array_column($fixtures, 'id'));
        $this->assertSame(0, $this->liveScore($fixtures, 2003)['home']);
        $this->assertSame(2, $this->liveScore($fixtures, 2003)['away']);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'live=all'));
    }

    public function test_a_finished_foreign_match_gives_way_to_a_live_allowed_league(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'live=all')) {
                return Http::response($this->bodyMany([
                    $this->item(1008, '2H', goals: [2, 1], kickoff: now()->subMinutes(80)->toIso8601String()),
                    $this->item(2003, '1H', goals: [0, 0], kickoff: now()->subMinutes(12)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
                ]));
            }

            return Http::response($this->bodyMany([
                $this->openItem(1001),
                $this->item(2002, '2H', goals: [1, 0], kickoff: now()->subMinutes(100)->toIso8601String(), league: [128, 'Liga Profesional', 'Argentina']),
            ]));
        });

        $ids = array_column(app(ApiFootballClient::class)->fixtures(), 'id');

        $this->assertContains(1008, $ids);
        $this->assertContains(1001, $ids);
        $this->assertContains(2003, $ids);
        $this->assertNotContains(2002, $ids);
    }

    public function test_halftime_resumes_before_the_settlement_reserve(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        Http::fake(function ($request) {
            $live = str_contains($request->url(), 'live=all');

            return Http::response($this->body($this->item(
                2002,
                $live ? '2H' : 'HT',
                goals: [1, 1],
                kickoff: now()->subMinutes(70)->toIso8601String(),
                league: [128, 'Liga Profesional', 'Argentina'],
            )));
        });
        $client = app(ApiFootballClient::class);
        $client->fixtures();
        $sent = Http::recorded()->count();

        $this->travel(31)->seconds();
        Cache::store('database')->put('api-football:quota:'.now()->toDateString(), 75, now()->endOfDay());
        $row = collect($client->fixtures())->firstWhere('id', 2002);

        $this->assertSame($sent + 1, Http::recorded()->count());
        $this->assertIsArray($row);
        $this->assertSame('play', $row['phase']);
        $this->assertSame(37, $row['minute']);
        $this->assertSame(1, $row['score']['home']);
    }

    public function test_live_refresh_stops_when_the_settlement_reserve_is_reached(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        Http::fake(function ($request) {
            $live = str_contains($request->url(), 'live=all');

            return Http::response($this->body($this->item(
                2002,
                $live ? '2H' : 'HT',
                goals: [1, 1],
                kickoff: now()->subMinutes(70)->toIso8601String(),
                league: [128, 'Liga Profesional', 'Argentina'],
            )));
        });
        $client = app(ApiFootballClient::class);
        $client->fixtures();
        $sent = Http::recorded()->count();

        $this->travel(31)->seconds();
        Cache::store('database')->put('api-football:quota:'.now()->toDateString(), 88, now()->endOfDay());
        $row = collect($client->fixtures())->firstWhere('id', 2002);

        $this->assertSame($sent, Http::recorded()->count());
        $this->assertIsArray($row);
        $this->assertSame('break', $row['phase']);
    }

    public function test_live_scores_replace_the_stale_snapshot_and_stay_cached(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 21:00:00', 'America/Sao_Paulo'));
        $kickoff = now()->subMinutes(70)->toIso8601String();
        Http::fake(function ($request) use ($kickoff) {
            $live = str_contains($request->url(), 'live=all');

            return Http::response($this->body($this->item(
                2002,
                '2H',
                goals: $live ? [1, 1] : [1, 0],
                kickoff: $kickoff,
                league: [128, 'Liga Profesional', 'Argentina'],
            )));
        });
        $client = app(ApiFootballClient::class);

        $first = $client->fixtures();
        $sent = Http::recorded()->count();
        $score = $this->liveScore($first, 2002);

        $this->assertSame(1, $score['home']);
        $this->assertSame(1, $score['away']);

        $second = $client->fixtures();

        $this->assertSame($sent, Http::recorded()->count());
        $this->assertSame(1, $this->liveScore($second, 2002)['away']);
    }

    public function test_board_cache_ttl_follows_the_distance_from_today(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'America/Sao_Paulo'));
        Http::fake([
            '*' => Http::response($this->body($this->openItem(1001))),
        ]);

        app(ApiFootballClient::class)->fixtures();

        $today = '2026-06-15';
        $this->assertBetween($this->remainingSeconds('api-football:fixtures:'.$today), 29 * 60, 30 * 60);
        $this->assertBetween($this->remainingSeconds('api-football:fixtures:2026-06-16'), 3 * 3600 - 5, 3 * 3600);
        $this->assertBetween($this->remainingSeconds('api-football:fixtures:2026-06-17'), 12 * 3600 - 5, 12 * 3600);
        Http::assertSentCount(6);

        $this->travel(31)->minutes();
        app(ApiFootballClient::class)->fixtures();
        $dates = Http::recorded()->slice(6)->map(function (array $pair): string {
            parse_str((string) parse_url($pair[0]->url(), PHP_URL_QUERY), $query);

            return (string) ($query['date'] ?? '');
        })->all();

        $this->assertSame([$today, '2026-06-21', '2026-06-22'], array_values($dates));
    }

    public function test_cached_responses_keep_cancellation_abandonment_suspension_and_awarded_rules(): void
    {
        $now = CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC');
        $this->travelTo($now);
        $recent = $now->subHour()->toIso8601String();
        $old = $now->subHours(80)->toIso8601String();
        $cases = [
            1001 => ['short' => 'CANC', 'fulltime' => [1, 0], 'goals' => [1, 0], 'kickoff' => $recent, 'action' => 'void'],
            1002 => ['short' => 'ABD', 'fulltime' => [null, null], 'goals' => [null, null], 'kickoff' => $recent, 'action' => 'void'],
            1003 => ['short' => 'SUSP', 'fulltime' => [2, 0], 'goals' => [2, 0], 'kickoff' => $old, 'action' => 'wait'],
            1004 => ['short' => 'AWD', 'fulltime' => [2, 1], 'goals' => [2, 1], 'kickoff' => $old, 'winner' => [true, false], 'action' => 'grade'],
            1005 => ['short' => 'AWD', 'fulltime' => [null, null], 'goals' => [3, 0], 'kickoff' => $recent, 'winner' => [true, false], 'action' => 'wait'],
            1006 => ['short' => 'WO', 'fulltime' => [null, null], 'goals' => [null, null], 'kickoff' => $old, 'winner' => [false, true], 'action' => 'void'],
        ];
        Http::fake(function ($request) use ($cases) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $id = (int) ($query['id'] ?? 0);
            $case = $cases[$id];

            return Http::response($this->body($this->item(
                $id,
                $case['short'],
                $case['fulltime'],
                $case['goals'],
                $case['kickoff'],
                $case['winner'] ?? null,
            )));
        });
        $lookup = app(ApiFootballResultLookup::class);

        foreach ($cases as $id => $case) {
            $decision = $lookup->find($id);
            $this->assertNotNull($decision);
            $this->assertSame($case['action'], $decision->action, $case['short']);
            $this->assertSame($case['short'], $decision->short);
            $this->assertSame($case['action'], $lookup->find($id)?->action, $case['short']);
        }

        Http::assertSentCount(count($cases));
    }

    public function test_concurrent_shared_lookups_send_one_request_while_the_cache_is_filling(): void
    {
        $directory = storage_path('framework');
        $sqlite = $directory.'/api-football-'.uniqid('', true).'.sqlite';
        $counter = $directory.'/api-football-'.uniqid('', true).'.count';
        file_put_contents($sqlite, '');
        file_put_contents($counter, '');

        try {
            config([
                'database.connections.api_football_cache' => [
                    'driver' => 'sqlite',
                    'database' => $sqlite,
                    'prefix' => '',
                    'foreign_key_constraints' => false,
                    'busy_timeout' => 5000,
                    'journal_mode' => 'WAL',
                ],
                'cache.stores.database.connection' => 'api_football_cache',
                'cache.stores.database.lock_connection' => 'api_football_cache',
            ]);
            DB::purge('api_football_cache');
            Schema::connection('api_football_cache')->create('cache', function ($table): void {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration')->index();
            });
            Schema::connection('api_football_cache')->create('cache_locks', function ($table): void {
                $table->string('key')->primary();
                $table->string('owner');
                $table->bigInteger('expiration')->index();
            });
            Cache::purge('database');

            $environment = [];

            foreach (array_merge($_SERVER, $_ENV) as $key => $value) {
                if (is_string($key) && is_scalar($value)) {
                    $environment[$key] = (string) $value;
                }
            }

            $environment['APP_ENV'] = 'testing';
            $environment['DB_CONNECTION'] = 'sqlite';
            $environment['DB_DATABASE'] = ':memory:';
            $environment['DB_URL'] = '';
            $environment['API_FOOTBALL_KEY'] = 'teste';

            Http::preventStrayRequests();
            Http::fake(function () use ($counter) {
                file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);

                return Http::response($this->body($this->item(1557496, 'NS')));
            });

            $running = Process::path(base_path())
                ->timeout(40)
                ->env($environment)
                ->start([PHP_BINARY, base_path('tests/Support/fetch_shared_fixture.php'), $sqlite, $counter]);

            $deadline = microtime(true) + 20;

            while (microtime(true) < $deadline && trim((string) file_get_contents($counter)) === '') {
                usleep(50_000);
            }

            $this->assertNotSame('', trim((string) file_get_contents($counter)), $running->errorOutput());
            $fixture = app(ApiFootballClient::class)->fixture(1557496);
            $result = $running->wait();

            $this->assertTrue($result->successful(), $result->errorOutput().$result->output());
            $this->assertNotNull($fixture);
            $this->assertSame(1557496, $fixture['id']);
            $this->assertSame(1, substr_count((string) file_get_contents($counter), '1'));
        } finally {
            @unlink($sqlite);
            @unlink($sqlite.'-wal');
            @unlink($sqlite.'-shm');
            @unlink($counter);
        }
    }

    /**
     * @param  array{0: int|null, 1: int|null}|null  $fulltime
     * @param  array{0: int|null, 1: int|null}|null  $goals
     * @param  array{0: bool|null, 1: bool|null}|null  $winner
     * @return array<string, mixed>
     */
    private function item(
        int $id,
        string $short,
        ?array $fulltime = null,
        ?array $goals = null,
        ?string $kickoff = null,
        ?array $winner = null,
        ?array $league = null,
    ): array {
        $fulltime ??= [null, null];
        $goals ??= $fulltime;
        $winner ??= [null, null];
        $league ??= [39, 'Premier League', 'England'];

        return [
            'fixture' => [
                'id' => $id,
                'date' => $kickoff ?? '2026-12-20T18:00:00+00:00',
                'status' => ['short' => $short, 'elapsed' => $short === '1H' || $short === '2H' ? 37 : null],
            ],
            'league' => ['id' => $league[0], 'name' => $league[1], 'country' => $league[2]],
            'teams' => [
                'home' => ['id' => 1, 'name' => 'Tottenham', 'winner' => $winner[0]],
                'away' => ['id' => 2, 'name' => 'Fulham', 'winner' => $winner[1]],
            ],
            'goals' => ['home' => $goals[0], 'away' => $goals[1]],
            'score' => [
                'halftime' => ['home' => null, 'away' => null],
                'fulltime' => ['home' => $fulltime[0], 'away' => $fulltime[1]],
                'extratime' => ['home' => null, 'away' => null],
                'penalty' => ['home' => null, 'away' => null],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function openItem(int $id): array
    {
        return $this->item($id, 'NS', kickoff: now()->addHours(5)->toIso8601String());
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function body(array $item): array
    {
        return $this->bodyMany([$item]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function bodyMany(array $items): array
    {
        return [
            'errors' => [],
            'response' => $items,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $fixtures
     * @return array{home: int|null, away: int|null}
     */
    private function liveScore(array $fixtures, int $id): array
    {
        foreach ($fixtures as $fixture) {
            if ((int) ($fixture['id'] ?? 0) !== $id) {
                continue;
            }

            $score = $fixture['score'] ?? null;
            $this->assertIsArray($score);

            return [
                'home' => $score['home'],
                'away' => $score['away'],
            ];
        }

        $this->fail('Partida ao vivo ausente.');
    }

    private function remainingSeconds(string $key): int
    {
        $row = DB::table('cache')->where('key', config('cache.prefix').$key)->first();
        $this->assertNotNull($row, $key);

        return (int) $row->expiration - now()->getTimestamp();
    }

    private function assertBetween(int $value, int $min, int $max): void
    {
        $this->assertGreaterThanOrEqual($min, $value);
        $this->assertLessThanOrEqual($max, $value);
    }
}
