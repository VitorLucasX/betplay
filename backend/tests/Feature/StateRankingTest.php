<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StateRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_state_ranks_only_its_users_and_keeps_zero_scores(): void
    {
        $ana = User::factory()->create(['username' => 'ana', 'state' => 'SP']);
        $bia = User::factory()->create(['username' => 'bia', 'state' => 'SP']);
        $caio = User::factory()->create(['username' => 'caio', 'state' => 'RJ']);
        User::factory()->create(['username' => 'duda', 'state' => null]);
        $this->give($ana, BetStatus::Won, [['odd' => '3.00', 'status' => BetStatus::Won]]);
        $this->give($caio, BetStatus::Won, [['odd' => '3.00', 'status' => BetStatus::Won]]);
        $this->give($bia, BetStatus::Lost, [['odd' => '2.00', 'status' => BetStatus::Lost]]);

        $saoPaulo = $this->getJson('/api/ranking?state=sp')->assertOk();
        $saoPaulo->assertJsonPath('state', 'SP');
        $this->assertSame(['ana', 'bia'], array_column($saoPaulo->json('data'), 'username'));
        $this->assertSame([1, 2], array_column($saoPaulo->json('data'), 'position'));
        $this->assertSame('30.00', $saoPaulo->json('data.0.points'));
        $this->assertSame('SP', $saoPaulo->json('data.0.state'));
        $this->assertSame('SP', $saoPaulo->json('data.1.state'));
        $this->assertSame('0.00', $saoPaulo->json('data.1.points'));
        $this->assertSame(1, $saoPaulo->json('data.1.settled'));

        $rio = $this->getJson('/api/ranking?state=RJ')->assertOk()->json('data');
        $this->assertSame(['caio'], array_column($rio, 'username'));
        $this->assertSame(1, $rio[0]['position']);
        $this->assertSame('30.00', $rio[0]['points']);
    }

    public function test_a_user_without_a_state_stays_only_on_the_general_board(): void
    {
        $ranked = User::factory()->create(['username' => 'eli', 'state' => 'MG']);
        $open = User::factory()->create(['username' => 'fabi', 'state' => null]);
        $this->give($open, BetStatus::Won, [['odd' => '1.50', 'status' => BetStatus::Won]]);

        $general = $this->getJson('/api/ranking')->assertOk()->json('data');
        $byName = array_column($general, null, 'username');

        $this->assertSame('15.00', $byName['fabi']['points']);
        $this->assertNull($byName['fabi']['state']);
        $this->assertSame('0.00', $byName['eli']['points']);
        $this->assertSame('MG', $byName['eli']['state']);
        $this->assertSame(1, $byName['fabi']['position']);
        $this->assertSame(2, $byName['eli']['position']);

        $minas = array_column($this->getJson('/api/ranking?state=MG')->assertOk()->json('data'), 'username');
        $this->assertSame(['eli'], $minas);
        $this->assertNotContains('fabi', $minas);
    }

    public function test_state_ties_share_a_position_and_the_search_keeps_it(): void
    {
        $first = User::factory()->create(['username' => 'guto', 'state' => 'BA']);
        $second = User::factory()->create(['username' => 'helena', 'state' => 'BA']);
        $third = User::factory()->create(['username' => 'igor', 'state' => 'BA']);
        $this->give($first, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]]);
        $this->give($second, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]]);

        $board = $this->getJson('/api/ranking?state=BA')->assertOk()->json('data');
        $byName = array_column($board, null, 'username');

        $this->assertSame(1, $byName['guto']['position']);
        $this->assertSame(1, $byName['helena']['position']);
        $this->assertSame(3, $byName['igor']['position']);
        $this->assertTrue($first->id < $second->id);

        $found = $this->getJson('/api/ranking?state=BA&q=igor')->assertOk()->json('data');
        $this->assertCount(1, $found);
        $this->assertSame(3, $found[0]['position']);
    }

    public function test_changing_state_moves_the_user_without_changing_the_general_ranking(): void
    {
        $leader = User::factory()->create(['username' => 'julia', 'state' => 'PR']);
        $mover = User::factory()->create(['username' => 'kai', 'state' => 'PR']);
        $this->give($leader, BetStatus::Won, [['odd' => '2.00', 'status' => BetStatus::Won]]);
        $this->give($mover, BetStatus::Won, [['odd' => '1.50', 'status' => BetStatus::Won]]);

        $before = $this->standing($this->getJson('/api/ranking')->assertOk()->json('data'));

        $this->actingAs($mover)->patchJson('/api/user', ['state' => 'sc'])->assertOk()
            ->assertJsonPath('state', 'SC')
            ->assertJsonPath('username', 'kai');

        $parana = array_column($this->getJson('/api/ranking?state=PR')->json('data'), 'username');
        $santaCatarina = $this->getJson('/api/ranking?state=SC')->json('data');
        $after = $this->standing($this->getJson('/api/ranking')->json('data'));

        $this->assertSame(['julia'], $parana);
        $this->assertSame('kai', $santaCatarina[0]['username']);
        $this->assertSame(1, $santaCatarina[0]['position']);
        $this->assertSame('15.00', $santaCatarina[0]['points']);
        $this->assertSame($before, $after);
    }

    public function test_the_authenticated_user_is_marked_inside_the_state_ranking(): void
    {
        $leader = User::factory()->create(['username' => 'lia', 'state' => 'RS']);
        $viewer = User::factory()->create(['username' => 'mario', 'state' => 'RS']);
        $outsider = User::factory()->create(['username' => 'nara', 'state' => 'SC']);
        $this->give($leader, BetStatus::Won, [['odd' => '3.00', 'status' => BetStatus::Won]]);
        $this->give($viewer, BetStatus::Won, [['odd' => '1.50', 'status' => BetStatus::Won]]);
        $this->give($outsider, BetStatus::Won, [['odd' => '1.50', 'status' => BetStatus::Won]]);

        $board = $this->actingAs($viewer)->getJson('/api/ranking?state=RS')->assertOk()->json('data');
        $byName = array_column($board, null, 'username');

        $this->assertSame(2, $byName['mario']['position']);
        $this->assertTrue($byName['mario']['you']);
        $this->assertFalse($byName['lia']['you']);
        $this->assertArrayNotHasKey('nara', $byName);

        $general = $this->actingAs($viewer)->getJson('/api/ranking')->assertOk()->json('data');
        $generalByName = array_column($general, null, 'username');
        $this->assertSame(1, $generalByName['lia']['position']);
        $this->assertSame(2, $generalByName['mario']['position']);
        $this->assertSame(2, $generalByName['nara']['position']);
        $this->assertTrue($generalByName['mario']['you']);
    }

    public function test_an_unknown_state_is_rejected(): void
    {
        $this->getJson('/api/ranking?state=XX')->assertUnprocessable()->assertJsonValidationErrors(['state']);
    }

    public function test_a_guest_cannot_update_the_profile_and_a_user_can_change_only_the_state(): void
    {
        $this->patchJson('/api/user', ['state' => 'SP'])->assertUnauthorized();

        $user = User::factory()->create([
            'username' => 'olivia',
            'email' => 'olivia@example.com',
            'state' => null,
        ]);
        $entries = WalletEntry::query()->count();
        $tickets = Ticket::query()->count();

        $this->actingAs($user)->patchJson('/api/user', [
            'state' => ' sp ',
            'email' => 'outra@example.com',
            'username' => 'invasor',
            'is_admin' => true,
        ])->assertOk()->assertExactJson([
            'id' => $user->id,
            'username' => 'olivia',
            'email' => 'olivia@example.com',
            'state' => 'SP',
            'avatar' => null,
            'is_admin' => false,
        ]);

        $this->actingAs($user)->getJson('/api/user')->assertOk()->assertJsonPath('state', 'SP');
        $this->assertSame($entries, WalletEntry::query()->count());
        $this->assertSame($tickets, Ticket::query()->count());

        $this->actingAs($user)->patchJson('/api/user', ['state' => 'XX'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['state']);
        $this->assertSame('SP', $user->fresh()->state);

        $this->actingAs($user)->patchJson('/api/user', ['state' => 'RJ'])
            ->assertOk()
            ->assertJsonPath('state', 'RJ');
        $this->assertSame('olivia@example.com', $user->fresh()->email);
        $this->assertFalse($user->fresh()->is_admin);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{position: int, username: string, points: string, hits: int, settled: int}>
     */
    private function standing(array $rows): array
    {
        return array_map(fn (array $row): array => [
            'position' => $row['position'],
            'username' => $row['username'],
            'points' => $row['points'],
            'hits' => $row['hits'],
            'settled' => $row['settled'],
        ], $rows);
    }

    /**
     * @param  list<array{odd: string, status: BetStatus}>  $selections
     */
    private function give(User $user, BetStatus $ticketStatus, array $selections): void
    {
        $ticket = Ticket::query()->create([
            'user_id' => $user->id,
            'stake' => '10.00',
            'total_odd' => '2.00',
            'potential_return' => '20.00',
            'status' => $ticketStatus,
            'request_hash' => hash('sha256', $user->id.'|'.$ticketStatus->value.'|'.uniqid('', true)),
            'settled_at' => now(),
        ]);

        foreach ($selections as $index => $selection) {
            $ticket->selections()->create([
                'fixture_id' => 1000 + $index,
                'competition_id' => 71,
                'competition_name' => 'Serie A',
                'home_team' => 'Casa',
                'away_team' => 'Fora',
                'kickoff' => now()->subHour(),
                'market' => 'result',
                'selection' => 'home',
                'line' => null,
                'odd' => $selection['odd'],
                'status' => $selection['status'],
                'result' => null,
            ]);
        }
    }
}
