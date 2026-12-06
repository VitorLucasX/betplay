<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\Ticket;
use App\Models\TicketSelection;
use App\Models\User;
use App\Models\Wallet;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_cannot_read_a_player_dashboard(): void
    {
        $this->getJson('/api/me/dashboard')->assertUnauthorized();
    }

    public function test_a_user_without_settled_selections_keeps_a_ranking_place_and_no_series(): void
    {
        $user = User::factory()->create(['username' => 'ana', 'state' => 'MG']);
        $balance = Wallet::query()->where('user_id', $user->id)->value('balance');

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame(0, $data['selections']['settled']);
        $this->assertSame(0, $data['selections']['hits']);
        $this->assertSame(0, $data['selections']['misses']);
        $this->assertSame(0, $data['selections']['voids']);
        $this->assertNull($data['selections']['rate']);
        $this->assertSame('0.00', $data['points']);
        $this->assertNotSame((string) $balance, $data['points']);
        $this->assertSame(1, $data['position']['general']);
        $this->assertSame(1, $data['position']['state']);
        $this->assertSame('MG', $data['position']['state_code']);
        $this->assertSame([], $data['series']['points']);
        $this->assertSame([], $data['recent']);
    }

    public function test_only_won_selections_score_the_stored_odd_times_ten(): void
    {
        $user = User::factory()->create(['username' => 'bia', 'state' => 'SP']);
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won],
            ['odd' => '2.00', 'status' => BetStatus::Won],
            ['odd' => '3.00', 'status' => BetStatus::Won],
            ['odd' => '1.22', 'status' => BetStatus::Won],
        ], '2026-12-01 15:00:00');

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame(4, $data['selections']['settled']);
        $this->assertSame(4, $data['selections']['hits']);
        $this->assertSame(0, $data['selections']['misses']);
        $this->assertSame(0, $data['selections']['voids']);
        $this->assertSame('100.00', $data['selections']['rate']);
        $this->assertSame('77.20', $data['points']);
        $this->assertSame('77.20', $data['series']['points'][0]['points']);
        $this->assertSame('77.20', $data['series']['points'][0]['cumulative']);
        $this->assertSame('77.20', $this->rankingPoints('bia'));
    }

    public function test_only_lost_selections_count_as_misses_and_score_zero(): void
    {
        $user = User::factory()->create(['username' => 'caio']);
        $this->give($user, BetStatus::Lost, [
            ['odd' => '2.50', 'status' => BetStatus::Lost, 'home_team' => 'Santos', 'away_team' => 'Bahia'],
            ['odd' => '1.80', 'status' => BetStatus::Lost, 'home_team' => 'Ceará', 'away_team' => 'Sport'],
        ], '2026-12-02 18:00:00');

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame(2, $data['selections']['settled']);
        $this->assertSame(0, $data['selections']['hits']);
        $this->assertSame(2, $data['selections']['misses']);
        $this->assertSame(0, $data['selections']['voids']);
        $this->assertSame('0.00', $data['selections']['rate']);
        $this->assertSame('0.00', $data['points']);
        $this->assertSame('0.00', $data['recent'][0]['points']);
        $this->assertSame('perdido', $data['recent'][0]['status']);
        $this->assertNull($data['position']['state']);
        $this->assertNull($data['position']['state_code']);
    }

    public function test_void_selections_are_settled_without_counting_as_hits_or_misses(): void
    {
        $user = User::factory()->create(['username' => 'duda', 'state' => 'RJ']);
        $this->give($user, BetStatus::Void, [
            ['odd' => '4.00', 'status' => BetStatus::Void, 'result' => 'Anulada'],
        ], '2026-11-20 12:00:00');

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame(1, $data['selections']['settled']);
        $this->assertSame(0, $data['selections']['hits']);
        $this->assertSame(0, $data['selections']['misses']);
        $this->assertSame(1, $data['selections']['voids']);
        $this->assertSame('0.00', $data['selections']['rate']);
        $this->assertSame('0.00', $data['points']);
        $this->assertSame('Anulada', $data['recent'][0]['result']);
    }

    public function test_a_multiple_counts_each_settled_selection_and_ignores_a_pending_one(): void
    {
        $user = User::factory()->create(['username' => 'eli', 'state' => 'SP']);
        $this->give($user, BetStatus::Lost, [
            ['odd' => '2.00', 'status' => BetStatus::Won, 'home_team' => 'Palmeiras', 'away_team' => 'Flamengo'],
            ['odd' => '3.00', 'status' => BetStatus::Lost, 'home_team' => 'Grêmio', 'away_team' => 'Inter'],
            ['odd' => '1.50', 'status' => BetStatus::Void, 'home_team' => 'Fortaleza', 'away_team' => 'Vitória'],
            ['odd' => '5.00', 'status' => BetStatus::Pending, 'home_team' => 'Botafogo', 'away_team' => 'Vasco'],
        ], '2026-12-03 16:00:00');

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame(3, $data['selections']['settled']);
        $this->assertSame(1, $data['selections']['hits']);
        $this->assertSame(1, $data['selections']['misses']);
        $this->assertSame(1, $data['selections']['voids']);
        $this->assertSame('33.33', $data['selections']['rate']);
        $this->assertSame('20.00', $data['points']);
        $this->assertCount(3, $data['recent']);
        $this->assertNotContains('Botafogo', array_column($data['recent'], 'home_team'));
    }

    public function test_pending_and_cancelled_tickets_stay_out_of_the_dashboard(): void
    {
        $user = User::factory()->create(['username' => 'fabi']);
        $this->give($user, BetStatus::Pending, [
            ['odd' => '8.00', 'status' => BetStatus::Won, 'home_team' => 'Pendente', 'away_team' => 'Casa'],
        ]);
        $this->give($user, BetStatus::Cancelled, [
            ['odd' => '9.00', 'status' => BetStatus::Won, 'home_team' => 'Cancelado', 'away_team' => 'Casa'],
        ]);
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won, 'home_team' => 'Valendo', 'away_team' => 'Casa'],
        ], '2026-12-04 15:00:00');

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame('15.00', $data['points']);
        $this->assertSame(1, $data['selections']['settled']);
        $this->assertSame(['Valendo'], array_column($data['recent'], 'home_team'));
    }

    public function test_activity_on_separate_days_does_not_invent_the_days_in_between(): void
    {
        $user = User::factory()->create(['username' => 'gabi', 'state' => 'MG']);
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won, 'home_team' => 'Primeiro', 'away_team' => 'Jogo'],
        ], '2026-12-02 01:30:00');
        $this->give($user, BetStatus::Lost, [
            ['odd' => '2.00', 'status' => BetStatus::Lost, 'home_team' => 'Terceiro', 'away_team' => 'Jogo'],
        ], '2026-12-04 15:00:00');

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');
        $periods = array_column($data['series']['points'], 'period');

        $this->assertSame('day', $data['series']['grain']);
        $this->assertSame(['2026-12-01', '2026-12-04'], $periods);
        $this->assertSame('15.00', $data['series']['points'][0]['cumulative']);
        $this->assertSame('15.00', $data['series']['points'][1]['cumulative']);
        $this->assertSame('0.00', $data['series']['points'][1]['points']);
        $this->assertSame('Terceiro', $data['recent'][0]['home_team']);
        $this->assertSame('15.00', $data['points']);
    }

    public function test_a_later_grade_on_an_already_lost_ticket_uses_that_later_moment(): void
    {
        $user = User::factory()->create(['username' => 'hugo']);
        $ticket = $this->give($user, BetStatus::Lost, [
            ['odd' => '2.00', 'status' => BetStatus::Lost, 'home_team' => 'Cedo', 'away_team' => 'Jogo'],
        ], '2026-12-01 15:00:00');
        $late = $ticket->selections()->create([
            'fixture_id' => 8800,
            'competition_id' => 71,
            'competition_name' => 'Serie A',
            'home_team' => 'Tarde',
            'away_team' => 'Jogo',
            'kickoff' => '2026-12-10 19:00:00',
            'market' => 'result',
            'selection' => 'home',
            'line' => null,
            'odd' => '3.00',
            'status' => BetStatus::Won,
            'result' => '2-0',
        ]);
        TicketSelection::query()->whereKey($late->id)->update([
            'created_at' => '2026-12-06 18:00:00',
            'updated_at' => '2026-12-06 18:00:00',
        ]);

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame(['2026-12-01', '2026-12-06'], array_column($data['series']['points'], 'period'));
        $this->assertSame('30.00', $data['series']['points'][1]['points']);
        $this->assertSame('30.00', $data['points']);
        $this->assertSame('Tarde', $data['recent'][0]['home_team']);
        $this->assertSame('30.00', $data['recent'][0]['points']);
    }

    public function test_users_only_see_their_own_settled_selections(): void
    {
        $ana = User::factory()->create(['username' => 'iris', 'state' => 'SP']);
        $bia = User::factory()->create(['username' => 'joao', 'state' => 'SP']);
        $this->give($ana, BetStatus::Won, [
            ['odd' => '2.00', 'status' => BetStatus::Won, 'home_team' => 'Da Ana', 'away_team' => 'Casa'],
        ], '2026-12-01 15:00:00');
        $this->give($bia, BetStatus::Won, [
            ['odd' => '4.00', 'status' => BetStatus::Won, 'home_team' => 'Do João', 'away_team' => 'Casa'],
        ], '2026-12-02 15:00:00');

        $data = $this->actingAs($ana)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame('20.00', $data['points']);
        $this->assertSame(2, $data['position']['general']);
        $this->assertSame(2, $data['position']['state']);
        $this->assertSame(['Da Ana'], array_column($data['recent'], 'home_team'));
        $this->assertSame('40.00', $this->rankingPoints('joao'));
    }

    public function test_many_active_days_group_without_empty_periods(): void
    {
        $user = User::factory()->create(['username' => 'lia']);

        for ($day = 1; $day <= 31; $day += 2) {
            $this->give($user, BetStatus::Won, [
                ['odd' => '1.10', 'status' => BetStatus::Won],
            ], sprintf('2026-06-%02d 15:00:00', $day));
        }

        $data = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame('week', $data['series']['grain']);
        $this->assertGreaterThan(1, count($data['series']['points']));
        $this->assertLessThan(16, count($data['series']['points']));
        $this->assertSame('176.00', $data['series']['points'][array_key_last($data['series']['points'])]['cumulative']);
        $this->assertSame('176.00', $data['points']);
    }

    /**
     * @param  list<array{odd: string, status: BetStatus, home_team?: string, away_team?: string, result?: string}>  $selections
     */
    private function give(User $user, BetStatus $ticketStatus, array $selections, ?string $at = null): Ticket
    {
        $settled = in_array($ticketStatus, [BetStatus::Won, BetStatus::Lost, BetStatus::Void], true);
        $moment = $at ?? ($settled ? '2026-12-05 15:00:00' : null);
        $ticket = Ticket::query()->create([
            'user_id' => $user->id,
            'stake' => '10.00',
            'total_odd' => '2.00',
            'potential_return' => '20.00',
            'status' => $ticketStatus,
            'request_hash' => hash('sha256', $user->id.'|'.$ticketStatus->value.'|'.uniqid('', true)),
            'settled_at' => $settled ? $moment : null,
            'cancelled_at' => $ticketStatus === BetStatus::Cancelled ? ($moment ?? now()) : null,
        ]);

        if ($moment !== null) {
            Ticket::query()->whereKey($ticket->id)->update([
                'created_at' => $moment,
                'updated_at' => $moment,
            ]);
        }

        foreach ($selections as $index => $selection) {
            $created = $ticket->selections()->create([
                'fixture_id' => 3000 + $user->id + $index,
                'competition_id' => 71,
                'competition_name' => 'Serie A',
                'home_team' => $selection['home_team'] ?? 'Casa',
                'away_team' => $selection['away_team'] ?? 'Fora',
                'kickoff' => CarbonImmutable::parse($moment ?? '2026-12-05 15:00:00')->subHour(),
                'market' => 'result',
                'selection' => 'home',
                'line' => null,
                'odd' => $selection['odd'],
                'status' => $selection['status'],
                'result' => $selection['result'] ?? null,
            ]);

            if ($moment !== null && $selection['status'] !== BetStatus::Pending) {
                TicketSelection::query()->whereKey($created->id)->update([
                    'created_at' => $moment,
                    'updated_at' => $moment,
                ]);
            }
        }

        return $ticket->fresh('selections') ?? $ticket;
    }

    private function rankingPoints(string $username): string
    {
        foreach ($this->getJson('/api/ranking')->assertOk()->json('data') as $row) {
            if ($row['username'] === $username) {
                return $row['points'];
            }
        }

        $this->fail('Usuário ausente do ranking.');
    }
}
