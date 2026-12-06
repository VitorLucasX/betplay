<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RankedPresenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_profile_and_rankings_show_the_patent_without_changing_order(): void
    {
        $now = CarbonImmutable::now();
        $odds = [
            'alfa' => ['odd' => '2.50', 'state' => 'SP'],
            'beta' => ['odd' => '2.20', 'state' => 'SP'],
            'gala' => ['odd' => '2.00', 'state' => 'RJ'],
            'delta' => ['odd' => '1.80', 'state' => 'RJ'],
            'echo' => ['odd' => '1.50', 'state' => 'RJ'],
        ];
        $rated = [];

        foreach ($odds as $username => $profile) {
            $user = User::factory()->create([
                'username' => $username,
                'email' => $username.'@example.com',
                'state' => $profile['state'],
                'avatar' => 'a1',
            ]);
            UserRankedRating::query()->create([
                'user_id' => $user->id,
                'tier' => RankedLadder::OURO_II,
                'season_id' => null,
            ]);
            $this->give($user, BetStatus::Won, $profile['odd'], $now->subDays(2));
            $rated[$username] = $user;
        }

        $fora = User::factory()->create([
            'username' => 'fora',
            'email' => 'fora@example.com',
            'state' => 'SP',
            'avatar' => 'a2',
        ]);
        $this->give($fora, BetStatus::Won, '5.00', $now->subDays(2));
        $vazio = User::factory()->create([
            'username' => 'vazio',
            'email' => 'vazio@example.com',
            'state' => 'SP',
            'avatar' => 'a3',
        ]);
        $season = $this->role($this->open('Escada', $now->subDays(4), $now->subHour()), 'ladder');
        $balance = (string) Wallet::query()->where('user_id', $rated['alfa']->id)->value('balance');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $general = $this->getJson('/api/ranking')->assertOk()->json('data');
        $ratingQueries = array_values(array_filter(
            DB::getQueryLog(),
            fn (array $query): bool => str_contains($query['query'], 'user_ranked_ratings'),
        ));
        DB::disableQueryLog();

        $this->assertCount(1, $ratingQueries);
        $this->assertSame(['fora', 'alfa', 'beta', 'gala', 'delta', 'echo', 'vazio'], array_column($general, 'username'));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($general, 'position'));
        $this->assertSame('50.00', $general[0]['points']);
        $this->assertNull($general[0]['ranked']);
        $this->assertSame('0.00', $general[6]['points']);
        $this->assertNull($general[6]['ranked']);
        $this->assertSame('Ouro II', $general[1]['ranked']['label']);
        $this->assertSame('Ouro', $general[1]['ranked']['patent']);
        $this->assertSame(2, $general[1]['ranked']['division']);
        $this->assertSame(RankedLadder::OURO_II, $general[1]['ranked']['tier']);
        $this->assertArrayNotHasKey('season_id', $general[1]['ranked']);

        $found = $this->getJson('/api/ranking?q=alfa')->assertOk()->json('data');
        $this->assertCount(1, $found);
        $this->assertSame(2, $found[0]['position']);
        $this->assertSame('25.00', $found[0]['points']);
        $this->assertSame('Ouro II', $found[0]['ranked']['label']);

        $saoPaulo = $this->getJson('/api/ranking?state=SP')->assertOk()->json('data');
        $this->assertSame(['fora', 'alfa', 'beta', 'vazio'], array_column($saoPaulo, 'username'));
        $this->assertSame([1, 2, 3, 4], array_column($saoPaulo, 'position'));
        $this->assertNull($saoPaulo[0]['ranked']);
        $this->assertNull($saoPaulo[3]['ranked']);
        $this->assertSame('Ouro II', $saoPaulo[1]['ranked']['label']);

        $rio = $this->getJson('/api/ranking?state=RJ')->assertOk()->json('data');
        $this->assertSame(['gala', 'delta', 'echo'], array_column($rio, 'username'));
        $this->assertSame('Ouro II', $rio[2]['ranked']['label']);

        $profile = $this->getJson('/api/users/'.$rated['alfa']->id.'/profile')->assertOk();
        $data = $profile->json('data');
        $this->assertSame('alfa', $data['username']);
        $this->assertSame('a1', $data['avatar']);
        $this->assertSame('SP', $data['state']);
        $this->assertSame('25.00', $data['points']);
        $this->assertSame(2, $data['position']['general']);
        $this->assertSame(2, $data['position']['state']);
        $this->assertSame(1, $data['selections']['settled']);
        $this->assertSame(1, $data['selections']['hits']);
        $this->assertCount(1, $data['recent']);
        $this->assertSame('Ouro II', $data['ranked']['label']);
        $this->assertSame(['tier', 'patent', 'division', 'label'], array_keys($data['ranked']));
        $this->assertArrayNotHasKey('email', $data);
        $this->assertArrayNotHasKey('password', $data);
        $this->assertArrayNotHasKey('is_admin', $data);
        $this->assertArrayNotHasKey('balance', $data);
        $this->assertArrayNotHasKey('series', $data);
        $this->assertStringNotContainsString('alfa@example.com', $profile->getContent());
        $this->assertStringNotContainsString($balance, $profile->getContent());

        $unranked = $this->getJson('/api/users/'.$fora->id.'/profile')->assertOk()->json('data');
        $this->assertNull($unranked['ranked']);
        $this->assertSame('50.00', $unranked['points']);
        $this->assertSame(1, $unranked['position']['general']);

        $idle = $this->getJson('/api/users/'.$vazio->id.'/profile')->assertOk()->json('data');
        $this->assertNull($idle['ranked']);
        $this->assertSame('0.00', $idle['points']);
        $this->assertSame(7, $idle['position']['general']);
        $this->assertSame([], $idle['recent']);

        $dashboard = $this->actingAs($rated['alfa'])->getJson('/api/me/dashboard')->assertOk()->json('data');
        $this->assertSame('25.00', $dashboard['points']);
        $this->assertArrayNotHasKey('ranked', $dashboard);

        $this->assertTrue(app(SeasonArchive::class)->close($season, $now));

        $after = $this->getJson('/api/ranking')->assertOk()->json('data');
        $this->assertSame(['fora', 'alfa', 'beta', 'gala', 'delta', 'echo', 'vazio'], array_column($after, 'username'));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($after, 'position'));
        $this->assertSame('50.00', $after[0]['points']);
        $this->assertSame('Ferro III', $after[0]['ranked']['label']);
        $this->assertNull($after[6]['ranked']);
        $this->assertSame('Ouro I', $after[1]['ranked']['label']);
        $this->assertSame('Ouro II', $after[2]['ranked']['label']);
        $this->assertSame('Ouro III', $after[5]['ranked']['label']);

        $promoted = $this->getJson('/api/users/'.$rated['alfa']->id.'/profile')->assertOk()->json('data');
        $this->assertSame('Ouro I', $promoted['ranked']['label']);
        $this->assertSame(1, $promoted['ranked']['division']);
        $this->assertSame('25.00', $promoted['points']);
        $this->assertSame(2, $promoted['position']['general']);
        $this->assertCount(1, $promoted['recent']);
        $this->assertSame('a1', $promoted['avatar']);

        $stateAfter = $this->getJson('/api/ranking?state=RJ')->assertOk()->json('data');
        $this->assertSame(['gala', 'delta', 'echo'], array_column($stateAfter, 'username'));
        $this->assertSame('Ouro III', $stateAfter[2]['ranked']['label']);
        $this->assertSame(RankedLadder::OURO_I, (int) UserRankedRating::query()->where('user_id', $rated['alfa']->id)->value('tier'));
        $this->assertSame(RankedLadder::FERRO_III, (int) UserRankedRating::query()->where('user_id', $fora->id)->value('tier'));
        $this->assertNull(UserRankedRating::query()->where('user_id', $vazio->id)->first());

        $stillIdle = $this->getJson('/api/users/'.$vazio->id.'/profile')->assertOk()->json('data');
        $this->assertNull($stillIdle['ranked']);
        $this->assertSame('0.00', $stillIdle['points']);
        $this->assertSame([], $stillIdle['recent']);
    }

    public function test_season_list_shows_the_current_patent_without_reordering(): void
    {
        $now = CarbonImmutable::now();
        $alfa = User::factory()->create(['username' => 'alfa', 'state' => 'SP']);
        $beta = User::factory()->create(['username' => 'beta', 'state' => 'RJ']);
        UserRankedRating::query()->create([
            'user_id' => $alfa->id,
            'tier' => RankedLadder::OURO_II,
            'season_id' => null,
        ]);
        $this->give($beta, BetStatus::Won, '3.00', $now);
        $this->give($alfa, BetStatus::Won, '1.50', $now);
        $season = $this->open('Lista', $now->subHour(), $now->addDay());

        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = $this->getJson('/api/seasons/'.$season->id)->assertOk()->json('data.ranking');
        $ratingQueries = array_values(array_filter(
            DB::getQueryLog(),
            fn (array $query): bool => str_contains($query['query'], 'user_ranked_ratings'),
        ));
        DB::disableQueryLog();

        $this->assertCount(1, $ratingQueries);
        $this->assertSame(['beta', 'alfa'], array_column($rows, 'username'));
        $this->assertSame([1, 2], array_column($rows, 'position'));
        $this->assertSame('30.00', $rows[0]['points']);
        $this->assertNull($rows[0]['ranked']);
        $this->assertSame('15.00', $rows[1]['points']);
        $this->assertSame('Ouro II', $rows[1]['ranked']['label']);
        $this->assertSame('Ouro', $rows[1]['ranked']['patent']);
        $this->assertNull($season->fresh()->frozen_at);
        $this->assertSame('ladder', $season->fresh()->ranked_role);

        $found = $this->getJson('/api/seasons/'.$season->id.'?q=alfa')->assertOk()->json('data.ranking');
        $this->assertCount(1, $found);
        $this->assertSame(2, $found[0]['position']);
        $this->assertSame('Ouro II', $found[0]['ranked']['label']);

        $saoPaulo = $this->getJson('/api/seasons/'.$season->id.'?state=SP')->assertOk()->json('data.ranking');
        $this->assertSame(['alfa'], array_column($saoPaulo, 'username'));
        $this->assertSame(1, $saoPaulo[0]['position']);
        $this->assertSame('Ouro II', $saoPaulo[0]['ranked']['label']);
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
            'fixture_id' => 8100 + $ticket->id,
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
}
