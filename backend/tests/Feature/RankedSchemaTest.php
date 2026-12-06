<?php

namespace Tests\Feature;

use App\Models\RankedSeasonResult;
use App\Models\Season;
use App\Models\SeasonStanding;
use App\Models\User;
use App\Models\UserRankedRating;
use App\Services\Seasons\SeasonArchive;
use App\Services\Seasons\SeasonCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RankedSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_seasons_default_to_off_and_public_writes_cannot_change_the_role(): void
    {
        $now = CarbonImmutable::parse('2027-08-01 12:00:00', 'UTC');
        $assigned = Season::query()->create([
            'name' => 'Forçada',
            'description' => null,
            'starts_at' => $now,
            'ends_at' => $now->addDay(),
            'ranked_role' => 'placement',
            'ranked_processed_at' => $now,
        ]);

        $this->assertNotContains('ranked_role', (new Season())->getFillable());
        $this->assertNotContains('ranked_processed_at', (new Season())->getFillable());
        $this->assertSame('off', $assigned->fresh()->ranked_role);
        $this->assertNull($assigned->fresh()->ranked_processed_at);

        $opened = app(SeasonCalendar::class)->open(
            'Calendário',
            null,
            $now->addDays(3),
            $now->addDays(10),
        );
        $this->assertSame('ladder', $opened->fresh()->ranked_role);

        $admin = User::factory()->create(['username' => 'nara', 'email' => 'nara@example.com']);
        $admin->is_admin = true;
        $admin->save();

        $created = $this->actingAs($admin)->postJson('/api/admin/seasons', [
            'name' => 'Pelo admin',
            'description' => 'continua fora',
            'starts_at' => '2027-11-01 00:00:00',
            'ends_at' => '2027-12-01 00:00:00',
            'ranked_role' => 'ladder',
        ])->assertCreated();

        $this->assertStringNotContainsString('ranked_role', (string) $created->getContent());
        $this->assertSame('ladder', Season::query()->where('name', 'Pelo admin')->firstOrFail()->ranked_role);
        $this->assertSame(
            ['off', 'ladder', 'ladder'],
            Season::query()->orderBy('id')->pluck('ranked_role')->all(),
        );

        $player = User::factory()->create([
            'username' => 'olivia',
            'email' => 'olivia@example.com',
            'state' => 'SP',
        ]);
        $profile = $this->actingAs($player)->patchJson('/api/user', [
            'state' => 'MG',
            'ranked_role' => 'ladder',
            'tier' => 23,
        ])->assertOk();
        $this->assertStringNotContainsString('ranked_role', (string) $profile->getContent());
        $this->assertSame('MG', $player->fresh()->state);
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $registered = $this->withCredentials()->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ])->postJson('/api/register', [
            'username' => 'recem',
            'email' => 'recem@example.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
            'state' => 'SP',
            'ranked_role' => 'placement',
        ])->assertCreated();
        $this->assertStringNotContainsString('ranked_role', (string) $registered->getContent());
        $this->assertSame(0, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertSame(0, UserRankedRating::query()->where('user_id', $player->id)->count());
    }

    public function test_ratings_and_results_store_one_row_per_user_without_seeding_patents(): void
    {
        $now = CarbonImmutable::parse('2027-08-01 12:00:00', 'UTC');
        $first = User::factory()->create(['username' => 'ana', 'state' => 'SP', 'avatar' => 'a1']);
        $second = User::factory()->create(['username' => 'bia', 'state' => 'RJ']);
        $season = app(SeasonCalendar::class)->open('Janela', null, $now, $now->addDays(7));
        $other = app(SeasonCalendar::class)->open('Seguinte', null, $now->addDays(8), $now->addDays(15));

        $this->assertSame(0, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());

        UserRankedRating::query()->create([
            'user_id' => $first->id,
            'tier' => 0,
            'season_id' => $season->id,
        ]);

        $result = RankedSeasonResult::query()->create([
            'season_id' => $season->id,
            'user_id' => $first->id,
            'username' => $first->username,
            'avatar' => $first->avatar,
            'state' => $first->state,
            'tier_before' => null,
            'tier_after' => 0,
            'movement' => 'placed',
            'division_position' => 1,
            'cohort_size' => 2,
            'points' => '45.00',
            'hits' => 2,
            'settled' => 3,
        ]);
        RankedSeasonResult::query()->create([
            'season_id' => $other->id,
            'user_id' => $first->id,
            'username' => 'ana',
            'avatar' => null,
            'state' => 'SP',
            'tier_before' => 0,
            'tier_after' => 1,
            'movement' => 'promoted',
            'division_position' => 1,
            'cohort_size' => 5,
            'points' => '10.00',
            'hits' => 1,
            'settled' => 4,
        ]);
        RankedSeasonResult::query()->create([
            'season_id' => $season->id,
            'user_id' => $second->id,
            'username' => 'bia',
            'avatar' => null,
            'state' => 'RJ',
            'tier_before' => 2,
            'tier_after' => 2,
            'movement' => 'stayed',
            'division_position' => 2,
            'cohort_size' => 2,
            'points' => '0.00',
            'hits' => 0,
            'settled' => 1,
        ]);

        $this->assertNull($result->fresh()->tier_before);
        $this->assertSame('45.00', $result->fresh()->points);
        $this->assertFalse($result->fresh()->division_champion);
        $this->assertSame('ana', $result->username);
        $this->assertSame(1, UserRankedRating::query()->count());
        $this->assertNull(UserRankedRating::query()->where('user_id', $second->id)->first());

        try {
            UserRankedRating::query()->create([
                'user_id' => $first->id,
                'tier' => 3,
                'season_id' => $other->id,
            ]);
            $this->fail('Um usuário não pode ter duas patentes atuais.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(0, UserRankedRating::query()->where('user_id', $first->id)->firstOrFail()->tier);
        }

        try {
            RankedSeasonResult::query()->create([
                'season_id' => $season->id,
                'user_id' => $first->id,
                'username' => 'ana-nova',
                'avatar' => null,
                'state' => 'SP',
                'tier_before' => 0,
                'tier_after' => 4,
                'movement' => 'promoted',
                'division_position' => 1,
                'cohort_size' => 2,
                'points' => '1.00',
                'hits' => 1,
                'settled' => 1,
            ]);
            $this->fail('Um usuário não pode ter dois resultados na mesma temporada.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame('ana', RankedSeasonResult::query()->where('season_id', $season->id)->where('user_id', $first->id)->firstOrFail()->username);
        }
    }

    public function test_ranked_checks_reject_unknown_roles_tiers_and_movements(): void
    {
        $now = CarbonImmutable::parse('2027-08-01 12:00:00', 'UTC');
        $user = User::factory()->create(['username' => 'ana']);
        $season = app(SeasonCalendar::class)->open('Janela', null, $now, $now->addDays(7));

        $this->expectCheckFailure(function () use ($user, $season): void {
            DB::table('user_ranked_ratings')->insert([
                'user_id' => $user->id,
                'tier' => 24,
                'season_id' => $season->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
        $this->expectCheckFailure(function () use ($user, $season): void {
            DB::table('ranked_season_results')->insert($this->resultRow($season->id, $user->id, [
                'movement' => 'subiu',
            ]));
        });
        $this->expectCheckFailure(function () use ($user, $season): void {
            DB::table('ranked_season_results')->insert($this->resultRow($season->id, $user->id, [
                'tier_after' => 30,
            ]));
        });
        $this->expectCheckFailure(function () use ($user, $season): void {
            DB::table('ranked_season_results')->insert($this->resultRow($season->id, $user->id, [
                'points' => '-1.00',
            ]));
        });
        $this->expectCheckFailure(function () use ($user, $season): void {
            DB::table('ranked_season_results')->insert($this->resultRow($season->id, $user->id, [
                'division_position' => 3,
                'cohort_size' => 2,
            ]));
        });
        $this->assertSame(0, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
    }

    public function test_closing_a_season_does_not_assign_ranked_data(): void
    {
        $now = CarbonImmutable::now();
        $user = User::factory()->create(['username' => 'ana']);
        $season = app(SeasonCalendar::class)->open('Encerrada', null, $now->subDays(4), $now->subMinute());

        $this->assertTrue(app(SeasonArchive::class)->close($season, $now));

        $this->assertSame('ladder', $season->fresh()->ranked_role);
        $this->assertNotNull($season->fresh()->frozen_at);
        $this->assertNotNull($season->fresh()->ranked_processed_at);
        $this->assertGreaterThan(0, SeasonStanding::query()->where('season_id', $season->id)->count());
        $this->assertSame(0, UserRankedRating::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function resultRow(int $seasonId, int $userId, array $overrides = []): array
    {
        return array_merge([
            'season_id' => $seasonId,
            'user_id' => $userId,
            'username' => 'ana',
            'avatar' => null,
            'state' => null,
            'tier_before' => null,
            'tier_after' => 0,
            'movement' => 'placed',
            'division_position' => 1,
            'cohort_size' => 1,
            'points' => '0.00',
            'hits' => 0,
            'settled' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    private function expectCheckFailure(callable $write): void
    {
        try {
            $write();
            $this->fail('A restrição da estrutura Ranked aceitou um valor inválido.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }
}
