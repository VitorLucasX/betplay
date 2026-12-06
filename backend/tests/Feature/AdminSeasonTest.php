<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\Season;
use App\Models\SeasonStanding;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\Seasons\SeasonArchive;
use App\Services\Seasons\SeasonCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSeasonTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_and_common_users_cannot_open_the_admin_area(): void
    {
        $this->getJson('/api/admin/seasons')->assertUnauthorized();
        $this->postJson('/api/admin/seasons', [
            'name' => 'Invasao',
            'starts_at' => '2027-01-01 00:00:00',
            'ends_at' => '2027-02-01 00:00:00',
        ])->assertUnauthorized();
        $this->postJson('/api/admin/seasons/1/close')->assertUnauthorized();

        $user = User::factory()->create(['username' => 'ana', 'email' => 'ana@example.com']);
        $this->assertFalse($user->fresh()->is_admin);

        $this->actingAs($user)->getJson('/api/admin/seasons')->assertForbidden();
        $this->actingAs($user)->postJson('/api/admin/seasons', [
            'name' => 'Invasao',
            'starts_at' => '2027-01-01 00:00:00',
            'ends_at' => '2027-02-01 00:00:00',
        ])->assertForbidden();
        $open = app(SeasonCalendar::class)->open(
            'Aberta',
            null,
            CarbonImmutable::now()->subHour(),
            CarbonImmutable::now()->addDay(),
        );
        $this->actingAs($user)->postJson('/api/admin/seasons/'.$open->id.'/close')->assertForbidden();
        $this->assertNull($open->fresh()->frozen_at);
        $this->actingAs($user)->postJson('/api/admin/users', [
            'email' => 'ana@example.com',
        ])->assertNotFound();

        $this->assertSame(1, Season::query()->count());
        $this->assertFalse($user->fresh()->is_admin);
        $this->actingAs($user)->getJson('/api/wallet')->assertOk();
        $this->actingAs($user)->getJson('/api/ranking')->assertOk();
        $this->getJson('/api/seasons')->assertOk()->assertJsonPath('data.current.name', 'Aberta');
        $this->assertStringNotContainsString('is_admin', (string) $this->getJson('/api/users/'.$user->id.'/profile')->getContent());
        $this->assertStringNotContainsString('is_admin', (string) $this->getJson('/api/ranking')->getContent());
    }

    public function test_an_admin_receives_the_flag_only_on_the_own_session(): void
    {
        $admin = User::factory()->create(['username' => 'nara']);
        $admin->is_admin = true;
        $admin->save();

        $this->actingAs($admin)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('is_admin', true)
            ->assertJsonPath('username', 'nara');

        $profile = $this->getJson('/api/users/'.$admin->id.'/profile')->assertOk();
        $this->assertStringNotContainsString('is_admin', (string) $profile->getContent());
        $this->assertStringNotContainsString($admin->email, (string) $profile->getContent());
    }

    public function test_the_command_promotes_only_the_confirmed_user(): void
    {
        $user = User::factory()->create([
            'username' => 'ana',
            'email' => 'ana@example.com',
        ]);
        $other = User::factory()->create([
            'username' => 'bia',
            'email' => 'bia@example.com',
        ]);
        $this->assertFalse($user->fresh()->is_admin);
        $this->assertFalse($other->fresh()->is_admin);

        $this->artisan('users:make-admin', ['email' => 'ausente@example.com'])
            ->expectsOutputToContain('Nenhum usuário com esse e-mail.')
            ->assertFailed();

        $this->artisan('users:make-admin', ['email' => 'Ana@Example.com'])
            ->expectsConfirmation('Promover ana (ana@example.com) a administrador?', 'no')
            ->expectsOutputToContain('Nada foi alterado.')
            ->assertSuccessful();
        $this->assertFalse($user->fresh()->is_admin);

        $hash = $user->fresh()->password;
        $this->artisan('users:make-admin', ['email' => 'ana@example.com'])
            ->expectsConfirmation('Promover ana (ana@example.com) a administrador?', 'yes')
            ->expectsOutputToContain('Permissão concedida.')
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->is_admin);
        $this->assertFalse($other->fresh()->is_admin);
        $this->assertSame($hash, $user->fresh()->password);

        $this->artisan('users:make-admin', ['email' => 'ana@example.com'])
            ->expectsOutputToContain('ana já é administrador.')
            ->assertSuccessful();
    }

    public function test_an_admin_can_open_a_valid_season_and_list_every_scheduled_one(): void
    {
        $admin = $this->admin();
        $player = User::factory()->create(['username' => 'lia']);
        $balance = $player->wallet()->firstOrFail()->balance;
        $entries = WalletEntry::query()->count();
        $ranking = $this->globalPoints('lia');

        $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => ' Verão ',
            'description' => ' Janela de janeiro ',
            'starts_at' => '2027-01-01 00:00:00',
            'ends_at' => '2027-02-01 00:00:00',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Verão')
            ->assertJsonPath('data.description', 'Janela de janeiro');

        $first = Season::query()->firstOrFail();
        $this->assertSame('2027-01-01 03:00:00', $first->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-01 03:00:00', $first->ends_at->utc()->format('Y-m-d H:i:s'));

        $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => 'Outono',
            'description' => null,
            'starts_at' => '2027-05-01T00:00:00Z',
            'ends_at' => '2027-06-01T00:00:00Z',
        ])->assertCreated();

        $catalog = $this->actingAs($admin)->getJson('/api/admin/seasons')->assertOk();
        $this->assertSame(['Verão', 'Outono'], array_column($catalog->json('data.scheduled'), 'name'));
        $this->assertSame([], $catalog->json('data.current'));
        $this->assertSame([], $catalog->json('data.closed'));

        $public = $this->getJson('/api/seasons')->assertOk();
        $this->assertSame('Verão', $public->json('data.upcoming.name'));
        $this->assertNull($public->json('data.current'));
        $this->assertSame([], $public->json('data.history'));
        $this->assertSame($balance, $player->wallet()->firstOrFail()->balance);
        $this->assertSame($entries, WalletEntry::query()->count());
        $this->assertSame($ranking, $this->globalPoints('lia'));
    }

    public function test_invalid_and_overlapping_periods_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => 'Verão',
            'starts_at' => '2027-01-01 00:00:00',
            'ends_at' => '2027-02-01 00:00:00',
        ])->assertCreated();

        $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => 'Cruzada',
            'starts_at' => '2027-01-15 00:00:00',
            'ends_at' => '2027-01-20 00:00:00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['season']);

        $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => 'Invertida',
            'starts_at' => '2027-07-02 00:00:00',
            'ends_at' => '2027-07-01 00:00:00',
        ])->assertUnprocessable()->assertJsonPath('errors.season.0', 'O encerramento precisa ser depois do início.');

        $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => 'Quebrada',
            'starts_at' => 'ontem',
            'ends_at' => '2027-13-40 99:99',
        ])->assertUnprocessable()->assertJsonValidationErrors(['starts_at', 'ends_at']);

        $this->actingAs($admin)->postJson('/api/admin/seasons', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'starts_at', 'ends_at']);

        $this->assertSame(1, Season::query()->count());
    }

    public function test_closed_seasons_stay_frozen_and_have_no_write_route(): void
    {
        $admin = $this->admin();
        $player = User::factory()->create(['username' => 'lia']);
        $now = CarbonImmutable::now();
        $season = app(SeasonCalendar::class)->open('Fechada', 'Resultado final', $now->subDays(10), $now->subDay());
        $this->give($player, $now->subDays(3));
        $balance = $player->wallet()->firstOrFail()->balance;
        $ranking = $this->globalPoints('lia');

        app(SeasonArchive::class)->closeDue($now);
        $season->refresh();
        $frozenAt = $season->frozen_at?->utc()->format('Y-m-d H:i:s');
        $endsAt = $season->ends_at->utc()->format('Y-m-d H:i:s');
        $this->assertNotNull($frozenAt);
        $this->assertSame('20.00', $this->standingPoints($season));

        $this->actingAs($admin)->patchJson('/api/admin/seasons/'.$season->id, ['name' => 'Trocada'])->assertNotFound();
        $this->actingAs($admin)->deleteJson('/api/admin/seasons/'.$season->id)->assertNotFound();
        $this->actingAs($admin)->postJson('/api/admin/seasons/'.$season->id.'/close')
            ->assertUnprocessable()
            ->assertJsonPath('errors.season.0', 'Esta temporada já está encerrada.');
        $this->actingAs($admin)->patchJson('/api/admin/seasons', ['name' => 'Trocada'])->assertMethodNotAllowed();
        $this->actingAs($admin)->deleteJson('/api/admin/seasons')->assertMethodNotAllowed();

        $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => 'Seguinte',
            'starts_at' => '2027-03-01 00:00:00',
            'ends_at' => '2027-04-01 00:00:00',
        ])->assertCreated();

        $season->refresh();
        $this->assertSame('Fechada', $season->name);
        $this->assertSame('Resultado final', $season->description);
        $this->assertSame($frozenAt, $season->frozen_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame($endsAt, $season->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('20.00', $this->standingPoints($season));
        $this->getJson('/api/seasons/'.$season->id)
            ->assertOk()
            ->assertJsonPath('data.season.frozen', true)
            ->assertJsonPath('data.ranking.0.points', '20.00')
            ->assertJsonPath('data.season.champions.0.username', 'lia');

        $catalog = $this->actingAs($admin)->getJson('/api/admin/seasons')->assertOk();
        $this->assertSame('Fechada', $catalog->json('data.closed.0.name'));
        $this->assertTrue($catalog->json('data.closed.0.frozen'));
        $this->assertSame('lia', $catalog->json('data.closed.0.champions.0.username'));
        $this->assertSame('Seguinte', $catalog->json('data.scheduled.0.name'));
        $this->assertSame($balance, $player->wallet()->firstOrFail()->balance);
        $this->assertSame($ranking, $this->globalPoints('lia'));
    }

    public function test_an_admin_can_close_the_season_in_progress(): void
    {
        $admin = $this->admin();
        $player = User::factory()->create(['username' => 'lia']);
        $now = CarbonImmutable::now();
        $season = app(SeasonCalendar::class)->open('Atual', 'Janela aberta', $now->subHour(), $now->addDay());
        $scheduled = app(SeasonCalendar::class)->open('Futura', null, $now->addDays(2), $now->addDays(3));
        $this->give($player, $now->subMinutes(30));
        $balance = $player->wallet()->firstOrFail()->balance;
        $ranking = $this->globalPoints('lia');
        $scheduledEnd = $scheduled->ends_at->utc()->format('Y-m-d H:i:s');

        $this->actingAs($admin)->postJson('/api/admin/seasons/'.$scheduled->id.'/close')
            ->assertUnprocessable()
            ->assertJsonPath('errors.season.0', 'Só é possível encerrar uma temporada em andamento.');
        $this->assertNull($scheduled->fresh()->frozen_at);
        $this->assertSame($scheduledEnd, $scheduled->fresh()->ends_at->utc()->format('Y-m-d H:i:s'));

        $this->actingAs($admin)->postJson('/api/admin/seasons/'.$season->id.'/close')
            ->assertOk()
            ->assertJsonPath('data.name', 'Atual')
            ->assertJsonPath('data.frozen', true);

        $season->refresh();
        $this->assertNotNull($season->frozen_at);
        $this->assertTrue($season->ends_at->greaterThan($season->starts_at));
        $this->assertTrue($season->ends_at->lessThan($now->addDay()));
        $this->assertTrue($season->ends_at->greaterThan($now->subMinute()));
        $this->assertSame('20.00', $this->standingPoints($season));
        $this->assertSame('Atual', $season->name);

        $this->actingAs($admin)->postJson('/api/admin/seasons/'.$season->id.'/close')
            ->assertUnprocessable()
            ->assertJsonPath('errors.season.0', 'Esta temporada já está encerrada.');
        $this->assertSame('20.00', $this->standingPoints($season));

        $this->getJson('/api/seasons/'.$season->id)
            ->assertOk()
            ->assertJsonPath('data.season.status', 'encerrada')
            ->assertJsonPath('data.season.frozen', true)
            ->assertJsonPath('data.ranking.0.points', '20.00');
        $this->assertSame($balance, $player->wallet()->firstOrFail()->balance);
        $this->assertSame($ranking, $this->globalPoints('lia'));
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['username' => 'nara', 'email' => 'nara@example.com']);
        $admin->is_admin = true;
        $admin->save();

        return $admin;
    }

    private function give(User $user, CarbonImmutable $settledAt): void
    {
        $ticket = Ticket::query()->create([
            'user_id' => $user->id,
            'stake' => '10.00',
            'total_odd' => '2.00',
            'potential_return' => '20.00',
            'status' => BetStatus::Won,
            'request_hash' => hash('sha256', 'admin|'.$user->id.'|'.uniqid('', true)),
            'settled_at' => $settledAt,
        ]);

        $ticket->selections()->create([
            'fixture_id' => 9000 + $ticket->id,
            'competition_id' => 71,
            'competition_name' => 'Serie A',
            'home_team' => 'Casa',
            'away_team' => 'Fora',
            'kickoff' => $settledAt->subHour(),
            'market' => 'result',
            'selection' => 'home',
            'line' => null,
            'odd' => '2.00',
            'status' => BetStatus::Won,
            'result' => null,
        ]);
    }

    private function standingPoints(Season $season): string
    {
        return (string) SeasonStanding::query()
            ->where('season_id', $season->id)
            ->where('username', 'lia')
            ->firstOrFail()
            ->points;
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
}
