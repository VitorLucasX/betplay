<?php

namespace App\Services\Ranked;

use App\Models\RankedSeasonResult;
use App\Models\Season;
use App\Models\SeasonStanding;
use App\Models\UserRankedRating;
use App\Services\Betting\Credits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Aplica a escada sobre a classificação já congelada.
 * Uma temporada off sai sem gravar. Placement e ladder correm na mesma
 * transação do congelamento: falha desfaz os standings, o frozen_at e o marcador.
 * Um posicionamento só atribui patente a quem ainda não tem. Quem já está
 * classificado fica de fora da população e conserva patente e histórico.
 */
final class RankedSeasonClose
{
    public const PLACED = 'placed';

    public function __construct(private readonly RankedLadder $ladder) {}

    public function apply(Season $season): void
    {
        if ((string) $season->ranked_role === 'off') {
            return;
        }

        DB::transaction(function () use ($season): void {
            $locked = Season::query()->whereKey($season->id)->lockForUpdate()->first();

            if (
                $locked === null
                || $locked->ranked_processed_at !== null
                || $locked->frozen_at === null
                || RankedSeasonResult::query()->where('season_id', $locked->id)->exists()
            ) {
                return;
            }

            $role = (string) $locked->ranked_role;

            if ($role === 'off') {
                return;
            }

            if ($role === 'placement') {
                $this->place($locked);
            } elseif ($role === 'ladder') {
                $this->climb($locked);
            } else {
                throw new RuntimeException('Papel Ranked desconhecido.');
            }

            $locked->forceFill(['ranked_processed_at' => CarbonImmutable::now()])->save();
        });
    }

    private function place(Season $season): void
    {
        $standings = $this->standings($season);
        $protected = [];

        foreach (UserRankedRating::query()->whereIn('user_id', array_keys($standings))->pluck('user_id') as $userId) {
            $protected[(int) $userId] = true;
        }

        $pending = [];

        foreach ($standings as $userId => $row) {
            if (isset($protected[$userId])) {
                continue;
            }

            $pending[$userId] = $row;
        }

        $assigned = [];

        foreach ($this->ladder->place($this->contestants($pending)) as $decision) {
            if ($decision['tier'] === null) {
                continue;
            }

            $assigned[$decision['tier']][] = $pending[$decision['user_id']];
        }

        foreach ($assigned as $tier => $rows) {
            $positions = $this->positions($rows);
            $champions = $this->championIds($rows);

            foreach ($rows as $row) {
                $userId = (int) $row->user_id;
                $this->store(
                    $season,
                    $row,
                    null,
                    (int) $tier,
                    self::PLACED,
                    $positions[$userId],
                    count($rows),
                    isset($champions[$userId]),
                );
            }
        }
    }

    private function climb(Season $season): void
    {
        $standings = $this->standings($season);
        $ratings = UserRankedRating::query()
            ->whereIn('user_id', array_keys($standings))
            ->get()
            ->keyBy('user_id');
        $groups = [];
        $entrants = [];

        foreach ($standings as $row) {
            $rating = $ratings->get($row->user_id);

            if ($rating === null) {
                if ($this->ladder->entryTier((int) $row->settled) !== null) {
                    $entrants[] = $row;
                }

                continue;
            }

            $groups[(int) $rating->tier][] = $row;
        }

        foreach ($groups as $tier => $rows) {
            $byUser = [];

            foreach ($rows as $row) {
                $byUser[(int) $row->user_id] = $row;
            }

            $champions = $this->championIds($rows);

            foreach ($this->ladder->move($tier, $this->contestants($rows)) as $movement) {
                $row = $byUser[$movement['user_id']];
                $this->store(
                    $season,
                    $row,
                    $movement['from_tier'],
                    $movement['to_tier'],
                    $movement['movement'],
                    $movement['position'],
                    $movement['cohort_size'],
                    isset($champions[$movement['user_id']]),
                );
            }
        }

        if ($entrants === []) {
            return;
        }

        $positions = $this->positions($entrants);
        $champions = $this->championIds($entrants);
        $cohort = count($entrants);

        foreach ($entrants as $row) {
            $userId = (int) $row->user_id;
            $tier = $this->ladder->entryTier((int) $row->settled);
            $this->store(
                $season,
                $row,
                null,
                (int) $tier,
                self::PLACED,
                $positions[$userId],
                $cohort,
                isset($champions[$userId]),
            );
        }
    }

    /**
     * @param  list<SeasonStanding>  $rows
     * @return array<int, true>
     */
    private function championIds(array $rows): array
    {
        $ids = [];

        foreach ($this->ladder->champions($this->contestants($rows)) as $userId) {
            $ids[$userId] = true;
        }

        return $ids;
    }

    /**
     * @return array<int, SeasonStanding>
     */
    private function standings(Season $season): array
    {
        $rows = [];

        foreach (SeasonStanding::query()->where('season_id', $season->id)->whereNotNull('user_id')->orderBy('user_id')->get() as $row) {
            $rows[(int) $row->user_id] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<int, SeasonStanding>  $rows
     * @return list<array{user_id: int, points: string, settled: int}>
     */
    private function contestants(array $rows): array
    {
        $players = [];

        foreach ($rows as $row) {
            $players[] = [
                'user_id' => (int) $row->user_id,
                'points' => (string) $row->points,
                'settled' => (int) $row->settled,
            ];
        }

        return $players;
    }

    /**
     * @param  list<SeasonStanding>  $rows
     * @return array<int, int>
     */
    private function positions(array $rows): array
    {
        usort($rows, function (SeasonStanding $left, SeasonStanding $right): int {
            $points = Credits::compare((string) $right->points, (string) $left->points);

            return $points !== 0 ? $points : (int) $left->user_id <=> (int) $right->user_id;
        });

        $positions = [];
        $last = null;

        foreach ($rows as $index => $row) {
            if ($last === null || Credits::compare((string) $row->points, $last) !== 0) {
                $positions[(int) $row->user_id] = $index + 1;
                $last = (string) $row->points;

                continue;
            }

            $positions[(int) $row->user_id] = $positions[(int) $rows[$index - 1]->user_id];
        }

        return $positions;
    }

    private function store(
        Season $season,
        SeasonStanding $row,
        ?int $before,
        int $after,
        string $movement,
        int $position,
        int $cohort,
        bool $champion,
    ): void {
        RankedSeasonResult::query()->create([
            'season_id' => $season->id,
            'user_id' => $row->user_id,
            'username' => $row->username,
            'avatar' => $row->avatar,
            'state' => $row->state,
            'tier_before' => $before,
            'tier_after' => $after,
            'movement' => $movement,
            'division_position' => $position,
            'cohort_size' => $cohort,
            'points' => $row->points,
            'hits' => $row->hits,
            'settled' => $row->settled,
            'division_champion' => $champion,
        ]);

        $rating = UserRankedRating::query()->where('user_id', $row->user_id)->first();

        if ($rating === null) {
            UserRankedRating::query()->create([
                'user_id' => $row->user_id,
                'tier' => $after,
                'season_id' => $season->id,
            ]);

            return;
        }

        if ($movement === self::PLACED) {
            throw new RuntimeException('Posicionamento não substitui uma patente existente.');
        }

        $rating->tier = $after;
        $rating->season_id = $season->id;
        $rating->save();
    }
}
