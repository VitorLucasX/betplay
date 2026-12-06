<?php

namespace App\Services\Seasons;

use App\Models\Season;
use App\Models\SeasonStanding;
use App\Services\Betting\Credits;
use App\Services\Ranking\UserRanking;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SeasonRanking
{
    public function __construct(private readonly UserRanking $ranking) {}

    /**
     * @return list<array{position: int, user_id: ?int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, rate: ?string, you: bool}>
     */
    public function board(Season $season, bool $frozen, ?int $viewerId, ?string $state, string $query): array
    {
        $rows = $frozen
            ? $this->frozen($season, $viewerId, $state)
            : $this->live($season, $viewerId, $state);

        return $this->ranking->matching($rows, $query);
    }

    /**
     * @param  list<array{position: int, user_id: ?int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, rate?: ?string, you?: bool}>  $rows
     * @return array{champions: list<array<string, mixed>>, runners_up: list<array<string, mixed>>, third_place: list<array<string, mixed>>}
     */
    public function podium(array $rows): array
    {
        $groups = [1 => [], 2 => [], 3 => []];

        foreach ($rows as $row) {
            $position = (int) $row['position'];

            if (! isset($groups[$position]) || Credits::compare($row['points'], '0.00') <= 0) {
                continue;
            }

            $groups[$position][] = [
                'user_id' => $row['user_id'],
                'username' => $row['username'],
                'avatar' => $row['avatar'],
                'state' => $row['state'],
                'points' => $row['points'],
                'position' => $position,
            ];
        }

        return [
            'champions' => $groups[1],
            'runners_up' => $groups[2],
            'third_place' => $groups[3],
        ];
    }

    /**
     * @param  Collection<int, SeasonStanding>  $rows
     * @return array{champions: list<array<string, mixed>>, runners_up: list<array<string, mixed>>, third_place: list<array<string, mixed>>}
     */
    public function podiumFromStandings(Collection $rows): array
    {
        $ranked = [];

        foreach ($rows as $row) {
            $ranked[] = [
                'position' => (int) $row->position,
                'user_id' => $row->user_id === null ? null : (int) $row->user_id,
                'username' => (string) $row->username,
                'avatar' => $this->text($row->avatar),
                'state' => $this->text($row->state),
                'points' => $this->money($row->points),
            ];
        }

        return $this->podium($ranked);
    }

    /**
     * @return list<array{position: int, user_id: int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, rate: ?string, you: bool}>
     */
    public function live(Season $season, ?int $viewerId, ?string $state): array
    {
        $scored = UserRanking::scoredStatuses();
        $starts = $season->starts_at->utc()->format('Y-m-d H:i:s');
        $ends = $season->ends_at->utc()->format('Y-m-d H:i:s');
        $users = DB::table('users');

        if ($state !== null) {
            $users->where('users.state', $state);
        }

        $rows = $users
            ->leftJoin('tickets', function ($join) use ($scored, $starts, $ends): void {
                $join->on('tickets.user_id', '=', 'users.id')
                    ->whereIn('tickets.status', $scored)
                    ->whereNotNull('tickets.settled_at')
                    ->where('tickets.settled_at', '>=', $starts)
                    ->where('tickets.settled_at', '<', $ends);
            })
            ->leftJoin('ticket_selections', function ($join) use ($scored): void {
                $join->on('ticket_selections.ticket_id', '=', 'tickets.id')
                    ->whereIn('ticket_selections.status', $scored);
            })
            ->groupBy('users.id', 'users.username', 'users.avatar', 'users.state')
            ->get([
                'users.id',
                'users.username',
                'users.avatar',
                'users.state',
                DB::raw("COALESCE(SUM(CASE WHEN ticket_selections.status = 'ganho' THEN ticket_selections.odd ELSE 0 END), 0) as odds_total"),
                DB::raw("COALESCE(SUM(CASE WHEN ticket_selections.status = 'ganho' THEN 1 ELSE 0 END), 0) as hits"),
                DB::raw('COUNT(ticket_selections.id) as settled'),
            ]);

        $board = [];

        foreach ($rows as $row) {
            $board[] = [
                'user_id' => (int) $row->id,
                'username' => (string) $row->username,
                'avatar' => $this->text($row->avatar),
                'state' => $this->text($row->state),
                'points' => bcmul($this->money($row->odds_total), '10', 2),
                'hits' => (int) $row->hits,
                'settled' => (int) $row->settled,
            ];
        }

        return $this->rank($board, $viewerId);
    }

    /**
     * @return list<array{position: int, user_id: ?int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, rate: ?string, you: bool}>
     */
    private function frozen(Season $season, ?int $viewerId, ?string $state): array
    {
        $stored = SeasonStanding::query()
            ->where('season_id', $season->id)
            ->orderBy('position')
            ->orderBy('user_id')
            ->get();

        if ($state !== null) {
            $stored = $stored->where('state', $state)->values();
        }

        $rows = [];

        foreach ($stored as $row) {
            $rows[] = [
                'user_id' => $row->user_id === null ? null : (int) $row->user_id,
                'username' => (string) $row->username,
                'avatar' => $this->text($row->avatar),
                'state' => $this->text($row->state),
                'points' => $this->money($row->points),
                'hits' => (int) $row->hits,
                'settled' => (int) $row->settled,
                'position' => (int) $row->position,
            ];
        }

        if ($state !== null) {
            return $this->rank($rows, $viewerId);
        }

        $ranked = [];

        foreach ($rows as $row) {
            $row['you'] = $viewerId !== null && $row['user_id'] === $viewerId;
            $row['rate'] = $this->rate($row['hits'], $row['settled']);
            $ranked[] = $row;
        }

        return $ranked;
    }

    /**
     * @param  list<array{user_id: ?int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, position?: int}>  $rows
     * @return list<array{position: int, user_id: ?int, username: string, avatar: ?string, state: ?string, points: string, hits: int, settled: int, rate: ?string, you: bool}>
     */
    private function rank(array $rows, ?int $viewerId): array
    {
        usort($rows, function (array $left, array $right): int {
            $points = Credits::compare($right['points'], $left['points']);

            if ($points !== 0) {
                return $points;
            }

            return ($left['user_id'] ?? PHP_INT_MAX) <=> ($right['user_id'] ?? PHP_INT_MAX);
        });

        $ranked = [];

        foreach ($rows as $index => $row) {
            $position = $index + 1;

            if ($index > 0 && Credits::compare($row['points'], $rows[$index - 1]['points']) === 0) {
                $position = $ranked[$index - 1]['position'];
            }

            $row['position'] = $position;
            $row['you'] = $viewerId !== null && $row['user_id'] === $viewerId;
            $row['rate'] = $this->rate($row['hits'], $row['settled']);
            $ranked[] = $row;
        }

        return $ranked;
    }

    private function rate(int $hits, int $settled): ?string
    {
        if ($settled < 1) {
            return null;
        }

        return bcdiv(bcmul((string) $hits, '100', 4), (string) $settled, 2);
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function money(mixed $value): string
    {
        if ($value === null) {
            return '0.00';
        }

        if (is_int($value)) {
            return $value.'.00';
        }

        if (is_float($value)) {
            return number_format($value, 2, '.', '');
        }

        $string = trim((string) $value);

        if ($string === '') {
            return '0.00';
        }

        if (preg_match('/^\d+$/', $string) === 1) {
            return $string.'.00';
        }

        if (preg_match('/^\d+\.\d+$/', $string) === 1) {
            return bcadd($string, '0', 2);
        }

        return Credits::canonical($string);
    }
}
