<?php

namespace App\Services\Seasons;

use App\Models\Season;
use App\Models\SeasonStanding;
use Carbon\CarbonImmutable;

final class SeasonBoard
{
    public function __construct(
        private readonly SeasonRanking $ranking,
        private readonly SeasonArchive $archive,
    ) {}

    /**
     * @return array{current: ?array<string, mixed>, upcoming: ?array<string, mixed>, history: list<array<string, mixed>>}
     */
    public function overview(CarbonImmutable $now): array
    {
        $this->archive->closeDue($now);
        $seasons = Season::query()->orderBy('starts_at')->orderBy('id')->get();
        $current = null;
        $upcoming = null;
        $history = [];

        foreach ($seasons as $season) {
            $status = $season->statusAt($now);

            if ($status === 'em_andamento' && $current === null) {
                $current = $season;
            } elseif ($status === 'agendada' && ($upcoming === null || $season->starts_at->lessThan($upcoming->starts_at))) {
                $upcoming = $season;
            } elseif ($status === 'encerrada') {
                $history[] = $season;
            }
        }

        usort($history, function (Season $left, Season $right): int {
            $end = $right->ends_at <=> $left->ends_at;

            return $end !== 0 ? $end : $right->id <=> $left->id;
        });

        $closedIds = array_map(fn (Season $season): int => $season->id, $history);
        $podiums = $this->closedPodiums($closedIds);

        return [
            'current' => $current === null ? null : $this->summary($current, $now, $this->ranking->podium($this->ranking->live($current, null, null))),
            'upcoming' => $upcoming === null ? null : $this->summary($upcoming, $now, $this->emptyPodium()),
            'history' => array_map(
                fn (Season $season): array => $this->summary($season, $now, $podiums[$season->id] ?? $this->emptyPodium()),
                $history,
            ),
        ];
    }

    /**
     * @return array{season: array<string, mixed>, state: ?string, ranking: list<array<string, mixed>>}
     */
    public function detail(Season $season, ?int $viewerId, ?string $state, string $query, CarbonImmutable $now): array
    {
        $frozen = false;

        if ($season->statusAt($now) === 'encerrada') {
            $this->archive->close($season, $now);
            $season->refresh();
            $frozen = $season->frozen_at !== null;
        }

        $ranking = $this->ranking->board($season, $frozen, $viewerId, $state, $query);
        $general = $state === null && $query === ''
            ? $ranking
            : $this->ranking->board($season, $frozen, null, null, '');

        return [
            'season' => $this->summary($season, $now, $this->ranking->podium($general)),
            'state' => $state,
            'ranking' => $ranking,
        ];
    }

    /**
     * @return array{scheduled: list<array<string, mixed>>, current: list<array<string, mixed>>, closed: list<array<string, mixed>>}
     */
    public function catalog(CarbonImmutable $now): array
    {
        $this->archive->closeDue($now);
        $scheduled = [];
        $current = [];
        $closed = [];

        foreach (Season::query()->orderBy('starts_at')->orderBy('id')->get() as $season) {
            $status = $season->statusAt($now);

            if ($status === 'agendada') {
                $scheduled[] = $season;
            } elseif ($status === 'em_andamento') {
                $current[] = $season;
            } else {
                $closed[] = $season;
            }
        }

        usort($closed, function (Season $left, Season $right): int {
            $end = $right->ends_at <=> $left->ends_at;

            return $end !== 0 ? $end : $right->id <=> $left->id;
        });

        $podiums = $this->closedPodiums(array_map(fn (Season $season): int => $season->id, $closed));

        return [
            'scheduled' => array_map(
                fn (Season $season): array => $this->summary($season, $now, $this->emptyPodium()),
                $scheduled,
            ),
            'current' => array_map(
                fn (Season $season): array => $this->summary(
                    $season,
                    $now,
                    $this->ranking->podium($this->ranking->live($season, null, null)),
                ),
                $current,
            ),
            'closed' => array_map(
                fn (Season $season): array => $this->summary($season, $now, $podiums[$season->id] ?? $this->emptyPodium()),
                $closed,
            ),
        ];
    }

    /**
     * @param  list<int>  $seasonIds
     * @return array<int, array{champions: list<array<string, mixed>>, runners_up: list<array<string, mixed>>, third_place: list<array<string, mixed>>}>
     */
    private function closedPodiums(array $seasonIds): array
    {
        if ($seasonIds === []) {
            return [];
        }

        $rows = SeasonStanding::query()
            ->whereIn('season_id', $seasonIds)
            ->where('position', '<=', 3)
            ->orderBy('position')
            ->orderBy('user_id')
            ->get()
            ->groupBy('season_id');
        $podiums = [];

        foreach ($rows as $seasonId => $standings) {
            $podiums[(int) $seasonId] = $this->ranking->podiumFromStandings($standings);
        }

        return $podiums;
    }

    /**
     * @param  array{champions: list<array<string, mixed>>, runners_up: list<array<string, mixed>>, third_place: list<array<string, mixed>>}  $podium
     * @return array<string, mixed>
     */
    private function summary(Season $season, CarbonImmutable $now, array $podium): array
    {
        return [
            'id' => $season->id,
            'name' => $season->name,
            'description' => $season->description,
            'starts_at' => $season->starts_at->toIso8601String(),
            'ends_at' => $season->ends_at->toIso8601String(),
            'status' => $season->statusAt($now),
            'frozen' => $season->frozen_at !== null,
            'champions' => $podium['champions'],
            'runners_up' => $podium['runners_up'],
            'third_place' => $podium['third_place'],
        ];
    }

    /**
     * @return array{champions: list<array<string, mixed>>, runners_up: list<array<string, mixed>>, third_place: list<array<string, mixed>>}
     */
    private function emptyPodium(): array
    {
        return [
            'champions' => [],
            'runners_up' => [],
            'third_place' => [],
        ];
    }
}
