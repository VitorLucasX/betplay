<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\AchievementUnlock;
use App\Models\Season;
use App\Models\SeasonStanding;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\Achievements\AchievementUnlocker;
use App\Services\Betting\Credits;
use App\Services\Seasons\SeasonArchive;
use App\Services\Seasons\SeasonCalendar;
use App\Services\Seasons\SeasonScheduleException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonTest extends TestCase
{
    use RefreshDatabase;

    public function test_there_is_no_season_until_one_is_opened(): void
    {
        $this->getJson('/api/seasons')
            ->assertOk()
            ->assertJsonPath('data.current', null)
            ->assertJsonPath('data.upcoming', null)
            ->assertJsonPath('data.history', []);
    }

    public function test_a_scheduled_season_ignores_settlements_before_the_start(): void
    {
        $now = CarbonImmutable::now();
        $user = User::factory()->create(['username' => 'ana']);
        $season = $this->open('Abertura', $now->addDay(), $now->addDays(10));
        $this->give($user, BetStatus::Won, [
            ['odd' => '2.00', 'status' => BetStatus::Won],
        ], $now);

        $this->getJson('/api/seasons/'.$season->id)
            ->assertOk()
            ->assertJsonPath('data.season.status', 'agendada')
            ->assertJsonPath('data.season.frozen', false)
            ->assertJsonPath('data.season.champions', [])
            ->assertJsonPath('data.ranking.0.username', 'ana')
            ->assertJsonPath('data.ranking.0.points', '0.00')
            ->assertJsonPath('data.ranking.0.settled', 0)
            ->assertJsonPath('data.ranking.0.rate', null);

        $this->assertSame('20.00', $this->globalPoints('ana'));
    }

    public function test_an_active_season_uses_the_ranking_rule_only_inside_the_window(): void
    {
        $now = CarbonImmutable::now();
        $start = $now->subDays(3);
        $end = $now->addDays(4);
        $user = User::factory()->create(['username' => 'ana', 'state' => 'SP']);
        $season = $this->open('Temporada', $start, $end);
        $entries = WalletEntry::query()->count();
        $balance = Credits::canonical($user->wallet()->firstOrFail()->balance);

        $this->give($user, BetStatus::Won, [
            ['odd' => '1.22', 'status' => BetStatus::Won],
            ['odd' => '3.40', 'status' => BetStatus::Won],
        ], $now->subDay());
        $this->give($user, BetStatus::Lost, [
            ['odd' => '2.00', 'status' => BetStatus::Lost],
        ], $now->subHours(12));
        $this->give($user, BetStatus::Void, [
            ['odd' => '4.00', 'status' => BetStatus::Void],
        ], $now->subHours(6));
        $this->give($user, BetStatus::Won, [
            ['odd' => '2.00', 'status' => BetStatus::Won],
            ['odd' => '3.00', 'status' => BetStatus::Void],
        ], $now->subHours(3));
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
        ], $start);
        $this->give($user, BetStatus::Won, [
            ['odd' => '5.00', 'status' => BetStatus::Won],
        ], $start->subMinute());
        $this->give($user, BetStatus::Won, [
            ['odd' => '2.00', 'status' => BetStatus::Won],
        ], $end);
        $this->give($user, BetStatus::Won, [
            ['odd' => '4.00', 'status' => BetStatus::Won],
        ], null);
        $this->give($user, BetStatus::Pending, [
            ['odd' => '8.00', 'status' => BetStatus::Won],
        ], null);
        $this->give($user, BetStatus::Cancelled, [
            ['odd' => '9.00', 'status' => BetStatus::Won],
        ], null);

        $response = $this->actingAs($user)->getJson('/api/seasons/'.$season->id)->assertOk();
        $row = $response->json('data.ranking.0');

        $this->assertSame('em_andamento', $response->json('data.season.status'));
        $this->assertSame('ana', $row['username']);
        $this->assertSame('SP', $row['state']);
        $this->assertSame('81.20', $row['points']);
        $this->assertSame(4, $row['hits']);
        $this->assertSame(7, $row['settled']);
        $this->assertSame('57.14', $row['rate']);
        $this->assertTrue($row['you']);
        $this->assertSame('191.20', $this->globalPoints('ana'));
        $this->assertSame($entries, WalletEntry::query()->count());
        $this->assertSame($balance, Credits::canonical($user->wallet()->firstOrFail()->balance));
        $this->assertStringNotContainsString($user->email, (string) $response->getContent());
    }

    public function test_state_ranking_ties_and_search_keep_the_official_position(): void
    {
        $now = CarbonImmutable::now();
        $ana = User::factory()->create(['username' => 'ana', 'state' => 'SP']);
        $bia = User::factory()->create(['username' => 'bia', 'state' => 'SP']);
        $caio = User::factory()->create(['username' => 'caio', 'state' => 'RJ']);
        User::factory()->create(['username' => 'duda']);
        $season = $this->open('Estados', $now->subDay(), $now->addDay());
        $this->give($ana, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]], $now);
        $this->give($bia, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]], $now);
        $this->give($caio, BetStatus::Won, [['odd' => '1.50', 'status' => BetStatus::Won]], $now);

        $general = $this->getJson('/api/seasons/'.$season->id)->assertOk()->json('data.ranking');
        $byName = [];

        foreach ($general as $row) {
            $byName[$row['username']] = $row;
        }

        $this->assertSame(1, $byName['ana']['position']);
        $this->assertSame(1, $byName['bia']['position']);
        $this->assertSame(3, $byName['caio']['position']);
        $this->assertSame(4, $byName['duda']['position']);
        $this->assertSame('0.00', $byName['duda']['points']);
        $this->assertSame(0, $byName['duda']['settled']);
        $this->assertNull($byName['duda']['rate']);

        $saoPaulo = $this->getJson('/api/seasons/'.$season->id.'?state=sp')->assertOk();
        $saoPaulo->assertJsonPath('data.state', 'SP');
        $names = array_column($saoPaulo->json('data.ranking'), 'username');
        $this->assertSame(['ana', 'bia'], $names);
        $this->assertSame(1, $saoPaulo->json('data.ranking.0.position'));
        $this->assertSame(1, $saoPaulo->json('data.ranking.1.position'));

        $found = $this->getJson('/api/seasons/'.$season->id.'?q=Caio')->assertOk()->json('data.ranking');
        $this->assertCount(1, $found);
        $this->assertSame('caio', $found[0]['username']);
        $this->assertSame(3, $found[0]['position']);
        $this->assertSame('ana', $saoPaulo->json('data.season.champions.0.username'));
        $this->assertSame('bia', $saoPaulo->json('data.season.champions.1.username'));
        $this->assertSame('ana', $this->getJson('/api/seasons/'.$season->id.'?state=RJ')->json('data.season.champions.0.username'));

        $this->getJson('/api/seasons/'.$season->id.'?state=XX')->assertUnprocessable()->assertJsonValidationErrors(['state']);
        $this->getJson('/api/seasons/999999')->assertNotFound();
    }

    public function test_closing_freezes_the_final_table_and_a_second_close_is_idempotent(): void
    {
        $now = CarbonImmutable::now();
        $start = $now->subDays(10);
        $end = $now->subDay();
        $ana = User::factory()->create(['username' => 'ana', 'state' => 'SP', 'avatar' => 'a1']);
        $bia = User::factory()->create(['username' => 'bia', 'state' => 'RJ']);
        $season = $this->open('Encerrada', $start, $end, 'Tabela final.');
        $this->give($ana, BetStatus::Won, [['odd' => '2.50', 'status' => BetStatus::Won]], $end->subDay());
        $this->give($bia, BetStatus::Lost, [['odd' => '3.00', 'status' => BetStatus::Lost]], $end->subHours(2));
        $entries = WalletEntry::query()->count();
        $balance = Credits::canonical($ana->wallet()->firstOrFail()->balance);

        $this->assertSame(1, app(SeasonArchive::class)->closeDue($now));
        $this->assertSame($entries, WalletEntry::query()->count());
        $this->assertNotNull($season->fresh()->frozen_at);
        $standings = SeasonStanding::query()->where('season_id', $season->id)->count();

        $ana->forceFill(['username' => 'ana_nova', 'state' => 'RJ'])->save();
        $this->give($ana, BetStatus::Won, [['odd' => '9.00', 'status' => BetStatus::Won]], $end->subHours(3));
        User::factory()->create(['username' => 'caio']);
        $this->assertFalse(app(SeasonArchive::class)->close($season->fresh(), $now));
        $this->assertSame(0, app(SeasonArchive::class)->closeDue($now));
        $this->assertSame($standings, SeasonStanding::query()->where('season_id', $season->id)->count());

        $response = $this->getJson('/api/seasons/'.$season->id)->assertOk();
        $response->assertJsonPath('data.season.status', 'encerrada');
        $response->assertJsonPath('data.season.frozen', true);
        $response->assertJsonPath('data.season.champions.0.username', 'ana');
        $response->assertJsonPath('data.season.champions.0.points', '25.00');
        $response->assertJsonPath('data.season.runners_up', []);
        $names = array_column($response->json('data.ranking'), 'username');
        $this->assertContains('ana', $names);
        $this->assertNotContains('ana_nova', $names);
        $this->assertNotContains('caio', $names);

        $row = collect($response->json('data.ranking'))->firstWhere('username', 'ana');
        $this->assertSame('25.00', $row['points']);
        $this->assertSame('SP', $row['state']);
        $this->assertSame('a1', $row['avatar']);

        $saoPaulo = array_column($this->getJson('/api/seasons/'.$season->id.'?state=SP')->json('data.ranking'), 'username');
        $rio = array_column($this->getJson('/api/seasons/'.$season->id.'?state=RJ')->json('data.ranking'), 'username');
        $this->assertContains('ana', $saoPaulo);
        $this->assertNotContains('ana', $rio);
        $this->assertSame('115.00', $this->globalPoints('ana_nova'));
        $this->assertSame($balance, Credits::canonical($ana->wallet()->firstOrFail()->balance));

        $history = $this->getJson('/api/seasons')->assertOk();
        $history->assertJsonPath('data.current', null);
        $history->assertJsonPath('data.history.0.id', $season->id);
        $history->assertJsonPath('data.history.0.champions.0.username', 'ana');
        $this->assertStringNotContainsString($ana->email, (string) $history->getContent());
    }

    public function test_a_scoreless_closed_season_has_no_champion(): void
    {
        $now = CarbonImmutable::now();
        User::factory()->create(['username' => 'duda']);
        $season = $this->open('Sem pontos', $now->subDays(4), $now->subDay());
        app(SeasonArchive::class)->closeDue($now);

        $this->getJson('/api/seasons/'.$season->id)
            ->assertOk()
            ->assertJsonPath('data.season.champions', [])
            ->assertJsonPath('data.season.runners_up', [])
            ->assertJsonPath('data.season.third_place', [])
            ->assertJsonPath('data.ranking.0.points', '0.00')
            ->assertJsonPath('data.ranking.0.position', 1);
    }

    public function test_closed_seasons_award_each_title_once_and_ignore_an_open_race(): void
    {
        $now = CarbonImmutable::now();
        $open = $this->open('Corrida', $now->subDay(), $now->addDay());
        $champion = User::factory()->create(['username' => 'ana']);
        $tied = User::factory()->create(['username' => 'bia']);
        $third = User::factory()->create(['username' => 'caio']);
        $participant = User::factory()->create(['username' => 'duda']);
        $absent = User::factory()->create(['username' => 'eli']);
        $this->give($champion, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]], $now);
        $this->give($tied, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]], $now);
        $this->give($third, BetStatus::Won, [['odd' => '1.50', 'status' => BetStatus::Won]], $now);
        $this->give($participant, BetStatus::Lost, [['odd' => '3.00', 'status' => BetStatus::Lost]], $now);

        app(AchievementUnlocker::class)->evaluate($champion->id);
        $this->assertNotContains('campeao-temporada', $this->codes($champion));
        $this->assertNotContains('podio-temporada', $this->codes($champion));
        $this->assertNotContains('participacao-temporada', $this->codes($champion));

        $closed = $this->open('Final', $now->subDays(8), $now->subDays(2));
        $this->give($champion, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]], $now->subDays(3));
        $this->give($tied, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]], $now->subDays(3));
        $this->give($third, BetStatus::Won, [['odd' => '1.20', 'status' => BetStatus::Won]], $now->subDays(4));
        $this->give($participant, BetStatus::Void, [['odd' => '6.00', 'status' => BetStatus::Void]], $now->subDays(4));

        app(SeasonArchive::class)->closeDue($now);
        $this->assertNull($open->fresh()->frozen_at);
        $this->assertNotNull($closed->fresh()->frozen_at);

        app(AchievementUnlocker::class)->evaluate($champion->id);
        app(AchievementUnlocker::class)->evaluate($tied->id);
        app(AchievementUnlocker::class)->evaluate($third->id);
        app(AchievementUnlocker::class)->evaluate($participant->id);
        app(AchievementUnlocker::class)->evaluate($absent->id);
        app(AchievementUnlocker::class)->evaluate($champion->id);

        $this->assertSame(['campeao-temporada', 'participacao-temporada', 'podio-temporada'], $this->codes($champion));
        $this->assertSame(['campeao-temporada', 'participacao-temporada', 'podio-temporada'], $this->codes($tied));
        $this->assertSame(['participacao-temporada', 'podio-temporada'], $this->codes($third));
        $this->assertSame(['participacao-temporada'], $this->codes($participant));
        $this->assertSame([], $this->codes($absent));
        $this->assertSame(1, AchievementUnlock::query()->where('user_id', $champion->id)->where('code', 'campeao-temporada')->count());
        $this->assertSame(
            $closed->ends_at->utc()->format('Y-m-d H:i:s'),
            AchievementUnlock::query()->where('user_id', $champion->id)->where('code', 'campeao-temporada')->firstOrFail()->unlocked_at->utc()->format('Y-m-d H:i:s'),
        );
    }

    public function test_seasons_are_managed_from_the_backend_and_closed_results_have_no_write_route(): void
    {
        $this->artisan('seasons:create', [
            'name' => 'Inverno',
            'starts_at' => '2026-08-01 00:00:00',
            'ends_at' => '2026-09-01 00:00:00',
            '--description' => 'Janela de agosto',
        ])->assertSuccessful();

        $season = Season::query()->firstOrFail();
        $this->assertSame('2026-08-01 03:00:00', $season->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-01 03:00:00', $season->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('Janela de agosto', $season->description);

        $this->artisan('seasons:create', [
            'name' => 'Cruzada',
            'starts_at' => '2026-08-15 00:00:00',
            'ends_at' => '2026-09-15 00:00:00',
        ])->assertFailed();

        $this->expectException(SeasonScheduleException::class);
        app(SeasonCalendar::class)->open(
            'Outra',
            null,
            CarbonImmutable::parse('2026-08-20 00:00:00', 'UTC'),
            CarbonImmutable::parse('2026-08-25 00:00:00', 'UTC'),
        );
    }

    public function test_closed_season_routes_reject_changes_and_the_close_command_is_idempotent(): void
    {
        $now = CarbonImmutable::now();
        $season = $this->open('Fechada', $now->subDays(6), $now->subHour());
        User::factory()->create();

        $this->postJson('/api/seasons', ['name' => 'Nova'])->assertMethodNotAllowed();
        $this->patchJson('/api/seasons/'.$season->id, ['name' => 'Trocada'])->assertMethodNotAllowed();
        $this->deleteJson('/api/seasons/'.$season->id)->assertMethodNotAllowed();

        $this->artisan('seasons:close')->assertSuccessful()->expectsOutputToContain('Temporadas encerradas: 1.');
        $this->artisan('seasons:close')->assertSuccessful()->expectsOutputToContain('Temporadas encerradas: 0.');
        $this->assertSame('Fechada', $season->fresh()->name);
        $this->artisan('schedule:list')->assertSuccessful()->expectsOutputToContain('seasons:close');
    }

    /**
     * @param  list<array{odd: string, status: BetStatus}>  $selections
     */
    private function give(User $user, BetStatus $ticketStatus, array $selections, ?CarbonImmutable $settledAt): void
    {
        $scored = in_array($ticketStatus, [BetStatus::Won, BetStatus::Lost, BetStatus::Void], true);
        $ticket = Ticket::query()->create([
            'user_id' => $user->id,
            'stake' => '10.00',
            'total_odd' => '2.00',
            'potential_return' => '20.00',
            'status' => $ticketStatus,
            'request_hash' => hash('sha256', $user->id.'|'.$ticketStatus->value.'|'.spl_object_id($user).'|'.uniqid('', true)),
            'settled_at' => $scored ? $settledAt : null,
            'cancelled_at' => $ticketStatus === BetStatus::Cancelled ? CarbonImmutable::now() : null,
        ]);

        foreach ($selections as $index => $selection) {
            $ticket->selections()->create([
                'fixture_id' => 1000 + $index + $ticket->id,
                'competition_id' => 71,
                'competition_name' => 'Serie A',
                'home_team' => 'Casa',
                'away_team' => 'Fora',
                'kickoff' => CarbonImmutable::now()->subHour(),
                'market' => 'result',
                'selection' => 'home',
                'line' => null,
                'odd' => $selection['odd'],
                'status' => $selection['status'],
                'result' => null,
            ]);
        }
    }

    private function open(string $name, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?string $description = null): Season
    {
        return app(SeasonCalendar::class)->open($name, $description, $startsAt, $endsAt);
    }

    private function globalPoints(string $username): string
    {
        $board = $this->getJson('/api/ranking')->assertOk()->json('data');

        foreach ($board as $row) {
            if ($row['username'] === $username) {
                return $row['points'];
            }
        }

        $this->fail('Usuário ausente do ranking.');
    }

    /**
     * @return list<string>
     */
    private function codes(User $user): array
    {
        $codes = AchievementUnlock::query()
            ->where('user_id', $user->id)
            ->whereIn('code', ['campeao-temporada', 'podio-temporada', 'participacao-temporada'])
            ->orderBy('code')
            ->pluck('code')
            ->all();

        return array_values($codes);
    }
}
