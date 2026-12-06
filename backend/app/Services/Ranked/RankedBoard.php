<?php

namespace App\Services\Ranked;

use App\Models\RankedSeasonResult;
use App\Models\Season;
use App\Models\User;
use App\Models\UserRankedRating;
use App\Services\Betting\Credits;
use App\Services\Seasons\SeasonRanking;
use Carbon\CarbonImmutable;

/**
 * Lê a patente e a temporada Ranked em andamento.
 * Não congela temporada, não grava patente e não usa saldo nem ranking geral.
 */
final class RankedBoard
{
    public function __construct(
        private readonly RankedLadder $ladder,
        private readonly SeasonRanking $ranking,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user, CarbonImmutable $now): array
    {
        $rating = UserRankedRating::query()->where('user_id', $user->id)->first();
        $season = $this->currentSeason($now);
        $payload = [
            'patent' => $this->patent($rating === null ? null : (int) $rating->tier),
            'season' => null,
            'points' => null,
            'hits' => null,
            'settled' => null,
            'position' => null,
            'division' => null,
            'projection' => null,
            'notice' => $rating === null ? $this->unrankedNotice() : null,
            'history' => $this->history($user),
        ];

        if ($season === null) {
            return $payload;
        }

        $live = $this->liveRows($season, $user->id);
        $mine = $live[$user->id] ?? null;
        $payload['season'] = $this->seasonPayload($season, $now);
        $payload['points'] = $mine['points'] ?? '0.00';
        $payload['hits'] = $mine['hits'] ?? 0;
        $payload['settled'] = $mine['settled'] ?? 0;
        $payload['notice'] = null;
        $role = (string) $season->ranked_role;

        if ($role === 'off') {
            $payload['notice'] = 'Não há competição Ranked ativa nesta temporada.';

            return $payload;
        }

        if ($role === 'placement') {
            $payload['notice'] = 'Esta temporada é de posicionamento. A divisão só é definida no fechamento.';

            return $payload;
        }

        if ($role !== 'ladder') {
            $payload['notice'] = 'Não há competição Ranked ativa nesta temporada.';

            return $payload;
        }

        if ($rating === null) {
            $payload['notice'] = ($payload['settled'] ?? 0) >= 1
                ? 'Você ainda não tem patente e não entra nas divisões de quem já tem. No fechamento, esta temporada coloca você em Ferro III.'
                : 'Você ainda não tem patente e não entra nas divisões de quem já tem. Uma seleção liquidada nesta temporada coloca você em Ferro III no fechamento.';

            return $payload;
        }

        $tier = (int) $rating->tier;
        $table = $this->divisionTable($season, $user->id, $tier, $live);
        $payload['division'] = $table['division'];
        $payload['position'] = $table['position'];
        $payload['projection'] = $table['projection'];
        $payload['notice'] = 'Promoção, permanência e rebaixamento são uma projeção enquanto a temporada estiver aberta.';

        return $payload;
    }

    private function unrankedNotice(): string
    {
        return 'Você ainda não tem patente. Participe de uma temporada válida, com ao menos uma seleção liquidada, para receber Ferro III.';
    }

    private function currentSeason(CarbonImmutable $now): ?Season
    {
        return Season::query()
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function seasonPayload(Season $season, CarbonImmutable $now): array
    {
        return [
            'id' => $season->id,
            'name' => $season->name,
            'role' => (string) $season->ranked_role,
            'starts_at' => $season->starts_at->toIso8601String(),
            'ends_at' => $season->ends_at->toIso8601String(),
            'status' => $season->statusAt($now),
            'frozen' => $season->frozen_at !== null,
        ];
    }

    /**
     * @return array{tier: int, patent: string, division: ?int, label: string}|null
     */
    private function patent(?int $tier): ?array
    {
        if ($tier === null) {
            return null;
        }

        return [
            'tier' => $tier,
            'patent' => $this->ladder->patent($tier),
            'division' => $this->ladder->division($tier),
            'label' => $this->ladder->label($tier),
        ];
    }

    /**
     * @return array<int, array{position: int, user_id: int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, you: bool}>
     */
    private function liveRows(Season $season, int $viewerId): array
    {
        $rows = [];

        foreach ($this->ranking->live($season, $viewerId, null) as $row) {
            if ($row['user_id'] === null) {
                continue;
            }

            $rows[(int) $row['user_id']] = [
                'position' => (int) $row['position'],
                'user_id' => (int) $row['user_id'],
                'username' => (string) $row['username'],
                'avatar' => $row['avatar'],
                'state' => $row['state'],
                'points' => (string) $row['points'],
                'hits' => (int) $row['hits'],
                'settled' => (int) $row['settled'],
                'you' => (bool) $row['you'],
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array{position: int, user_id: int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, you: bool}>  $live
     * @return array{division: array<string, mixed>, position: ?int, projection: ?array<string, mixed>}
     */
    private function divisionTable(Season $season, int $viewerId, int $tier, array $live): array
    {
        $memberIds = UserRankedRating::query()
            ->where('tier', $tier)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $players = [];

        foreach ($memberIds as $memberId) {
            $row = $live[$memberId] ?? null;
            $players[] = [
                'user_id' => $memberId,
                'points' => $row['points'] ?? '0.00',
                'settled' => $row['settled'] ?? 0,
            ];
        }

        $rows = [];
        $position = null;
        $projection = null;

        foreach ($this->ladder->move($tier, $players) as $movement) {
            $memberId = $movement['user_id'];
            $row = $live[$memberId] ?? null;

            if ($row === null) {
                continue;
            }

            $rows[] = [
                'position' => $movement['position'],
                'user_id' => $memberId,
                'username' => $row['username'],
                'avatar' => $row['avatar'],
                'state' => $row['state'],
                'points' => $row['points'],
                'hits' => $row['hits'],
                'settled' => $row['settled'],
                'you' => $memberId === $viewerId,
                'projection' => $movement['movement'],
                'tier_after' => $movement['to_tier'],
                'tier_after_label' => $this->ladder->label($movement['to_tier']),
            ];

            if ($memberId === $viewerId) {
                $position = $movement['position'];
                $projection = [
                    'movement' => $movement['movement'],
                    'from_tier' => $movement['from_tier'],
                    'to_tier' => $movement['to_tier'],
                    'from_label' => $this->ladder->label($movement['from_tier']),
                    'to_label' => $this->ladder->label($movement['to_tier']),
                ];
            }
        }

        return [
            'division' => [
                'tier' => $tier,
                'patent' => $this->ladder->patent($tier),
                'division' => $this->ladder->division($tier),
                'label' => $this->ladder->label($tier),
                'cohort_size' => count($rows),
                'projected' => $season->frozen_at === null,
                'rows' => $rows,
            ],
            'position' => $position,
            'projection' => $projection,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function history(User $user): array
    {
        $results = RankedSeasonResult::query()
            ->where('user_id', $user->id)
            ->with('season')
            ->get()
            ->sort(function (RankedSeasonResult $left, RankedSeasonResult $right): int {
                $end = ($right->season?->ends_at?->getTimestamp() ?? 0) <=> ($left->season?->ends_at?->getTimestamp() ?? 0);

                return $end !== 0 ? $end : $right->season_id <=> $left->season_id;
            })
            ->values();

        if ($results->isEmpty()) {
            return [];
        }

        $champions = RankedSeasonResult::query()
            ->whereIn('season_id', $results->pluck('season_id')->unique()->all())
            ->where('division_champion', true)
            ->orderBy('user_id')
            ->get()
            ->groupBy('season_id');
        $items = [];

        foreach ($results as $result) {
            $cohort = [];

            foreach ($champions->get($result->season_id, collect()) as $champion) {
                if (! $champion instanceof RankedSeasonResult || ! $this->sameCohort($result, $champion)) {
                    continue;
                }

                $cohort[] = [
                    'user_id' => $champion->user_id === null ? null : (int) $champion->user_id,
                    'username' => (string) $champion->username,
                    'avatar' => $champion->avatar,
                    'state' => $champion->state,
                    'points' => (string) $champion->points,
                ];
            }

            usort($cohort, function (array $left, array $right): int {
                $points = Credits::compare($right['points'], $left['points']);

                return $points !== 0 ? $points : ($left['user_id'] ?? PHP_INT_MAX) <=> ($right['user_id'] ?? PHP_INT_MAX);
            });

            $season = $result->season;
            $before = $result->tier_before === null ? null : (int) $result->tier_before;
            $after = (int) $result->tier_after;
            $items[] = [
                'season_id' => $result->season_id,
                'name' => $season === null ? '' : (string) $season->name,
                'role' => $season === null ? 'off' : (string) $season->ranked_role,
                'starts_at' => $season?->starts_at?->toIso8601String(),
                'ends_at' => $season?->ends_at?->toIso8601String(),
                'tier_before' => $before,
                'tier_after' => $after,
                'patent_before' => $before === null ? null : $this->ladder->label($before),
                'patent_after' => $this->ladder->label($after),
                'movement' => (string) $result->movement,
                'division_position' => (int) $result->division_position,
                'cohort_size' => (int) $result->cohort_size,
                'points' => (string) $result->points,
                'hits' => (int) $result->hits,
                'settled' => (int) $result->settled,
                'division_champion' => (bool) $result->division_champion,
                'champions' => $cohort,
            ];
        }

        return $items;
    }

    private function sameCohort(RankedSeasonResult $row, RankedSeasonResult $champion): bool
    {
        if ($row->movement === RankedSeasonClose::PLACED) {
            return $champion->movement === RankedSeasonClose::PLACED
                && (int) $champion->tier_after === (int) $row->tier_after;
        }

        return $champion->movement !== RankedSeasonClose::PLACED
            && $champion->tier_before !== null
            && (int) $champion->tier_before === (int) $row->tier_before;
    }
}
