<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_won_selections_score_the_stored_odd_times_ten(): void
    {
        $user = User::factory()->create(['username' => 'ana']);
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
            ['odd' => '2.00', 'status' => BetStatus::Won],
            ['odd' => '3.00', 'status' => BetStatus::Won],
            ['odd' => '1.22', 'status' => BetStatus::Won],
        ]);

        $row = $this->row('ana');

        $this->assertSame('77.20', $row['points']);
        $this->assertSame(4, $row['hits']);
        $this->assertSame(4, $row['settled']);
    }

    public function test_a_lost_selection_scores_zero_and_counts_as_settled(): void
    {
        $user = User::factory()->create(['username' => 'bia']);
        $this->give($user, BetStatus::Lost, [
            ['odd' => '2.50', 'status' => BetStatus::Lost],
        ]);

        $row = $this->row('bia');

        $this->assertSame('0.00', $row['points']);
        $this->assertSame(0, $row['hits']);
        $this->assertSame(1, $row['settled']);
    }

    public function test_a_void_selection_scores_zero_and_counts_as_settled(): void
    {
        $user = User::factory()->create(['username' => 'caio']);
        $this->give($user, BetStatus::Void, [
            ['odd' => '4.00', 'status' => BetStatus::Void],
        ]);

        $row = $this->row('caio');

        $this->assertSame('0.00', $row['points']);
        $this->assertSame(0, $row['hits']);
        $this->assertSame(1, $row['settled']);
    }

    public function test_pending_and_cancelled_tickets_do_not_score(): void
    {
        $user = User::factory()->create(['username' => 'duda']);
        $this->give($user, BetStatus::Pending, [
            ['odd' => '8.00', 'status' => BetStatus::Won],
        ]);
        $this->give($user, BetStatus::Cancelled, [
            ['odd' => '9.00', 'status' => BetStatus::Won],
        ]);
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
        ]);

        $row = $this->row('duda');

        $this->assertSame('15.00', $row['points']);
        $this->assertSame(1, $row['hits']);
        $this->assertSame(1, $row['settled']);
    }

    public function test_a_multiple_scores_each_settled_selection(): void
    {
        $user = User::factory()->create(['username' => 'eli']);
        $this->give($user, BetStatus::Lost, [
            ['odd' => '2.00', 'status' => BetStatus::Won],
            ['odd' => '3.00', 'status' => BetStatus::Lost],
            ['odd' => '1.50', 'status' => BetStatus::Void],
            ['odd' => '5.00', 'status' => BetStatus::Pending],
        ]);

        $row = $this->row('eli');

        $this->assertSame('20.00', $row['points']);
        $this->assertSame(1, $row['hits']);
        $this->assertSame(3, $row['settled']);
    }

    public function test_several_users_and_a_user_without_settled_bets_share_one_board(): void
    {
        $first = User::factory()->create(['username' => 'fabi']);
        $second = User::factory()->create(['username' => 'guto']);
        User::factory()->create(['username' => 'helena']);
        $this->give($first, BetStatus::Won, [
            ['odd' => '3.00', 'status' => BetStatus::Won],
        ]);
        $this->give($second, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
        ]);

        $board = $this->getJson('/api/ranking')->assertOk()->json('data');

        $this->assertSame(['fabi', 'guto', 'helena'], array_column($board, 'username'));
        $this->assertSame([1, 2, 3], array_column($board, 'position'));
        $this->assertSame('0.00', $board[2]['points']);
        $this->assertSame(0, $board[2]['hits']);
        $this->assertSame(0, $board[2]['settled']);
    }

    public function test_tied_scores_share_a_position_and_the_next_one_skips(): void
    {
        $lower = User::factory()->create(['username' => 'igor']);
        $higher = User::factory()->create(['username' => 'julia']);
        $tail = User::factory()->create(['username' => 'kai']);
        $other = User::factory()->create(['username' => 'lia']);
        $this->give($higher, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
        ]);
        $this->give($lower, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
        ]);

        $board = $this->getJson('/api/ranking')->assertOk()->json('data');
        $byName = array_column($board, null, 'username');

        $this->assertSame(1, $byName['igor']['position']);
        $this->assertSame(1, $byName['julia']['position']);
        $this->assertTrue($lower->id < $higher->id);
        $this->assertLessThan(
            array_search('julia', array_column($board, 'username'), true),
            array_search('igor', array_column($board, 'username'), true),
        );
        $this->assertSame(3, $byName['kai']['position']);
        $this->assertSame(3, $byName['lia']['position']);
        $this->assertSame('0.00', $byName['kai']['points']);
    }

    public function test_the_authenticated_user_is_marked_with_their_position(): void
    {
        $leader = User::factory()->create(['username' => 'mario']);
        $viewer = User::factory()->create(['username' => 'nara']);
        $this->give($leader, BetStatus::Won, [
            ['odd' => '3.00', 'status' => BetStatus::Won],
        ]);
        $this->give($viewer, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
        ]);

        $board = $this->actingAs($viewer)->getJson('/api/ranking')->assertOk()->json('data');
        $byName = array_column($board, null, 'username');

        $this->assertFalse($byName['mario']['you']);
        $this->assertTrue($byName['nara']['you']);
        $this->assertSame(2, $byName['nara']['position']);
        $this->assertSame('15.00', $byName['nara']['points']);
    }

    public function test_a_username_search_keeps_the_official_position(): void
    {
        $leader = User::factory()->create(['username' => 'olivia']);
        $second = User::factory()->create(['username' => 'paulo']);
        $this->give($leader, BetStatus::Won, [
            ['odd' => '2.00', 'status' => BetStatus::Won],
        ]);
        $this->give($second, BetStatus::Lost, [
            ['odd' => '1.80', 'status' => BetStatus::Lost],
        ]);

        $found = $this->getJson('/api/ranking?q=PAU')->assertOk()->json('data');

        $this->assertCount(1, $found);
        $this->assertSame('paulo', $found[0]['username']);
        $this->assertSame(2, $found[0]['position']);
    }

    public function test_reading_the_ranking_does_not_create_a_score(): void
    {
        $user = User::factory()->create(['username' => 'rita']);
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
        ]);
        $tickets = Ticket::query()->count();
        $entries = WalletEntry::query()->count();

        $this->getJson('/api/ranking')->assertOk();
        $this->getJson('/api/ranking')->assertOk();

        $this->assertSame($tickets, Ticket::query()->count());
        $this->assertSame($entries, WalletEntry::query()->count());
        $this->assertSame('15.00', $this->row('rita')['points']);
    }

    /**
     * @param  list<array{odd: string, status: BetStatus}>  $selections
     */
    private function give(User $user, BetStatus $ticketStatus, array $selections): void
    {
        $settled = in_array($ticketStatus, [BetStatus::Won, BetStatus::Lost, BetStatus::Void], true);
        $ticket = Ticket::query()->create([
            'user_id' => $user->id,
            'stake' => '10.00',
            'total_odd' => '2.00',
            'potential_return' => '20.00',
            'status' => $ticketStatus,
            'request_hash' => hash('sha256', $user->id.'|'.$ticketStatus->value.'|'.uniqid('', true)),
            'settled_at' => $settled ? now() : null,
            'cancelled_at' => $ticketStatus === BetStatus::Cancelled ? now() : null,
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

    /**
     * @return array<string, mixed>
     */
    private function row(string $username): array
    {
        $board = $this->getJson('/api/ranking')->assertOk()->json('data');

        foreach ($board as $row) {
            if ($row['username'] === $username) {
                return $row;
            }
        }

        $this->fail('Usuário ausente do ranking.');
    }
}
