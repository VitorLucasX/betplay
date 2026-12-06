<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Models\AchievementUnlock;
use App\Models\RankedSeasonResult;
use App\Models\Season;
use App\Models\SeasonStanding;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserRankedRating;
use App\Services\Ranked\RankedLadder;
use App\Services\Ranked\RankedSeasonClose;
use App\Services\Seasons\SeasonArchive;
use App\Services\Seasons\SeasonCalendar;
use App\Services\Seasons\SeasonScheduleException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class RankedCloseTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_a_season_gives_ferro_iii_only_to_who_settled(): void
    {
        $now = CarbonImmutable::now();
        $player = User::factory()->create(['username' => 'alta', 'state' => 'SP']);
        $idle = User::factory()->create(['username' => 'fora']);
        $season = $this->open('Fora', $now->subDays(4), $now->subHour());
        $this->give($player, BetStatus::Won, '2.00', $now->subDay());
        $wallets = $this->wallets();
        $achievements = AchievementUnlock::query()->count();
        $ranking = $this->globalPoints('alta');

        $archive = app(SeasonArchive::class);
        $this->assertTrue($archive->close($season, $now));
        $this->assertFalse($archive->close($season->fresh(), $now));

        $this->assertSame('ladder', $season->fresh()->ranked_role);
        $this->assertNotNull($season->fresh()->frozen_at);
        $this->assertNotNull($season->fresh()->ranked_processed_at);
        $this->assertSame(2, SeasonStanding::query()->count());
        $this->assertSame(RankedLadder::FERRO_III, (int) UserRankedRating::query()->where('user_id', $player->id)->value('tier'));
        $this->assertNull(UserRankedRating::query()->where('user_id', $idle->id)->first());
        $this->assertSame(1, RankedSeasonResult::query()->count());
        $this->assertSame($wallets, $this->wallets());
        $this->assertSame($achievements, AchievementUnlock::query()->count());
        $this->assertSame($ranking, $this->globalPoints('alta'));
    }

    public function test_a_placement_season_is_processed_once_from_the_frozen_table(): void
    {
        $now = CarbonImmutable::now();
        $alta = User::factory()->create(['username' => 'alta', 'state' => 'SP', 'avatar' => 'a1']);
        $media = User::factory()->create(['username' => 'media', 'state' => 'RJ', 'avatar' => 'a2']);
        $baixa = User::factory()->create(['username' => 'baixa', 'state' => 'MG', 'avatar' => 'a3']);
        $zero = User::factory()->create(['username' => 'zero', 'state' => 'BA', 'avatar' => 'a4']);
        User::factory()->create(['username' => 'fora', 'state' => 'PR', 'avatar' => 'a5']);
        $season = $this->role($this->open('Posicionamento', $now->subDays(6), $now->subHour()), 'placement');
        $this->give($alta, BetStatus::Won, '3.00', $now->subDays(2));
        $this->give($media, BetStatus::Won, '2.00', $now->subDays(2));
        $this->give($baixa, BetStatus::Won, '1.50', $now->subDays(2));
        $this->give($zero, BetStatus::Void, '4.00', $now->subDays(2));
        $wallets = $this->wallets();
        $ranking = $this->globalPoints('alta');

        $archive = app(SeasonArchive::class);
        $this->assertTrue($archive->close($season, $now));
        $this->assertFalse($archive->close($season->fresh(), $now));
        app(RankedSeasonClose::class)->apply($season->fresh());

        $this->assertSame(RankedLadder::FERRO_I, $this->tier('alta'));
        $this->assertSame(RankedLadder::FERRO_II, $this->tier('media'));
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('baixa'));
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('zero'));
        $this->assertNull(UserRankedRating::query()->where('user_id', User::query()->where('username', 'fora')->value('id'))->first());

        $this->assertNotNull($season->fresh()->ranked_processed_at);
        $histories = [
            $alta->id => [
                'username' => 'alta',
                'avatar' => 'a1',
                'state' => 'SP',
                'tier_before' => null,
                'tier_after' => RankedLadder::FERRO_I,
                'movement' => RankedSeasonClose::PLACED,
                'division_position' => 1,
                'cohort_size' => 1,
                'points' => '30.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => true,
            ],
            $media->id => [
                'username' => 'media',
                'avatar' => 'a2',
                'state' => 'RJ',
                'tier_before' => null,
                'tier_after' => RankedLadder::FERRO_II,
                'movement' => RankedSeasonClose::PLACED,
                'division_position' => 1,
                'cohort_size' => 1,
                'points' => '20.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => true,
            ],
            $baixa->id => [
                'username' => 'baixa',
                'avatar' => 'a3',
                'state' => 'MG',
                'tier_before' => null,
                'tier_after' => RankedLadder::FERRO_III,
                'movement' => RankedSeasonClose::PLACED,
                'division_position' => 1,
                'cohort_size' => 2,
                'points' => '15.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => true,
            ],
            $zero->id => [
                'username' => 'zero',
                'avatar' => 'a4',
                'state' => 'BA',
                'tier_before' => null,
                'tier_after' => RankedLadder::FERRO_III,
                'movement' => RankedSeasonClose::PLACED,
                'division_position' => 2,
                'cohort_size' => 2,
                'points' => '0.00',
                'hits' => 0,
                'settled' => 1,
                'division_champion' => false,
            ],
        ];

        foreach ($histories as $userId => $expected) {
            $this->assertHistory($userId, $expected);
        }

        $this->assertSame(4, RankedSeasonResult::query()->count());
        $this->assertSame(4, UserRankedRating::query()->count());
        $this->assertSame($season->id, UserRankedRating::query()->where('user_id', $alta->id)->firstOrFail()->season_id);

        $alta->username = 'alta_nova';
        $alta->avatar = 'photo';
        $alta->state = 'AM';
        $alta->save();
        $media->username = 'media_nova';
        $media->avatar = 'photo';
        $media->state = 'AM';
        $media->save();
        $baixa->username = 'baixa_nova';
        $baixa->avatar = 'photo';
        $baixa->state = 'AM';
        $baixa->save();
        $zero->username = 'zero_novo';
        $zero->avatar = 'photo';
        $zero->state = 'AM';
        $zero->save();

        foreach ($histories as $userId => $expected) {
            $this->assertHistory($userId, $expected);
        }

        $this->assertReplayDoesNotChange($season);
        $this->assertSame($wallets, $this->wallets());
        $this->assertSame($ranking, $this->globalPoints('alta_nova'));
    }

    public function test_a_ladder_season_moves_current_divisions_and_places_newcomers_in_iron_iii(): void
    {
        $now = CarbonImmutable::now();
        $odds = [
            'alfa' => ['odd' => '2.50', 'avatar' => 'a1', 'state' => 'SP'],
            'beta' => ['odd' => '2.20', 'avatar' => 'a2', 'state' => 'RJ'],
            'gala' => ['odd' => '2.00', 'avatar' => 'a3', 'state' => 'MG'],
            'delta' => ['odd' => '1.80', 'avatar' => 'a4', 'state' => 'BA'],
            'echo' => ['odd' => '1.50', 'avatar' => 'a5', 'state' => 'PR'],
        ];
        $rated = [];

        foreach ($odds as $username => $profile) {
            $user = User::factory()->create([
                'username' => $username,
                'state' => $profile['state'],
                'avatar' => $profile['avatar'],
            ]);
            UserRankedRating::query()->create([
                'user_id' => $user->id,
                'tier' => RankedLadder::OURO_II,
                'season_id' => null,
            ]);
            $this->give($user, BetStatus::Won, $profile['odd'], $now->subDay());
            $rated[$username] = $user;
        }

        $nova = User::factory()->create(['username' => 'nova', 'state' => 'SC', 'avatar' => 'a6']);
        $this->give($nova, BetStatus::Won, '4.00', $now->subDay());
        User::factory()->create(['username' => 'muro', 'state' => 'RS', 'avatar' => 'a7']);
        $season = $this->role($this->open('Escada', $now->subDays(5), $now->subHour()), 'ladder');
        $wallets = $this->wallets();

        $archive = app(SeasonArchive::class);
        $this->assertTrue($archive->close($season, $now));
        $this->assertFalse($archive->close($season->fresh(), $now));
        app(RankedSeasonClose::class)->apply($season->fresh());

        $this->assertSame(RankedLadder::OURO_I, $this->tier('alfa'));
        $this->assertSame(RankedLadder::OURO_II, $this->tier('beta'));
        $this->assertSame(RankedLadder::OURO_II, $this->tier('gala'));
        $this->assertSame(RankedLadder::OURO_II, $this->tier('delta'));
        $this->assertSame(RankedLadder::OURO_III, $this->tier('echo'));
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('nova'));
        $this->assertNull(UserRankedRating::query()->where('user_id', User::query()->where('username', 'muro')->value('id'))->first());

        $this->assertNotNull($season->fresh()->ranked_processed_at);
        $histories = [
            $rated['alfa']->id => [
                'username' => 'alfa',
                'avatar' => 'a1',
                'state' => 'SP',
                'tier_before' => RankedLadder::OURO_II,
                'tier_after' => RankedLadder::OURO_I,
                'movement' => RankedLadder::PROMOTED,
                'division_position' => 1,
                'cohort_size' => 5,
                'points' => '25.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => true,
            ],
            $rated['beta']->id => [
                'username' => 'beta',
                'avatar' => 'a2',
                'state' => 'RJ',
                'tier_before' => RankedLadder::OURO_II,
                'tier_after' => RankedLadder::OURO_II,
                'movement' => RankedLadder::STAYED,
                'division_position' => 2,
                'cohort_size' => 5,
                'points' => '22.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => false,
            ],
            $rated['gala']->id => [
                'username' => 'gala',
                'avatar' => 'a3',
                'state' => 'MG',
                'tier_before' => RankedLadder::OURO_II,
                'tier_after' => RankedLadder::OURO_II,
                'movement' => RankedLadder::STAYED,
                'division_position' => 3,
                'cohort_size' => 5,
                'points' => '20.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => false,
            ],
            $rated['delta']->id => [
                'username' => 'delta',
                'avatar' => 'a4',
                'state' => 'BA',
                'tier_before' => RankedLadder::OURO_II,
                'tier_after' => RankedLadder::OURO_II,
                'movement' => RankedLadder::STAYED,
                'division_position' => 4,
                'cohort_size' => 5,
                'points' => '18.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => false,
            ],
            $rated['echo']->id => [
                'username' => 'echo',
                'avatar' => 'a5',
                'state' => 'PR',
                'tier_before' => RankedLadder::OURO_II,
                'tier_after' => RankedLadder::OURO_III,
                'movement' => RankedLadder::RELEGATED,
                'division_position' => 5,
                'cohort_size' => 5,
                'points' => '15.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => false,
            ],
            $nova->id => [
                'username' => 'nova',
                'avatar' => 'a6',
                'state' => 'SC',
                'tier_before' => null,
                'tier_after' => RankedLadder::FERRO_III,
                'movement' => RankedSeasonClose::PLACED,
                'division_position' => 1,
                'cohort_size' => 1,
                'points' => '40.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => true,
            ],
        ];

        foreach ($histories as $userId => $expected) {
            $this->assertHistory($userId, $expected);
        }

        $this->assertSame(6, RankedSeasonResult::query()->count());
        $this->assertSame($season->id, UserRankedRating::query()->where('user_id', $rated['alfa']->id)->firstOrFail()->season_id);

        foreach ([$rated['alfa'], $rated['beta'], $rated['gala'], $rated['delta'], $rated['echo'], $nova] as $user) {
            $user->username = $user->username.'_novo';
            $user->avatar = 'photo';
            $user->state = 'AM';
            $user->save();
        }

        foreach ($histories as $userId => $expected) {
            $this->assertHistory($userId, $expected);
        }

        $this->assertReplayDoesNotChange($season);
        $this->assertSame($wallets, $this->wallets());
    }

    public function test_a_ranked_failure_rolls_the_freeze_back_and_a_later_close_can_proceed(): void
    {
        $now = CarbonImmutable::now();
        $player = User::factory()->create(['username' => 'alta', 'state' => 'SP']);
        $season = $this->role($this->open('Instavel', $now->subDay(), $now->addDay()), 'placement');
        $this->give($player, BetStatus::Won, '2.00', $now->subHour());
        $endsAt = $season->ends_at->utc()->format('Y-m-d H:i:s');
        $fail = true;
        RankedSeasonResult::created(function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('Falha de prova.');
            }
        });

        try {
            app(SeasonArchive::class)->finish($season, $now);
            $this->fail('A falha do Ranked precisa desfazer o fechamento.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Falha de prova.', $exception->getMessage());
        } finally {
            $fail = false;
        }

        $fresh = $season->fresh();
        $this->assertSame($endsAt, $fresh->ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertNull($fresh->frozen_at);
        $this->assertNull($fresh->ranked_processed_at);
        $this->assertSame('placement', $fresh->ranked_role);
        $this->assertNotNull($player->fresh());
        $this->assertSame(0, SeasonStanding::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertSame(0, UserRankedRating::query()->count());

        $closed = app(SeasonArchive::class)->finish($fresh, $now);

        $this->assertNotNull($closed->fresh()->frozen_at);
        $this->assertNotNull($closed->fresh()->ranked_processed_at);
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('alta'));
        $this->assertSame(1, RankedSeasonResult::query()->count());
        $result = RankedSeasonResult::query()->where('username', 'alta')->firstOrFail();
        $this->assertSame('20.00', $result->points);
        $this->assertTrue($result->division_champion);
        $this->assertReplayDoesNotChange($closed);

        try {
            app(SeasonArchive::class)->finish($closed->fresh(), $now->addMinute());
            $this->fail('A segunda tentativa não pode reprocessar a temporada.');
        } catch (SeasonScheduleException) {
            $this->assertSame(1, RankedSeasonResult::query()->count());
            $this->assertSame(RankedLadder::FERRO_III, $this->tier('alta'));
        }
    }

    public function test_parallel_ranked_close_is_reserved_for_dedicated_postgres(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $dedicated = getenv('BETPLAY_CONCURRENCY_DSN');

        if ($connection !== 'pgsql' || $database === '' || $database === 'betplay' || ! is_string($dedicated) || $dedicated === '' || str_contains($dedicated, 'dbname=betplay')) {
            $this->markTestSkipped('FOR UPDATE de duas conexões no mesmo fechamento fica para um PostgreSQL dedicado. O SQLite e o banco de desenvolvimento não entram nesta prova. A proteção é o lock da temporada, o marcador ranked_processed_at na mesma transação e a unicidade de usuário por temporada.');
        }
    }

    public function test_an_off_season_freezes_without_ranked_rows(): void
    {
        $now = CarbonImmutable::now();
        $rated = User::factory()->create(['username' => 'veterano', 'state' => 'SP', 'avatar' => 'a1']);
        $settled = User::factory()->create(['username' => 'novo', 'state' => 'RJ', 'avatar' => 'a2']);
        UserRankedRating::query()->create([
            'user_id' => $rated->id,
            'tier' => RankedLadder::OURO_II,
            'season_id' => null,
        ]);
        $season = $this->role($this->open('Fora da escada', $now->subDays(3), $now->subHour()), 'off');
        $this->give($rated, BetStatus::Won, '3.00', $now->subDay());
        $this->give($settled, BetStatus::Won, '2.00', $now->subDay());
        $wallets = $this->wallets();

        $archive = app(SeasonArchive::class);
        $this->assertTrue($archive->close($season, $now));
        $this->assertFalse($archive->close($season->fresh(), $now));

        $fresh = $season->fresh();
        $this->assertSame('off', $fresh->ranked_role);
        $this->assertNotNull($fresh->frozen_at);
        $this->assertNull($fresh->ranked_processed_at);
        $this->assertSame(2, SeasonStanding::query()->where('season_id', $season->id)->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertSame(1, UserRankedRating::query()->count());
        $rating = UserRankedRating::query()->where('user_id', $rated->id)->firstOrFail();
        $this->assertSame(RankedLadder::OURO_II, (int) $rating->tier);
        $this->assertNull($rating->season_id);
        $this->assertNull(UserRankedRating::query()->where('user_id', $settled->id)->first());
        $this->assertSame($wallets, $this->wallets());
    }

    public function test_a_second_placement_does_not_replace_existing_patents(): void
    {
        $now = CarbonImmutable::now();
        $veteran = $this->rated('veterano', 'a1', 'SP', RankedLadder::OURO_II);
        $novo = User::factory()->create(['username' => 'novo', 'state' => 'RJ', 'avatar' => 'a2']);
        $calouro = User::factory()->create(['username' => 'calouro', 'state' => 'MG', 'avatar' => 'a3']);
        $zero = User::factory()->create(['username' => 'zero', 'state' => 'BA', 'avatar' => 'a4']);
        $fora = User::factory()->create(['username' => 'fora', 'state' => 'PR', 'avatar' => 'a5']);
        $ladder = $this->role($this->open('Escada previa', $now->subDays(20), $now->subDays(10)), 'ladder');
        $this->give($veteran, BetStatus::Won, '2.50', $now->subDays(12));

        $this->assertTrue(app(SeasonArchive::class)->close($ladder, $now->subDays(10)));
        $this->assertSame(RankedLadder::OURO_II, $this->tier('veterano'));
        $this->assertHistory($veteran->id, [
            'username' => 'veterano',
            'avatar' => 'a1',
            'state' => 'SP',
            'tier_before' => RankedLadder::OURO_II,
            'tier_after' => RankedLadder::OURO_II,
            'movement' => RankedLadder::STAYED,
            'division_position' => 1,
            'cohort_size' => 1,
            'points' => '25.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => true,
        ]);

        $placement = $this->role($this->open('Segundo posicionamento', $now->subDays(9), $now->subHour()), 'placement');
        $this->give($veteran, BetStatus::Won, '8.00', $now->subDays(2));
        $this->give($novo, BetStatus::Won, '3.00', $now->subDays(2));
        $this->give($calouro, BetStatus::Won, '2.00', $now->subDays(2));
        $this->give($zero, BetStatus::Void, '4.00', $now->subDays(2));
        $wallets = $this->wallets();

        $this->assertTrue(app(SeasonArchive::class)->close($placement, $now));
        $this->assertFalse(app(SeasonArchive::class)->close($placement->fresh(), $now));

        $this->assertSame(RankedLadder::OURO_II, $this->tier('veterano'));
        $this->assertSame($ladder->id, (int) UserRankedRating::query()->where('user_id', $veteran->id)->value('season_id'));
        $this->assertSame(1, RankedSeasonResult::query()->where('user_id', $veteran->id)->count());
        $this->assertHistory($veteran->id, [
            'username' => 'veterano',
            'avatar' => 'a1',
            'state' => 'SP',
            'tier_before' => RankedLadder::OURO_II,
            'tier_after' => RankedLadder::OURO_II,
            'movement' => RankedLadder::STAYED,
            'division_position' => 1,
            'cohort_size' => 1,
            'points' => '25.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => true,
        ]);
        $this->assertSame(RankedLadder::FERRO_I, $this->tier('novo'));
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('calouro'));
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('zero'));
        $this->assertNull(UserRankedRating::query()->where('user_id', $fora->id)->first());
        $this->assertHistory($novo->id, [
            'username' => 'novo',
            'avatar' => 'a2',
            'state' => 'RJ',
            'tier_before' => null,
            'tier_after' => RankedLadder::FERRO_I,
            'movement' => RankedSeasonClose::PLACED,
            'division_position' => 1,
            'cohort_size' => 1,
            'points' => '30.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => true,
        ]);
        $this->assertHistory($calouro->id, [
            'username' => 'calouro',
            'avatar' => 'a3',
            'state' => 'MG',
            'tier_before' => null,
            'tier_after' => RankedLadder::FERRO_III,
            'movement' => RankedSeasonClose::PLACED,
            'division_position' => 1,
            'cohort_size' => 2,
            'points' => '20.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => true,
        ]);
        $this->assertHistory($zero->id, [
            'username' => 'zero',
            'avatar' => 'a4',
            'state' => 'BA',
            'tier_before' => null,
            'tier_after' => RankedLadder::FERRO_III,
            'movement' => RankedSeasonClose::PLACED,
            'division_position' => 2,
            'cohort_size' => 2,
            'points' => '0.00',
            'hits' => 0,
            'settled' => 1,
            'division_champion' => false,
        ]);
        $this->assertSame(4, RankedSeasonResult::query()->count());
        $this->assertSame(4, UserRankedRating::query()->count());
        $this->assertNotNull($placement->fresh()->ranked_processed_at);
        $this->assertReplayDoesNotChange($placement);
        $this->assertSame($wallets, $this->wallets());
        $this->assertSame('105.00', $this->globalPoints('veterano'));
    }

    public function test_a_placement_without_eligible_players_is_marked_and_not_recalculated(): void
    {
        $now = CarbonImmutable::now();
        $player = User::factory()->create(['username' => 'mudo', 'state' => 'SP', 'avatar' => 'a1']);
        User::factory()->create(['username' => 'outro', 'state' => 'RJ', 'avatar' => 'a2']);
        $season = $this->role($this->open('Vazia', $now->subDays(3), $now->subHour()), 'placement');

        app(RankedSeasonClose::class)->apply($season);

        $this->assertNull($season->fresh()->frozen_at);
        $this->assertNull($season->fresh()->ranked_processed_at);
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertSame(0, UserRankedRating::query()->count());

        $fail = true;
        Season::saving(function (Season $saving) use (&$fail): void {
            if ($fail && $saving->ranked_processed_at !== null) {
                throw new RuntimeException('Falha de prova.');
            }
        });

        try {
            app(SeasonArchive::class)->close($season, $now);
            $this->fail('A falha do marcador precisa desfazer o fechamento.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Falha de prova.', $exception->getMessage());
        } finally {
            $fail = false;
        }

        $this->assertNull($season->fresh()->frozen_at);
        $this->assertNull($season->fresh()->ranked_processed_at);
        $this->assertSame(0, SeasonStanding::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertSame(0, UserRankedRating::query()->count());

        $this->assertTrue(app(SeasonArchive::class)->close($season->fresh(), $now));
        $this->assertNotNull($season->fresh()->ranked_processed_at);
        $this->assertSame(2, SeasonStanding::query()->count());
        $this->assertSame(0, RankedSeasonResult::query()->count());

        SeasonStanding::query()->where('user_id', $player->id)->update([
            'points' => '80.00',
            'hits' => 4,
            'settled' => 4,
        ]);
        UserRankedRating::query()->create([
            'user_id' => $player->id,
            'tier' => RankedLadder::OURO_I,
            'season_id' => null,
        ]);

        $this->assertReplayDoesNotChange($season);
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $rating = UserRankedRating::query()->where('user_id', $player->id)->firstOrFail();
        $this->assertSame(RankedLadder::OURO_I, (int) $rating->tier);
        $this->assertNull($rating->season_id);
    }

    public function test_a_ladder_without_eligible_players_is_marked_and_not_recalculated(): void
    {
        $now = CarbonImmutable::now();
        $player = User::factory()->create(['username' => 'mudo', 'state' => 'SP', 'avatar' => 'a1']);
        $season = $this->role($this->open('Escada vazia', $now->subDays(4), $now->subHour()), 'ladder');

        $this->assertTrue(app(SeasonArchive::class)->close($season, $now));

        $this->assertNotNull($season->fresh()->ranked_processed_at);
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $this->assertSame(0, UserRankedRating::query()->count());

        SeasonStanding::query()->where('user_id', $player->id)->update([
            'points' => '80.00',
            'hits' => 4,
            'settled' => 4,
        ]);
        UserRankedRating::query()->create([
            'user_id' => $player->id,
            'tier' => RankedLadder::OURO_I,
            'season_id' => null,
        ]);

        $this->assertReplayDoesNotChange($season);
        $this->assertSame(0, RankedSeasonResult::query()->count());
        $rating = UserRankedRating::query()->where('user_id', $player->id)->firstOrFail();
        $this->assertSame(RankedLadder::OURO_I, (int) $rating->tier);
        $this->assertNull($rating->season_id);
    }

    public function test_division_champions_record_a_tie_and_a_scoreless_division(): void
    {
        $now = CarbonImmutable::now();
        $leaders = [
            'lia' => ['avatar' => 'a1', 'state' => 'SP'],
            'leo' => ['avatar' => 'a2', 'state' => 'RJ'],
        ];
        $scoreless = [
            'zara' => ['avatar' => 'a3', 'state' => 'MG'],
            'zeca' => ['avatar' => 'a4', 'state' => 'BA'],
        ];
        $empty = [
            'vazio1' => ['avatar' => 'a5', 'state' => 'PR'],
            'vazio2' => ['avatar' => 'a6', 'state' => 'SC'],
            'vazio3' => ['avatar' => 'a7', 'state' => 'RS'],
            'vazio4' => ['avatar' => 'a8', 'state' => 'CE'],
            'vazio5' => ['avatar' => 'photo', 'state' => 'PE'],
        ];
        $users = [];

        foreach ($leaders as $username => $profile) {
            $users[$username] = $this->rated($username, $profile['avatar'], $profile['state'], RankedLadder::BRONZE_II);
            $this->give($users[$username], BetStatus::Won, '2.00', $now->subDay());
        }

        foreach ($scoreless as $username => $profile) {
            $users[$username] = $this->rated($username, $profile['avatar'], $profile['state'], RankedLadder::BRONZE_II);
            $this->give($users[$username], BetStatus::Void, '3.00', $now->subDay());
        }

        foreach ($empty as $username => $profile) {
            $users[$username] = $this->rated($username, $profile['avatar'], $profile['state'], RankedLadder::PRATA_II);
            $this->give($users[$username], BetStatus::Void, '1.50', $now->subDay());
        }

        $season = $this->role($this->open('Titulos', $now->subDays(5), $now->subHour()), 'ladder');
        $wallets = $this->wallets();

        $this->assertTrue(app(SeasonArchive::class)->close($season, $now));

        foreach ($leaders as $username => $profile) {
            $this->assertHistory($users[$username]->id, [
                'username' => $username,
                'avatar' => $profile['avatar'],
                'state' => $profile['state'],
                'tier_before' => RankedLadder::BRONZE_II,
                'tier_after' => RankedLadder::BRONZE_II,
                'movement' => RankedLadder::STAYED,
                'division_position' => 1,
                'cohort_size' => 4,
                'points' => '20.00',
                'hits' => 1,
                'settled' => 1,
                'division_champion' => true,
            ]);
        }

        foreach ($scoreless as $username => $profile) {
            $this->assertHistory($users[$username]->id, [
                'username' => $username,
                'avatar' => $profile['avatar'],
                'state' => $profile['state'],
                'tier_before' => RankedLadder::BRONZE_II,
                'tier_after' => RankedLadder::BRONZE_II,
                'movement' => RankedLadder::STAYED,
                'division_position' => 3,
                'cohort_size' => 4,
                'points' => '0.00',
                'hits' => 0,
                'settled' => 1,
                'division_champion' => false,
            ]);
        }

        foreach ($empty as $username => $profile) {
            $this->assertHistory($users[$username]->id, [
                'username' => $username,
                'avatar' => $profile['avatar'],
                'state' => $profile['state'],
                'tier_before' => RankedLadder::PRATA_II,
                'tier_after' => RankedLadder::PRATA_II,
                'movement' => RankedLadder::STAYED,
                'division_position' => 1,
                'cohort_size' => 5,
                'points' => '0.00',
                'hits' => 0,
                'settled' => 1,
                'division_champion' => false,
            ]);
        }

        $this->assertSame(2, RankedSeasonResult::query()->where('division_champion', true)->count());
        $this->assertSame(0, RankedSeasonResult::query()->where('movement', '!=', RankedLadder::STAYED)->count());
        $this->assertSame(RankedLadder::BRONZE_II, $this->tier('lia'));
        $this->assertSame(RankedLadder::PRATA_II, $this->tier('vazio1'));

        foreach ($users as $user) {
            $user->username = $user->username.'_novo';
            $user->avatar = $user->avatar === 'photo' ? 'a1' : 'photo';
            $user->state = 'AM';
            $user->save();
        }

        $this->assertHistory($users['lia']->id, [
            'username' => 'lia',
            'avatar' => 'a1',
            'state' => 'SP',
            'tier_before' => RankedLadder::BRONZE_II,
            'tier_after' => RankedLadder::BRONZE_II,
            'movement' => RankedLadder::STAYED,
            'division_position' => 1,
            'cohort_size' => 4,
            'points' => '20.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => true,
        ]);
        $this->assertHistory($users['vazio5']->id, [
            'username' => 'vazio5',
            'avatar' => 'photo',
            'state' => 'PE',
            'tier_before' => RankedLadder::PRATA_II,
            'tier_after' => RankedLadder::PRATA_II,
            'movement' => RankedLadder::STAYED,
            'division_position' => 1,
            'cohort_size' => 5,
            'points' => '0.00',
            'hits' => 0,
            'settled' => 1,
            'division_champion' => false,
        ]);
        $this->assertReplayDoesNotChange($season);
        $this->assertSame($wallets, $this->wallets());
    }

    public function test_closing_a_season_keeps_a_player_without_a_state(): void
    {
        $now = CarbonImmutable::now();
        $sem = User::factory()->create(['username' => 'sem_uf', 'state' => null, 'avatar' => 'a1']);
        $paulista = User::factory()->create(['username' => 'paulista', 'state' => 'SP', 'avatar' => 'a2']);
        $ocioso = User::factory()->create(['username' => 'ocioso', 'state' => null, 'avatar' => 'a3']);
        $season = $this->role($this->open('Sem UF', $now->subDays(4), $now->subHour()), 'ladder');
        $this->give($sem, BetStatus::Won, '2.00', $now->subDay());
        $this->give($paulista, BetStatus::Won, '1.50', $now->subDay());
        $wallets = $this->wallets();

        $this->assertTrue(app(SeasonArchive::class)->close($season, $now));
        $this->assertFalse(app(SeasonArchive::class)->close($season->fresh(), $now));

        $fresh = $season->fresh();
        $this->assertSame('ladder', $fresh->ranked_role);
        $this->assertNotNull($fresh->frozen_at);
        $this->assertNotNull($fresh->ranked_processed_at);
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('sem_uf'));
        $this->assertSame(RankedLadder::FERRO_III, $this->tier('paulista'));
        $this->assertNull(UserRankedRating::query()->where('user_id', $ocioso->id)->first());
        $this->assertSame(2, RankedSeasonResult::query()->count());
        $this->assertSame(3, SeasonStanding::query()->where('season_id', $season->id)->count());

        $this->assertHistory($sem->id, [
            'username' => 'sem_uf',
            'avatar' => 'a1',
            'state' => null,
            'tier_before' => null,
            'tier_after' => RankedLadder::FERRO_III,
            'movement' => RankedSeasonClose::PLACED,
            'division_position' => 1,
            'cohort_size' => 2,
            'points' => '20.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => true,
        ]);
        $this->assertHistory($paulista->id, [
            'username' => 'paulista',
            'avatar' => 'a2',
            'state' => 'SP',
            'tier_before' => null,
            'tier_after' => RankedLadder::FERRO_III,
            'movement' => RankedSeasonClose::PLACED,
            'division_position' => 2,
            'cohort_size' => 2,
            'points' => '15.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => false,
        ]);

        $standing = SeasonStanding::query()->where('user_id', $sem->id)->firstOrFail();
        $this->assertNull($standing->state);
        $this->assertSame('sem_uf', $standing->username);
        $this->assertSame('a1', $standing->avatar);
        $this->assertSame('20.00', $standing->points);
        $this->assertSame(1, $standing->hits);
        $this->assertSame(1, $standing->settled);
        $this->assertSame(1, $standing->position);
        $idle = SeasonStanding::query()->where('user_id', $ocioso->id)->firstOrFail();
        $this->assertNull($idle->state);
        $this->assertSame('0.00', $idle->points);
        $this->assertSame(0, $idle->settled);
        $this->assertSame(3, $idle->position);
        $this->assertNull(RankedSeasonResult::query()->where('user_id', $ocioso->id)->first());

        $frozen = collect($this->getJson('/api/seasons/'.$season->id)->assertOk()->json('data.ranking'))
            ->firstWhere('username', 'sem_uf');
        $this->assertSame(1, $frozen['position']);
        $this->assertSame('20.00', $frozen['points']);
        $this->assertNull($frozen['state']);
        $this->assertSame('a1', $frozen['avatar']);
        $this->assertSame(
            ['paulista'],
            array_column($this->getJson('/api/seasons/'.$season->id.'?state=SP')->assertOk()->json('data.ranking'), 'username'),
        );

        $sem->username = 'sem_nova';
        $sem->state = 'MG';
        $sem->avatar = 'photo';
        $sem->save();

        $this->assertHistory($sem->id, [
            'username' => 'sem_uf',
            'avatar' => 'a1',
            'state' => null,
            'tier_before' => null,
            'tier_after' => RankedLadder::FERRO_III,
            'movement' => RankedSeasonClose::PLACED,
            'division_position' => 1,
            'cohort_size' => 2,
            'points' => '20.00',
            'hits' => 1,
            'settled' => 1,
            'division_champion' => true,
        ]);
        $preserved = SeasonStanding::query()->where('user_id', $sem->id)->firstOrFail();
        $this->assertNull($preserved->state);
        $this->assertSame('sem_uf', $preserved->username);
        $this->assertSame(1, $preserved->position);
        $again = collect($this->getJson('/api/seasons/'.$season->id)->assertOk()->json('data.ranking'))
            ->firstWhere('username', 'sem_uf');
        $this->assertNull($again['state']);
        $this->assertSame('20.00', $again['points']);
        $this->assertSame(1, $again['position']);
        $this->assertReplayDoesNotChange($season);
        $this->assertSame($wallets, $this->wallets());
        $this->assertSame('20.00', $this->globalPoints('sem_nova'));
    }

    public function test_a_tied_quota_group_stays_together_through_the_close(): void
    {
        $now = CarbonImmutable::now();
        $definitions = [
            'topo' => ['odd' => '2.50', 'points' => '25.00', 'avatar' => 'a1', 'state' => 'SP', 'movement' => RankedLadder::PROMOTED, 'tier' => RankedLadder::OURO_I, 'position' => 1, 'champion' => true],
            'par' => ['odd' => '2.20', 'points' => '22.00', 'avatar' => 'a2', 'state' => 'RJ', 'movement' => RankedLadder::STAYED, 'tier' => RankedLadder::OURO_II, 'position' => 2, 'champion' => false],
            'impar' => ['odd' => '2.20', 'points' => '22.00', 'avatar' => 'a3', 'state' => 'MG', 'movement' => RankedLadder::STAYED, 'tier' => RankedLadder::OURO_II, 'position' => 2, 'champion' => false],
            'quarto' => ['odd' => '2.00', 'points' => '20.00', 'avatar' => 'a4', 'state' => 'BA', 'movement' => RankedLadder::STAYED, 'tier' => RankedLadder::OURO_II, 'position' => 4, 'champion' => false],
            'quinto' => ['odd' => '1.80', 'points' => '18.00', 'avatar' => 'a5', 'state' => 'PR', 'movement' => RankedLadder::STAYED, 'tier' => RankedLadder::OURO_II, 'position' => 5, 'champion' => false],
            'sexto' => ['odd' => '1.70', 'points' => '17.00', 'avatar' => 'a6', 'state' => 'SC', 'movement' => RankedLadder::STAYED, 'tier' => RankedLadder::OURO_II, 'position' => 6, 'champion' => false],
            'setimo' => ['odd' => '1.60', 'points' => '16.00', 'avatar' => 'a7', 'state' => 'RS', 'movement' => RankedLadder::STAYED, 'tier' => RankedLadder::OURO_II, 'position' => 7, 'champion' => false],
            'oitavo' => ['odd' => '1.50', 'points' => '15.00', 'avatar' => 'a8', 'state' => 'CE', 'movement' => RankedLadder::STAYED, 'tier' => RankedLadder::OURO_II, 'position' => 8, 'champion' => false],
            'nono' => ['odd' => '1.40', 'points' => '14.00', 'avatar' => 'a9', 'state' => 'PE', 'movement' => RankedLadder::RELEGATED, 'tier' => RankedLadder::OURO_III, 'position' => 9, 'champion' => false],
            'decimo' => ['odd' => '1.30', 'points' => '13.00', 'avatar' => 'a10', 'state' => 'AM', 'movement' => RankedLadder::RELEGATED, 'tier' => RankedLadder::OURO_III, 'position' => 10, 'champion' => false],
        ];
        $users = [];

        foreach ($definitions as $username => $profile) {
            $users[$username] = $this->rated($username, $profile['avatar'], $profile['state'], RankedLadder::OURO_II);
            $this->give($users[$username], BetStatus::Won, $profile['odd'], $now->subDay());
        }

        $season = $this->role($this->open('Cota empatada', $now->subDays(5), $now->subHour()), 'ladder');
        $wallets = $this->wallets();

        $this->assertTrue(app(SeasonArchive::class)->close($season, $now));
        $this->assertFalse(app(SeasonArchive::class)->close($season->fresh(), $now));

        $fresh = $season->fresh();
        $this->assertNotNull($fresh->frozen_at);
        $this->assertNotNull($fresh->ranked_processed_at);
        $this->assertSame(10, RankedSeasonResult::query()->count());
        $this->assertSame(10, UserRankedRating::query()->count());
        $this->assertSame(10, SeasonStanding::query()->where('season_id', $season->id)->count());
        $this->assertSame(1, RankedSeasonResult::query()->where('division_champion', true)->count());

        foreach ($definitions as $username => $profile) {
            $this->assertSame($profile['tier'], $this->tier($username));
            $this->assertHistory($users[$username]->id, [
                'username' => $username,
                'avatar' => $profile['avatar'],
                'state' => $profile['state'],
                'tier_before' => RankedLadder::OURO_II,
                'tier_after' => $profile['tier'],
                'movement' => $profile['movement'],
                'division_position' => $profile['position'],
                'cohort_size' => 10,
                'points' => $profile['points'],
                'hits' => 1,
                'settled' => 1,
                'division_champion' => $profile['champion'],
            ]);
            $this->assertLessThanOrEqual(1, abs($profile['tier'] - RankedLadder::OURO_II));

            $standing = SeasonStanding::query()->where('user_id', $users[$username]->id)->firstOrFail();
            $this->assertSame($username, $standing->username);
            $this->assertSame($profile['avatar'], $standing->avatar);
            $this->assertSame($profile['state'], $standing->state);
            $this->assertSame($profile['points'], $standing->points);
            $this->assertSame($profile['position'], $standing->position);
            $this->assertSame(1, $standing->hits);
            $this->assertSame(1, $standing->settled);
        }

        $this->assertSame(RankedLadder::STAYED, RankedSeasonResult::query()->where('username', 'par')->firstOrFail()->movement);
        $this->assertSame(RankedLadder::STAYED, RankedSeasonResult::query()->where('username', 'impar')->firstOrFail()->movement);
        $this->assertSame(2, RankedSeasonResult::query()->where('username', 'par')->firstOrFail()->division_position);
        $this->assertSame(2, RankedSeasonResult::query()->where('username', 'impar')->firstOrFail()->division_position);
        $this->assertReplayDoesNotChange($season);
        $this->assertSame($wallets, $this->wallets());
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

    private function rated(string $username, string $avatar, string $state, int $tier): User
    {
        $user = User::factory()->create([
            'username' => $username,
            'avatar' => $avatar,
            'state' => $state,
        ]);
        UserRankedRating::query()->create([
            'user_id' => $user->id,
            'tier' => $tier,
            'season_id' => null,
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $expected
     */
    private function assertHistory(int $userId, array $expected): void
    {
        $row = RankedSeasonResult::query()->where('user_id', $userId)->firstOrFail();

        foreach ($expected as $field => $value) {
            $this->assertSame($value, $row->{$field}, $expected['username'].' '.$field);
        }
    }

    private function assertReplayDoesNotChange(Season $season): void
    {
        $processed = $season->fresh()->ranked_processed_at?->utc()->format('Y-m-d H:i:s');
        $this->assertNotNull($processed);
        $results = $this->historyRows();
        $ratings = $this->ratingRows();

        app(RankedSeasonClose::class)->apply($season->fresh());

        $this->assertSame($processed, $season->fresh()->ranked_processed_at?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame($results, $this->historyRows());
        $this->assertSame($ratings, $this->ratingRows());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function historyRows(): array
    {
        return RankedSeasonResult::query()->orderBy('id')->get()->map(function (RankedSeasonResult $row): array {
            return [
                'id' => $row->id,
                'season_id' => $row->season_id,
                'user_id' => $row->user_id,
                'username' => $row->username,
                'avatar' => $row->avatar,
                'state' => $row->state,
                'tier_before' => $row->tier_before,
                'tier_after' => $row->tier_after,
                'movement' => $row->movement,
                'division_position' => $row->division_position,
                'cohort_size' => $row->cohort_size,
                'points' => $row->points,
                'hits' => $row->hits,
                'settled' => $row->settled,
                'division_champion' => $row->division_champion,
            ];
        })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ratingRows(): array
    {
        return UserRankedRating::query()->orderBy('user_id')->get()->map(fn (UserRankedRating $row): array => [
            'user_id' => $row->user_id,
            'tier' => $row->tier,
            'season_id' => $row->season_id,
        ])->all();
    }

    private function tier(string $username): int
    {
        $userId = User::query()->where('username', $username)->value('id');

        return (int) UserRankedRating::query()->where('user_id', $userId)->firstOrFail()->tier;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function wallets(): array
    {
        return DB::table('wallets')->orderBy('user_id')->pluck('balance', 'user_id')->all();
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
