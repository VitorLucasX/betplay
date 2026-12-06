<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\RankedSeasonResult;
use App\Models\Season;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserRankedRating;
use App\Models\Wallet;
use App\Services\Ranked\RankedLadder;
use App\Services\Seasons\SeasonArchive;
use App\Services\Seasons\SeasonCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankedReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_cannot_read_ranked(): void
    {
        $this->getJson('/api/ranked')->assertUnauthorized();
    }

    public function test_an_open_season_counts_its_points_before_anyone_has_a_patent(): void
    {
        $now = CarbonImmutable::now();
        $user = User::factory()->create(['username' => 'ana', 'state' => 'SP', 'avatar' => 'a1']);
        $season = $this->open('TESTE', $now->subDay(), $now->addDay());
        $this->give($user, BetStatus::Won, '2.00', $now->subHour());
        $balance = (string) Wallet::query()->where('user_id', $user->id)->value('balance');

        $data = $this->actingAs($user)->getJson('/api/ranked')->assertOk()->json('data');

        $this->assertNull($data['patent']);
        $this->assertSame($season->id, $data['season']['id']);
        $this->assertSame('ladder', $data['season']['role']);
        $this->assertSame('20.00', $data['points']);
        $this->assertSame(1, $data['settled']);
        $this->assertNull($data['division']);
        $this->assertNull($data['projection']);
        $this->assertSame([], $data['history']);
        $this->assertStringContainsString('Ferro III', $data['notice']);
        $this->assertArrayNotHasKey('balance', $data);
        $this->assertNotSame($balance, $data['points']);
        $this->assertSame('20.00', $this->globalPoints('ana'));
        $this->assertSame(0, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertNull(Season::query()->firstOrFail()->ranked_processed_at);
    }

    public function test_a_placement_season_shows_season_points_without_inventing_a_division(): void
    {
        $now = CarbonImmutable::now();
        $alta = User::factory()->create(['username' => 'alta', 'state' => 'SP', 'avatar' => 'a1']);
        $fora = User::factory()->create(['username' => 'fora', 'state' => 'RJ', 'avatar' => 'a2']);
        $season = $this->role($this->open('Posicionamento', $now->subDays(2), $now->addDay()), 'placement');
        $this->give($alta, BetStatus::Won, '3.00', $now->subHour());
        $this->give($alta, BetStatus::Won, '8.00', $now->subDays(4));
        $this->give($fora, BetStatus::Won, '4.00', $now->subHour());
        $balance = (string) Wallet::query()->where('user_id', $alta->id)->value('balance');

        $data = $this->actingAs($alta)->getJson('/api/ranked')->assertOk()->json('data');

        $this->assertNull($data['patent']);
        $this->assertNull($data['division']);
        $this->assertNull($data['projection']);
        $this->assertNull($data['position']);
        $this->assertSame('placement', $data['season']['role']);
        $this->assertSame($season->id, $data['season']['id']);
        $this->assertFalse($data['season']['frozen']);
        $this->assertSame('30.00', $data['points']);
        $this->assertSame(1, $data['hits']);
        $this->assertSame(1, $data['settled']);
        $this->assertNotSame($balance, $data['points']);
        $this->assertNotSame('110.00', $data['points']);
        $this->assertSame('110.00', $this->globalPoints('alta'));
        $this->assertStringContainsString('posicionamento', $data['notice']);
        $this->assertSame(0, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertNull($season->fresh()->ranked_processed_at);
    }

    public function test_a_ladder_projects_the_division_and_leaves_unranked_players_out(): void
    {
        $now = CarbonImmutable::now();
        $odds = [
            'alfa' => '2.50',
            'beta' => '2.20',
            'gala' => '2.00',
            'delta' => '1.80',
            'echo' => '1.50',
        ];
        $rated = [];

        foreach ($odds as $username => $odd) {
            $user = User::factory()->create(['username' => $username, 'state' => 'SP', 'avatar' => 'a1']);
            UserRankedRating::query()->create([
                'user_id' => $user->id,
                'tier' => RankedLadder::OURO_II,
                'season_id' => null,
            ]);
            $this->give($user, BetStatus::Won, $odd, $now->subHour());
            $rated[$username] = $user;
        }

        $pequena = [];

        foreach (['lia' => '2.00', 'leo' => '1.50'] as $username => $odd) {
            $user = User::factory()->create(['username' => $username, 'state' => 'RJ', 'avatar' => 'a2']);
            UserRankedRating::query()->create([
                'user_id' => $user->id,
                'tier' => RankedLadder::PRATA_III,
                'season_id' => null,
            ]);
            $this->give($user, BetStatus::Won, $odd, $now->subHour());
            $pequena[$username] = $user;
        }

        $fora = User::factory()->create(['username' => 'fora', 'state' => 'MG', 'avatar' => 'a3']);
        $this->give($fora, BetStatus::Won, '9.00', $now->subHour());
        $season = $this->role($this->open('Escada', $now->subDays(2), $now->addDay()), 'ladder');

        $data = $this->actingAs($rated['alfa'])->getJson('/api/ranked')->assertOk()->json('data');

        $this->assertSame('Ouro II', $data['patent']['label']);
        $this->assertSame(2, $data['patent']['division']);
        $this->assertSame('ladder', $data['season']['role']);
        $this->assertSame('25.00', $data['points']);
        $this->assertSame(1, $data['position']);
        $this->assertSame('Ouro II', $data['division']['label']);
        $this->assertSame(5, $data['division']['cohort_size']);
        $this->assertTrue($data['division']['projected']);
        $this->assertSame(['alfa', 'beta', 'gala', 'delta', 'echo'], array_column($data['division']['rows'], 'username'));
        $this->assertSame(RankedLadder::PROMOTED, $data['projection']['movement']);
        $this->assertSame('Ouro I', $data['projection']['to_label']);
        $this->assertSame(RankedLadder::PROMOTED, $data['division']['rows'][0]['projection']);
        $this->assertTrue($data['division']['rows'][0]['you']);
        $this->assertSame(RankedLadder::STAYED, $data['division']['rows'][1]['projection']);
        $this->assertSame(RankedLadder::RELEGATED, $data['division']['rows'][4]['projection']);
        $this->assertSame('Ouro III', $data['division']['rows'][4]['tier_after_label']);
        $this->assertSame(5, $data['division']['rows'][4]['position']);
        $this->assertStringContainsString('projeção', $data['notice']);

        $small = $this->actingAs($pequena['lia'])->getJson('/api/ranked')->assertOk()->json('data');
        $this->assertSame(['lia', 'leo'], array_column($small['division']['rows'], 'username'));
        $this->assertSame(RankedLadder::STAYED, $small['division']['rows'][0]['projection']);
        $this->assertSame(RankedLadder::STAYED, $small['division']['rows'][1]['projection']);
        $this->assertSame('Prata III', $small['projection']['to_label']);

        $outsider = $this->actingAs($fora)->getJson('/api/ranked')->assertOk()->json('data');
        $this->assertNull($outsider['patent']);
        $this->assertNull($outsider['division']);
        $this->assertNull($outsider['projection']);
        $this->assertSame('90.00', $outsider['points']);
        $this->assertStringContainsString('Ferro III', $outsider['notice']);
        $this->assertStringContainsString('não entra', $outsider['notice']);

        $this->assertSame(RankedLadder::OURO_II, (int) UserRankedRating::query()->where('user_id', $rated['alfa']->id)->value('tier'));
        $this->assertSame(RankedLadder::OURO_II, (int) UserRankedRating::query()->where('user_id', $rated['echo']->id)->value('tier'));
        $this->assertSame(7, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertNull($season->fresh()->ranked_processed_at);
        $this->assertNull($season->fresh()->frozen_at);
    }

    public function test_an_open_off_season_does_not_project_a_ladder(): void
    {
        $now = CarbonImmutable::now();
        $rated = User::factory()->create(['username' => 'veterano', 'state' => 'SP', 'avatar' => 'a1']);
        $open = User::factory()->create(['username' => 'novo', 'state' => 'RJ', 'avatar' => 'a2']);
        UserRankedRating::query()->create([
            'user_id' => $rated->id,
            'tier' => RankedLadder::OURO_II,
            'season_id' => null,
        ]);
        $season = $this->role($this->open('Sem ranked', $now->subDay(), $now->addDay()), 'off');
        $this->give($rated, BetStatus::Won, '3.00', $now->subHour());
        $this->give($open, BetStatus::Won, '2.00', $now->subHour());

        $data = $this->actingAs($rated)->getJson('/api/ranked')->assertOk()->json('data');
        $newcomer = $this->actingAs($open)->getJson('/api/ranked')->assertOk()->json('data');

        $this->assertSame('Ouro II', $data['patent']['label']);
        $this->assertSame($season->id, $data['season']['id']);
        $this->assertSame('off', $data['season']['role']);
        $this->assertFalse($data['season']['frozen']);
        $this->assertSame('30.00', $data['points']);
        $this->assertSame(1, $data['settled']);
        $this->assertNull($data['division']);
        $this->assertNull($data['projection']);
        $this->assertNull($data['position']);
        $this->assertSame('Não há competição Ranked ativa nesta temporada.', $data['notice']);
        $this->assertNull($newcomer['patent']);
        $this->assertSame('off', $newcomer['season']['role']);
        $this->assertSame('20.00', $newcomer['points']);
        $this->assertNull($newcomer['division']);
        $this->assertNull($newcomer['projection']);
        $this->assertNull($newcomer['position']);
        $this->assertSame('Não há competição Ranked ativa nesta temporada.', $newcomer['notice']);
        $this->assertSame([], $data['history']);
        $this->assertSame(RankedLadder::OURO_II, (int) UserRankedRating::query()->where('user_id', $rated->id)->value('tier'));
        $this->assertSame(1, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertNull($season->fresh()->frozen_at);
        $this->assertNull($season->fresh()->ranked_processed_at);
    }

    public function test_previous_ranked_seasons_keep_movement_and_division_champions(): void
    {
        $now = CarbonImmutable::now();
        $lia = User::factory()->create(['username' => 'lia', 'state' => 'SP', 'avatar' => 'a1']);
        $leo = User::factory()->create(['username' => 'leo', 'state' => 'RJ', 'avatar' => 'a2']);
        $zeca = User::factory()->create(['username' => 'zeca', 'state' => 'MG', 'avatar' => 'a3']);

        foreach ([$lia, $leo, $zeca] as $user) {
            UserRankedRating::query()->create([
                'user_id' => $user->id,
                'tier' => RankedLadder::OURO_II,
                'season_id' => null,
            ]);
        }

        $season = $this->role($this->open('Escada antiga', $now->subDays(6), $now->subHour()), 'ladder');
        $this->give($lia, BetStatus::Won, '2.00', $now->subDays(2));
        $this->give($leo, BetStatus::Won, '2.00', $now->subDays(2));
        $this->give($zeca, BetStatus::Void, '4.00', $now->subDays(2));

        $this->assertTrue(app(SeasonArchive::class)->close($season, $now));

        $data = $this->actingAs($lia)->getJson('/api/ranked')->assertOk()->json('data');
        $zero = $this->actingAs($zeca)->getJson('/api/ranked')->assertOk()->json('data');

        $this->assertSame('Ouro II', $data['patent']['label']);
        $this->assertNull($data['season']);
        $this->assertNull($data['points']);
        $this->assertNull($data['division']);
        $this->assertCount(1, $data['history']);
        $this->assertSame('Escada antiga', $data['history'][0]['name']);
        $this->assertSame(RankedLadder::OURO_II, $data['history'][0]['tier_before']);
        $this->assertSame(RankedLadder::OURO_II, $data['history'][0]['tier_after']);
        $this->assertSame('Ouro II', $data['history'][0]['patent_before']);
        $this->assertSame('Ouro II', $data['history'][0]['patent_after']);
        $this->assertSame(RankedLadder::STAYED, $data['history'][0]['movement']);
        $this->assertSame('20.00', $data['history'][0]['points']);
        $this->assertSame(1, $data['history'][0]['hits']);
        $this->assertSame(1, $data['history'][0]['settled']);
        $this->assertSame(1, $data['history'][0]['division_position']);
        $this->assertSame(3, $data['history'][0]['cohort_size']);
        $this->assertTrue($data['history'][0]['division_champion']);
        $this->assertSame(['lia', 'leo'], array_column($data['history'][0]['champions'], 'username'));
        $this->assertFalse($zero['history'][0]['division_champion']);
        $this->assertSame(['lia', 'leo'], array_column($zero['history'][0]['champions'], 'username'));
        $this->assertSame('0.00', $zero['history'][0]['points']);
        $this->assertSame(3, $zero['history'][0]['division_position']);
        $this->assertSame(RankedLadder::OURO_II, (int) UserRankedRating::query()->where('user_id', $lia->id)->value('tier'));
        $this->assertSame(3, RankedSeasonResult::query()->count());

        $lia->username = 'lia_nova';
        $lia->avatar = 'photo';
        $lia->state = 'AM';
        $lia->save();
        $again = $this->actingAs($lia)->getJson('/api/ranked')->assertOk()->json('data');
        $this->assertSame('lia', $again['history'][0]['champions'][0]['username']);
        $this->assertSame('a1', $again['history'][0]['champions'][0]['avatar']);
        $this->assertSame('SP', $again['history'][0]['champions'][0]['state']);
    }

    private function open(string $name, CarbonImmutable $startsAt, CarbonImmutable $endsAt): Season
    {
        return app(SeasonCalendar::class)->open($name, null, $startsAt, $endsAt);
    }

    private function role(Season $season, string $role): Season
    {
        $season->ranked_role = $role;
        $season->save();

        return $season->fresh();
    }

    private function give(User $user, BetStatus $ticketStatus, string $odd, CarbonImmutable $settledAt): void
    {
        $ticket = Ticket::query()->create([
            'user_id' => $user->id,
            'stake' => '10.00',
            'total_odd' => $odd,
            'potential_return' => '20.00',
            'status' => $ticketStatus,
            'request_hash' => hash('sha256', $user->id.'|'.$odd.'|'.uniqid('', true)),
            'settled_at' => $settledAt,
        ]);
        $ticket->selections()->create([
            'fixture_id' => 8000 + $ticket->id,
            'competition_id' => 71,
            'competition_name' => 'Serie A',
            'home_team' => 'Casa',
            'away_team' => 'Fora',
            'kickoff' => $settledAt->subHour(),
            'market' => 'result',
            'selection' => 'home',
            'line' => null,
            'odd' => $odd,
            'status' => $ticketStatus,
            'result' => null,
        ]);
    }

    private function globalPoints(string $username): string
    {
        foreach ($this->getJson('/api/ranking')->assertOk()->json('data') as $row) {
            if ($row['username'] === $username) {
                return $row['points'];
            }
        }

        $this->fail('Usuário ausente do ranking.');
    }
}
