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

class PublicProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_can_read_a_public_profile_without_private_fields(): void
    {
        $user = User::factory()->create([
            'username' => 'ana',
            'email' => 'ana-perfil@example.com',
            'state' => 'MG',
            'avatar' => 'a2',
        ]);
        $balance = (string) Wallet::query()->where('user_id', $user->id)->value('balance');

        $response = $this->getJson("/api/users/{$user->id}/profile")->assertOk();
        $data = $response->json('data');

        $this->assertSame($user->id, $data['id']);
        $this->assertSame('ana', $data['username']);
        $this->assertSame('a2', $data['avatar']);
        $this->assertSame('MG', $data['state']);
        $this->assertSame('0.00', $data['points']);
        $this->assertNotSame($balance, $data['points']);
        $this->assertSame(1, $data['position']['general']);
        $this->assertSame(1, $data['position']['state']);
        $this->assertSame('MG', $data['position']['state_code']);
        $this->assertNull($data['selections']['rate']);
        $this->assertSame([], $data['recent']);
        $this->assertArrayNotHasKey('email', $data);
        $this->assertArrayNotHasKey('password', $data);
        $this->assertArrayNotHasKey('series', $data);
        $this->assertStringNotContainsString('ana-perfil@example.com', $response->getContent());
        $this->assertStringNotContainsString($balance, $response->getContent());
    }

    public function test_an_unknown_user_is_not_found(): void
    {
        $this->getJson('/api/users/999999/profile')->assertNotFound();
        $this->getJson('/api/users/abc/profile')->assertNotFound();
    }

    public function test_public_points_match_the_ranking_rule(): void
    {
        $user = User::factory()->create(['username' => 'bia', 'state' => 'SP']);
        $this->give($user, BetStatus::Won, [
            ['odd' => '1.50', 'status' => BetStatus::Won, 'home_team' => 'Santos', 'away_team' => 'Bahia', 'result' => '2-0'],
            ['odd' => '2.00', 'status' => BetStatus::Won],
        ], '2026-12-01 15:00:00');

        $data = $this->getJson("/api/users/{$user->id}/profile")->assertOk()->json('data');
        $dashboard = $this->actingAs($user)->getJson('/api/me/dashboard')->assertOk()->json('data');

        $this->assertSame(2, $data['selections']['settled']);
        $this->assertSame(2, $data['selections']['hits']);
        $this->assertSame(0, $data['selections']['misses']);
        $this->assertSame('100.00', $data['selections']['rate']);
        $this->assertSame('35.00', $data['points']);
        $this->assertSame('35.00', $this->rankingPoints('bia'));
        $this->assertSame($dashboard['points'], $data['points']);
        $this->assertSame($dashboard['position'], $data['position']);
        $this->assertSame($dashboard['selections'], $data['selections']);
        $recent = [];
        foreach ($data['recent'] as $row) {
            $recent[$row['home_team']] = $row;
        }
        $this->assertSame('2-0', $recent['Santos']['result']);
        $this->assertSame('15.00', $recent['Santos']['points']);
        $this->assertSame('20.00', $recent['Casa']['points']);
    }

    public function test_losses_voids_and_unscored_tickets_follow_the_dashboard(): void
    {
        $user = User::factory()->create(['username' => 'caio']);
        $this->give($user, BetStatus::Lost, [
            ['odd' => '2.00', 'status' => BetStatus::Won, 'home_team' => 'Ganhou', 'away_team' => 'Fora'],
            ['odd' => '3.00', 'status' => BetStatus::Lost, 'home_team' => 'Errou', 'away_team' => 'Fora'],
            ['odd' => '1.50', 'status' => BetStatus::Void, 'home_team' => 'Anulou', 'away_team' => 'Fora', 'result' => 'Anulada'],
            ['odd' => '5.00', 'status' => BetStatus::Pending, 'home_team' => 'Pendente', 'away_team' => 'Fora'],
        ], '2026-12-03 18:00:00');
        $this->give($user, BetStatus::Pending, [
            ['odd' => '4.00', 'status' => BetStatus::Won, 'home_team' => 'BilhetePendente', 'away_team' => 'Fora'],
        ]);
        $this->give($user, BetStatus::Cancelled, [
            ['odd' => '4.00', 'status' => BetStatus::Won, 'home_team' => 'BilheteCancelado', 'away_team' => 'Fora'],
        ], '2026-12-03 19:00:00');

        $data = $this->getJson("/api/users/{$user->id}/profile")->assertOk()->json('data');

        $this->assertSame(3, $data['selections']['settled']);
        $this->assertSame(1, $data['selections']['hits']);
        $this->assertSame(1, $data['selections']['misses']);
        $this->assertSame(1, $data['selections']['voids']);
        $this->assertSame('33.33', $data['selections']['rate']);
        $this->assertSame('20.00', $data['points']);
        $this->assertNull($data['position']['state']);
        $this->assertNull($data['state']);
        $this->assertSame('20.00', $this->rankingPoints('caio'));
        $this->assertCount(3, $data['recent']);
        $homes = array_column($data['recent'], 'home_team');
        $this->assertNotContains('Pendente', $homes);
        $this->assertNotContains('BilhetePendente', $homes);
        $this->assertNotContains('BilheteCancelado', $homes);
    }

    public function test_state_position_uses_only_that_state_and_recent_keeps_five(): void
    {
        $leader = User::factory()->create(['username' => 'lider', 'state' => 'RJ']);
        $player = User::factory()->create(['username' => 'mira', 'state' => 'RJ']);
        $other = User::factory()->create(['username' => 'fora', 'state' => 'BA']);
        $this->give($leader, BetStatus::Won, [
            ['odd' => '8.00', 'status' => BetStatus::Won, 'home_team' => 'DoLider', 'away_team' => 'Fora'],
        ], '2026-12-01 12:00:00');
        $this->give($other, BetStatus::Won, [
            ['odd' => '9.00', 'status' => BetStatus::Won, 'home_team' => 'DaBahia', 'away_team' => 'Fora'],
        ], '2026-12-01 12:00:00');

        for ($index = 1; $index <= 6; $index++) {
            $this->give($player, BetStatus::Won, [
                ['odd' => '1.10', 'status' => BetStatus::Won, 'home_team' => "Jogo{$index}", 'away_team' => 'Fora'],
            ], sprintf('2026-12-%02d 15:00:00', $index));
        }

        $data = $this->getJson("/api/users/{$player->id}/profile")->assertOk()->json('data');

        $this->assertSame('66.00', $data['points']);
        $this->assertSame(3, $data['position']['general']);
        $this->assertSame(2, $data['position']['state']);
        $this->assertSame('RJ', $data['position']['state_code']);
        $this->assertSame(3, $this->rankingPosition('mira', null));
        $this->assertSame(2, $this->rankingPosition('mira', 'RJ'));
        $this->assertCount(5, $data['recent']);
        $this->assertSame('Jogo6', $data['recent'][0]['home_team']);
        $this->assertSame('11.00', $data['recent'][0]['points']);
        $this->assertNotContains('Jogo1', array_column($data['recent'], 'home_team'));
        $this->assertNotContains('DoLider', array_column($data['recent'], 'home_team'));
        $this->assertNotContains('DaBahia', array_column($data['recent'], 'home_team'));
    }

    /**
     * @param  list<array{odd: string, status: BetStatus, home_team?: string, away_team?: string, result?: string}>  $selections
     */
    private function give(User $user, BetStatus $ticketStatus, array $selections, ?string $at = null): void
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
                'fixture_id' => 4000 + $user->id + $index + (int) ($ticket->id % 1000),
                'competition_id' => 71,
                'competition_name' => 'Serie A',
                'home_team' => $selection['home_team'] ?? 'Casa',
                'away_team' => $selection['away_team'] ?? 'Fora',
                'kickoff' => CarbonImmutable::parse($moment ?? '2026-12-05 15:00:00')->subHour(),
                'market' => 'result',
                'selection' => 'home',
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
    }

    private function rankingPoints(string $username): string
    {
        return $this->rankingRow($username, null)['points'];
    }

    private function rankingPosition(string $username, ?string $state): int
    {
        return $this->rankingRow($username, $state)['position'];
    }

    /**
     * @return array{position: int, points: string}
     */
    private function rankingRow(string $username, ?string $state): array
    {
        $path = $state === null ? '/api/ranking' : '/api/ranking?state='.$state;

        foreach ($this->getJson($path)->assertOk()->json('data') as $row) {
            if ($row['username'] === $username) {
                return $row;
            }
        }

        $this->fail('Usuário ausente do ranking.');
    }
}
