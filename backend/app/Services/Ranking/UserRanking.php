<?php

namespace App\Services\Ranking;

use App\Enums\BetStatus;
use App\Services\Betting\Credits;
use Illuminate\Support\Facades\DB;

class UserRanking
{
    /**
     * @return list<string>
     */
    public static function scoredStatuses(): array
    {
        return [BetStatus::Won->value, BetStatus::Lost->value, BetStatus::Void->value];
    }

    public function selectionPoints(string $status, mixed $odd): string
    {
        if ($status !== BetStatus::Won->value) {
            return '0.00';
        }

        return bcmul($this->decimal($odd), '10', 2);
    }

    /**
     * Seleções que entram no ranking deste usuário.
     * Bilhete pendente ou cancelado fica de fora, mesmo com seleção já graduada.
     *
     * @return list<object>
     */
    public function scoredSelections(int $userId): array
    {
        $scored = self::scoredStatuses();

        return DB::table('ticket_selections')
            ->join('tickets', function ($join) use ($scored): void {
                $join->on('tickets.id', '=', 'ticket_selections.ticket_id')
                    ->whereIn('tickets.status', $scored);
            })
            ->where('tickets.user_id', $userId)
            ->whereIn('ticket_selections.status', $scored)
            ->orderBy('ticket_selections.id')
            ->get([
                'ticket_selections.id',
                'ticket_selections.status',
                'ticket_selections.odd',
                'ticket_selections.result',
                'ticket_selections.home_team',
                'ticket_selections.away_team',
                'ticket_selections.kickoff',
                'ticket_selections.updated_at',
                'tickets.settled_at',
            ])
            ->all();
    }

    public function board(?int $viewerId = null, ?string $state = null): array
    {
        $scored = self::scoredStatuses();
        $users = DB::table('users');

        if ($state !== null) {
            $users->where('users.state', $state);
        }

        $rows = $users
            ->leftJoin('tickets', function ($join) use ($scored): void {
                $join->on('tickets.user_id', '=', 'users.id')
                    ->whereIn('tickets.status', $scored);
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
                'avatar' => is_string($row->avatar) && $row->avatar !== '' ? $row->avatar : null,
                'state' => is_string($row->state) && $row->state !== '' ? $row->state : null,
                'points' => bcmul($this->decimal($row->odds_total), '10', 2),
                'hits' => (int) $row->hits,
                'settled' => (int) $row->settled,
            ];
        }

        usort($board, function (array $left, array $right): int {
            $points = Credits::compare($right['points'], $left['points']);

            if ($points !== 0) {
                return $points;
            }

            return $left['user_id'] <=> $right['user_id'];
        });

        $ranked = [];

        foreach ($board as $index => $row) {
            $position = $index + 1;

            if ($index > 0 && Credits::compare($row['points'], $board[$index - 1]['points']) === 0) {
                $position = $ranked[$index - 1]['position'];
            }

            $row['position'] = $position;
            $row['you'] = $viewerId !== null && $row['user_id'] === $viewerId;
            $ranked[] = $row;
        }

        return $ranked;
    }

    /**
     * @param  list<array{position: int, user_id: int, username: string, avatar: ?string, points: string, hits: int, settled: int, you: bool}>  $rows
     * @return list<array{position: int, user_id: int, username: string, avatar: ?string, points: string, hits: int, settled: int, you: bool}>
     */
    public function matching(array $rows, string $query): array
    {
        $needle = mb_strtolower(trim($query));

        if ($needle === '') {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            fn (array $row): bool => str_contains(mb_strtolower($row['username']), $needle),
        ));
    }

    private function decimal(mixed $value): string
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
