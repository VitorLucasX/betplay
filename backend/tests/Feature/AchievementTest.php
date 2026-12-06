<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\AchievementUnlock;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Achievements\AchievementUnlocker;
use App\Services\Betting\Credits;
use App\Services\Betting\SettleTickets;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\MapResultLookup;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_steps_follow_real_tickets(): void
    {
        $pending = User::factory()->create();
        $this->give($pending, BetStatus::Pending, [
            ['status' => BetStatus::Pending],
        ]);

        $this->assertSame(['primeiro-bilhete'], $this->codes($pending));

        $winner = User::factory()->create();
        $this->give($winner, BetStatus::Won, [
            ['status' => BetStatus::Won, 'odd' => '1.50'],
        ]);

        $this->assertSame(
            ['primeiro-acerto', 'primeiro-bilhete', 'primeiro-green'],
            $this->codes($winner),
        );
    }

    public function test_experience_thresholds_count_settled_selections(): void
    {
        $user = User::factory()->create();
        $ticket = $this->give($user, BetStatus::Lost, $this->rows(9, BetStatus::Lost));

        $this->assertNotContains('veterano', $this->codes($user));

        $this->fill($ticket, 1, BetStatus::Lost);
        $this->assertContains('veterano', $codes = $this->codes($user));
        $this->assertNotContains('experiente', $codes);

        $this->fill($ticket, 40, BetStatus::Lost);
        $this->assertContains('experiente', $codes = $this->codes($user));
        $this->assertNotContains('especialista', $codes);

        $this->fill($ticket, 50, BetStatus::Lost);
        $this->assertContains('especialista', $codes = $this->codes($user));
        $this->assertNotContains('lenda', $codes);

        $this->fill($ticket, 400, BetStatus::Lost);
        $this->assertContains('lenda', $this->codes($user));
        $this->assertNotContains('bom-comeco', $this->codes($user));
        $this->assertSame(1, AchievementUnlock::query()->where('user_id', $user->id)->where('code', 'veterano')->count());
    }

    public function test_hit_thresholds_count_only_winning_selections(): void
    {
        $user = User::factory()->create();
        $ticket = $this->give($user, BetStatus::Lost, [
            ...$this->rows(4, BetStatus::Won),
            ['status' => BetStatus::Lost],
        ]);

        $this->assertNotContains('bom-comeco', $this->codes($user));
        $this->assertContains('primeiro-acerto', $this->codes($user));

        $this->fill($ticket, 1, BetStatus::Won);
        $this->assertContains('bom-comeco', $codes = $this->codes($user));
        $this->assertNotContains('consistente', $codes);

        $this->fill($ticket, 20, BetStatus::Won);
        $this->assertContains('consistente', $codes = $this->codes($user));
        $this->assertNotContains('maquina-de-acertos', $codes);

        $this->fill($ticket, 75, BetStatus::Won);
        $this->assertContains('maquina-de-acertos', $this->codes($user));
    }

    public function test_winning_multiples_ignore_partial_tickets(): void
    {
        $partial = User::factory()->create();
        $this->give($partial, BetStatus::Won, [
            ['status' => BetStatus::Won],
            ['status' => BetStatus::Void],
        ]);

        $codes = $this->codes($partial);
        $this->assertContains('primeiro-acerto', $codes);
        $this->assertNotContains('primeiro-green', $codes);
        $this->assertNotContains('emocao-em-dobro', $codes);

        $user = User::factory()->create();
        $this->multiples($user, 4);
        $this->give($user, BetStatus::Won, [
            ['status' => BetStatus::Won],
            ['status' => BetStatus::Void],
        ]);

        $this->assertNotContains('multiplicador', $this->codes($user));
        $this->assertContains('emocao-em-dobro', $this->codes($user));

        $this->multiples($user, 1);
        $this->assertContains('multiplicador', $codes = $this->codes($user));
        $this->assertNotContains('mestre-das-multiplas', $codes);

        $this->multiples($user, 15);
        $this->assertContains('mestre-das-multiplas', $this->codes($user));
        $this->assertSame(1, AchievementUnlock::query()->where('user_id', $user->id)->where('code', 'emocao-em-dobro')->count());
    }

    public function test_point_thresholds_use_the_ranking_rule_not_the_wallet(): void
    {
        $fresh = User::factory()->create();
        $this->assertSame('2500.00', Credits::canonical($fresh->wallet()->firstOrFail()->balance));
        $this->assertSame([], $this->codes($fresh));

        $below = User::factory()->create();
        $this->give($below, BetStatus::Won, [
            ['status' => BetStatus::Won, 'odd' => '9.99'],
        ]);
        $this->assertNotContains('pontos-100', $this->codes($below));

        $hundred = $this->points('10.00');
        $this->assertContains('pontos-100', $codes = $this->codes($hundred));
        $this->assertNotContains('pontos-500', $codes);

        $fiveHundred = $this->points('50.00');
        $this->assertContains('pontos-500', $codes = $this->codes($fiveHundred));
        $this->assertNotContains('pontos-1000', $codes);

        $thousand = $this->points('100.00');
        $this->assertContains('pontos-1000', $codes = $this->codes($thousand));
        $this->assertNotContains('pontos-5000', $codes);

        $fiveThousand = $this->points('500.00');
        $this->assertContains('pontos-5000', $this->codes($fiveThousand));
        $this->assertSame('2500.00', Credits::canonical($fiveThousand->wallet()->firstOrFail()->balance));
    }

    public function test_streaks_break_on_a_loss_or_a_void(): void
    {
        $short = User::factory()->create();
        $this->singles($short, 2, BetStatus::Won);
        $this->assertNotContains('embalado', $this->codes($short));

        $three = User::factory()->create();
        $this->singles($three, 3, BetStatus::Won);
        $this->assertContains('embalado', $codes = $this->codes($three));
        $this->assertNotContains('invicto', $codes);
        $this->assertNotContains('emocao-em-dobro', $codes);

        $broken = User::factory()->create();
        $this->singles($broken, 3, BetStatus::Won);
        $this->singles($broken, 1, BetStatus::Void);
        $this->singles($broken, 2, BetStatus::Won);
        $this->assertContains('embalado', $codes = $this->codes($broken));
        $this->assertNotContains('invicto', $codes);

        $lost = User::factory()->create();
        $this->singles($lost, 3, BetStatus::Won);
        $this->singles($lost, 1, BetStatus::Lost);
        $this->singles($lost, 2, BetStatus::Won);
        $this->assertNotContains('invicto', $this->codes($lost));

        $gold = User::factory()->create();
        $this->singles($gold, 10, BetStatus::Won);
        $this->assertContains('sequencia-de-ouro', $this->codes($gold));
        $this->assertNotContains('emocao-em-dobro', $this->codes($gold));
    }

    public function test_a_streak_follows_settlement_time_not_insertion_order(): void
    {
        $user = User::factory()->create();
        $ticket = $this->give($user, BetStatus::Lost, [
            ['status' => BetStatus::Won],
            ['status' => BetStatus::Won],
            ['status' => BetStatus::Lost],
            ['status' => BetStatus::Won],
            ['status' => BetStatus::Won],
            ['status' => BetStatus::Won],
            ['status' => BetStatus::Won],
        ]);
        $ticket->load('selections');
        DB::table('tickets')->where('id', $ticket->id)->update([
            'settled_at' => '2024-06-01 00:00:00',
        ]);
        $times = [
            '2024-06-01 00:03:00',
            '2024-06-01 00:04:00',
            '2024-06-01 00:02:00',
            '2024-06-01 00:05:00',
            '2024-06-01 00:06:00',
            '2024-06-01 00:07:00',
            '2024-06-01 00:01:00',
        ];

        foreach ($ticket->selections as $index => $selection) {
            DB::table('ticket_selections')->where('id', $selection->id)->update([
                'updated_at' => $times[$index],
            ]);
        }

        $this->assertContains('invicto', $codes = $this->codes($user));
        $this->assertNotContains('sequencia-de-ouro', $codes);
    }

    public function test_each_unlock_happens_once_and_survives_reprocessing(): void
    {
        $user = User::factory()->create();
        $ticket = $this->give($user, BetStatus::Won, [
            ['status' => BetStatus::Won, 'odd' => '2.00'],
        ]);
        $this->codes($user);
        $unlock = AchievementUnlock::query()->where('user_id', $user->id)->where('code', 'primeiro-green')->firstOrFail();
        $when = $unlock->unlocked_at?->toIso8601String();

        DB::table('tickets')->where('id', $ticket->id)->update(['updated_at' => now()->addHour()]);
        app(AchievementUnlocker::class)->evaluate($user->id);
        app(AchievementUnlocker::class)->evaluate($user->id);

        $this->assertSame(1, AchievementUnlock::query()->where('user_id', $user->id)->where('code', 'primeiro-green')->count());
        $this->assertSame($when, $unlock->fresh()->unlocked_at?->toIso8601String());
    }

    public function test_old_history_unlocks_without_a_new_bet(): void
    {
        $user = User::factory()->create();
        $ticket = $this->give($user, BetStatus::Won, [
            ['status' => BetStatus::Won, 'odd' => '2.00'],
        ]);
        DB::table('tickets')->where('id', $ticket->id)->update([
            'created_at' => '2024-01-15 14:00:00',
            'updated_at' => '2024-01-15 15:00:00',
            'settled_at' => '2024-01-15 15:00:00',
        ]);
        DB::table('ticket_selections')->where('ticket_id', $ticket->id)->update([
            'created_at' => '2024-01-15 15:00:00',
            'updated_at' => '2024-01-15 15:00:00',
        ]);

        $this->assertSame(1, Ticket::query()->where('user_id', $user->id)->count());
        $this->codes($user);

        $green = AchievementUnlock::query()->where('user_id', $user->id)->where('code', 'primeiro-green')->firstOrFail();
        $placed = AchievementUnlock::query()->where('user_id', $user->id)->where('code', 'primeiro-bilhete')->firstOrFail();
        $this->assertSame('2024-01-15 15:00:00', $green->unlocked_at?->timezone('UTC')->format('Y-m-d H:i:s'));
        $this->assertSame('2024-01-15 14:00:00', $placed->unlocked_at?->timezone('UTC')->format('Y-m-d H:i:s'));
    }

    public function test_voids_pending_and_cancelled_tickets_do_not_award_wins(): void
    {
        $voided = User::factory()->create();
        $this->give($voided, BetStatus::Void, [
            ['status' => BetStatus::Void],
        ]);
        $this->assertSame(['primeiro-bilhete'], $this->codes($voided));

        $open = User::factory()->create();
        $this->give($open, BetStatus::Pending, [
            ['status' => BetStatus::Won, 'odd' => '3.00'],
        ]);
        $this->assertSame(['primeiro-bilhete'], $this->codes($open));

        $cancelled = User::factory()->create();
        $this->give($cancelled, BetStatus::Cancelled, [
            ['status' => BetStatus::Won, 'odd' => '4.00'],
        ]);
        $this->assertSame([], $this->codes($cancelled));
    }

    public function test_public_board_hides_private_progress_and_allows_an_empty_profile(): void
    {
        $empty = User::factory()->create();
        $this->getJson('/api/users/'.$empty->id.'/achievements')
            ->assertOk()
            ->assertJsonPath('data.unlocked', 0)
            ->assertJsonPath('data.total', 23)
            ->assertJsonPath('data.percent', '0.00')
            ->assertJsonPath('data.medals', []);
        $this->assertStringNotContainsString($empty->email, (string) $this->getJson('/api/users/'.$empty->id.'/achievements')->getContent());

        $user = User::factory()->create();
        $this->give($user, BetStatus::Won, [
            ['status' => BetStatus::Won, 'odd' => '2.00'],
        ]);

        $response = $this->getJson('/api/users/'.$user->id.'/achievements')->assertOk();
        $response->assertJsonPath('data.unlocked', 3);
        $response->assertJsonPath('data.medals.0.code', 'primeiro-green');
        $this->assertStringNotContainsString($user->email, (string) $response->getContent());
        $this->assertStringNotContainsString('unseen', (string) $response->getContent());
        $this->assertStringNotContainsString('current', (string) $response->getContent());
        $this->getJson('/api/users/999999/achievements')->assertNotFound();
    }

    public function test_guests_cannot_read_or_ack_private_achievements(): void
    {
        $user = User::factory()->create();
        $this->give($user, BetStatus::Pending, [
            ['status' => BetStatus::Pending],
        ]);

        $this->getJson('/api/me/achievements')->assertUnauthorized();
        $this->postJson('/api/me/achievements/seen', ['codes' => ['primeiro-bilhete']])->assertUnauthorized();

        $board = $this->actingAs($user)->getJson('/api/me/achievements')
            ->assertOk()
            ->assertJsonPath('data.unlocked', 1)
            ->assertJsonPath('data.total', 23)
            ->assertJsonPath('data.percent', '4.34')
            ->assertJsonPath('data.categories.0.id', 'primeiros-passos')
            ->assertJsonPath('data.categories.0.achievements.0.code', 'primeiro-bilhete')
            ->assertJsonPath('data.categories.0.achievements.0.current', '1')
            ->assertJsonPath('data.categories.0.achievements.1.current', '0')
            ->assertJsonPath('data.unseen.0.code', 'primeiro-bilhete');

        $this->assertStringNotContainsString($user->email, (string) $board->getContent());

        $this->actingAs($user)->postJson('/api/me/achievements/seen', [
            'codes' => ['primeiro-bilhete'],
        ])->assertOk();

        $this->actingAs($user)->getJson('/api/me/achievements')
            ->assertOk()
            ->assertJsonPath('data.unseen', []);

        $this->actingAs($user)->postJson('/api/me/achievements/seen', [
            'codes' => ['primeiro-bilhete'],
        ])->assertOk();
    }

    public function test_an_achievement_failure_does_not_block_settlement(): void
    {
        $user = User::factory()->create();
        $ticket = $this->give($user, BetStatus::Pending, [
            ['status' => BetStatus::Pending, 'odd' => '1.50'],
        ]);
        $results = new MapResultLookup;
        $results->fixtures[1000] = [
            'short' => 'FT',
            'regulation' => ['home' => 2, 'away' => 0],
            'halftime' => ['home' => 1, 'away' => 0],
            'extratime' => ['home' => null, 'away' => null],
            'penalty' => ['home' => null, 'away' => null],
            'goals' => ['home' => 2, 'away' => 0],
            'winner' => ['home' => null, 'away' => null],
            'updated_at' => null,
        ];
        $this->app->instance(\App\Services\Betting\ResultLookup::class, $results);
        $unlocks = $this->createMock(AchievementUnlocker::class);
        $unlocks->expects($this->once())->method('evaluate')->willThrowException(new RuntimeException('conquistas indisponíveis'));
        $this->app->instance(AchievementUnlocker::class, $unlocks);

        $run = $this->app->make(SettleTickets::class)->run();

        $this->assertSame(1, $run->settled);
        $this->assertSame(0, $run->failures);
        $this->assertSame(BetStatus::Won, $ticket->fresh()->status);
        $this->assertSame('2515.00', Credits::canonical($user->wallet()->firstOrFail()->balance));
        $this->assertSame(0, AchievementUnlock::query()->count());
    }

    public function test_settlement_unlocks_once_when_the_job_runs_again(): void
    {
        $user = User::factory()->create();
        $ticket = $this->give($user, BetStatus::Pending, [
            ['status' => BetStatus::Pending, 'odd' => '1.50'],
        ]);
        $results = new MapResultLookup;
        $results->fixtures[1000] = [
            'short' => 'FT',
            'regulation' => ['home' => 2, 'away' => 0],
            'halftime' => ['home' => null, 'away' => null],
            'extratime' => ['home' => null, 'away' => null],
            'penalty' => ['home' => null, 'away' => null],
            'goals' => ['home' => 2, 'away' => 0],
            'winner' => ['home' => null, 'away' => null],
            'updated_at' => null,
        ];
        $this->app->instance(\App\Services\Betting\ResultLookup::class, $results);

        $run = $this->app->make(SettleTickets::class)->run();
        $this->assertSame(1, $run->settled);
        $this->assertSame(BetStatus::Won, $ticket->fresh()->status);
        $this->assertContains('primeiro-green', $this->codes($user));
        $count = AchievementUnlock::query()->where('user_id', $user->id)->count();

        $again = $this->app->make(SettleTickets::class)->run();
        $this->assertSame(0, $again->settled);
        $this->assertSame('2515.00', Credits::canonical($user->wallet()->firstOrFail()->balance));
        $this->assertSame($count, AchievementUnlock::query()->where('user_id', $user->id)->count());
    }

    public function test_the_unique_key_rejects_a_duplicate_unlock(): void
    {
        $user = User::factory()->create();
        $row = [
            'user_id' => $user->id,
            'code' => 'primeiro-bilhete',
            'unlocked_at' => now(),
            'seen_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('achievement_unlocks')->insert($row);

        try {
            DB::table('achievement_unlocks')->insert($row);
            $this->fail('A segunda gravação da mesma conquista deveria falhar.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, AchievementUnlock::query()->where('user_id', $user->id)->count());
        }
    }

    /**
     * @param  list<array{status: BetStatus, odd?: string}>  $rows
     */
    private function give(User $user, BetStatus $status, array $rows): Ticket
    {
        $ticket = Ticket::query()->create([
            'user_id' => $user->id,
            'stake' => '10.00',
            'total_odd' => '2.00',
            'potential_return' => '15.00',
            'status' => $status,
            'request_hash' => hash('sha256', $user->id.'|'.$status->value.'|'.uniqid('', true)),
            'settled_at' => in_array($status, [BetStatus::Pending, BetStatus::Cancelled], true) ? null : now(),
            'cancelled_at' => $status === BetStatus::Cancelled ? now() : null,
        ]);

        foreach ($rows as $index => $row) {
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
                'odd' => $row['odd'] ?? '1.50',
                'status' => $row['status'],
                'result' => null,
            ]);
        }

        return $ticket;
    }

    private function fill(Ticket $ticket, int $count, BetStatus $status): void
    {
        $now = now();
        $rows = [];

        for ($index = 0; $index < $count; $index++) {
            $rows[] = [
                'ticket_id' => $ticket->id,
                'fixture_id' => 4000 + $index + (int) (microtime(true) * 1000) % 100000,
                'competition_id' => 71,
                'competition_name' => 'Serie A',
                'home_team' => 'Casa',
                'away_team' => 'Fora',
                'kickoff' => $now,
                'market' => 'result',
                'selection' => 'home',
                'line' => null,
                'odd' => '1.50',
                'status' => $status->value,
                'result' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('ticket_selections')->insert($chunk);
        }
    }

    /**
     * @return list<array{status: BetStatus}>
     */
    private function rows(int $count, BetStatus $status): array
    {
        return array_fill(0, $count, ['status' => $status]);
    }

    private function multiples(User $user, int $count): void
    {
        for ($index = 0; $index < $count; $index++) {
            $this->give($user, BetStatus::Won, [
                ['status' => BetStatus::Won, 'odd' => '1.40'],
                ['status' => BetStatus::Won, 'odd' => '1.40'],
            ]);
        }
    }

    private function singles(User $user, int $count, BetStatus $status): void
    {
        $ticketStatus = match ($status) {
            BetStatus::Won => BetStatus::Won,
            BetStatus::Void => BetStatus::Void,
            default => BetStatus::Lost,
        };

        for ($index = 0; $index < $count; $index++) {
            $this->give($user, $ticketStatus, [
                ['status' => $status, 'odd' => '1.20'],
            ]);
        }
    }

    private function points(string $odd): User
    {
        $user = User::factory()->create();
        $this->give($user, BetStatus::Won, [
            ['status' => BetStatus::Won, 'odd' => $odd],
        ]);

        return $user;
    }

    /**
     * @return list<string>
     */
    private function codes(User $user): array
    {
        app(AchievementUnlocker::class)->evaluate($user->id);
        $codes = AchievementUnlock::query()->where('user_id', $user->id)->pluck('code')->all();
        sort($codes);

        return $codes;
    }
}
