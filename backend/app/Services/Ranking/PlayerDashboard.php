<?php

namespace App\Services\Ranking;

use App\Enums\BetStatus;
use App\Models\User;
use App\Services\Betting\Credits;
use Carbon\CarbonImmutable;

final class PlayerDashboard
{
    private const TIMEZONE = 'America/Sao_Paulo';

    public function __construct(private readonly UserRanking $ranking) {}

    /**
     * @return array{
     *     selections: array{settled: int, hits: int, misses: int, voids: int, rate: ?string},
     *     points: string,
     *     position: array{general: ?int, state: ?int, state_code: ?string},
     *     series: array{grain: string, points: list<array{period: string, points: string, hits: int, cumulative: string}>},
     *     recent: list<array{id: int, home_team: string, away_team: string, kickoff: ?string, counted_at: string, status: string, result: ?string, odd: string, points: string}>
     * }
     */
    public function forUser(User $user): array
    {
        $general = $this->standing($this->ranking->board($user->id), $user->id);
        $stateCode = is_string($user->state) && $user->state !== '' ? $user->state : null;
        $state = $stateCode === null
            ? null
            : $this->standing($this->ranking->board($user->id, $stateCode), $user->id);
        $events = $this->events($user->id);
        $misses = 0;
        $voids = 0;

        foreach ($events as $event) {
            if ($event['status'] === BetStatus::Lost->value) {
                $misses++;
            }

            if ($event['status'] === BetStatus::Void->value) {
                $voids++;
            }
        }

        $settled = $general['settled'] ?? 0;
        $hits = $general['hits'] ?? 0;

        return [
            'selections' => [
                'settled' => $settled,
                'hits' => $hits,
                'misses' => $misses,
                'voids' => $voids,
                'rate' => $this->rate($hits, $settled),
            ],
            'points' => $general['points'] ?? '0.00',
            'position' => [
                'general' => $general['position'] ?? null,
                'state' => $state['position'] ?? null,
                'state_code' => $stateCode,
            ],
            'series' => $this->series($events),
            'recent' => $this->recent($events),
        ];
    }

    /**
     * @param  list<array{position: int, user_id: int, username: string, avatar: ?string, points: string, hits: int, settled: int, you: bool}>  $board
     * @return array{position: int, points: string, hits: int, settled: int}|null
     */
    private function standing(array $board, int $userId): ?array
    {
        foreach ($board as $row) {
            if ($row['user_id'] !== $userId) {
                continue;
            }

            return [
                'position' => $row['position'],
                'points' => $row['points'],
                'hits' => $row['hits'],
                'settled' => $row['settled'],
            ];
        }

        return null;
    }

    /**
     * @return list<array{id: int, status: string, odd: string, points: string, hit: int, result: ?string, home_team: string, away_team: string, kickoff: ?string, counted_at: CarbonImmutable, day: string}>
     */
    private function events(int $userId): array
    {
        $events = [];

        foreach ($this->ranking->scoredSelections($userId) as $row) {
            $countedAt = $this->countedAt($row);
            $status = (string) $row->status;
            $events[] = [
                'id' => (int) $row->id,
                'status' => $status,
                'odd' => Credits::canonical($row->odd),
                'points' => $this->ranking->selectionPoints($status, $row->odd),
                'hit' => $status === BetStatus::Won->value ? 1 : 0,
                'result' => is_string($row->result) && $row->result !== '' ? $row->result : null,
                'home_team' => (string) $row->home_team,
                'away_team' => (string) $row->away_team,
                'kickoff' => $this->instant($row->kickoff),
                'counted_at' => $countedAt,
                'day' => $countedAt->timezone(self::TIMEZONE)->toDateString(),
            ];
        }

        return $events;
    }

    private function countedAt(object $row): CarbonImmutable
    {
        $updated = CarbonImmutable::parse((string) $row->updated_at);
        $settled = is_string($row->settled_at) && $row->settled_at !== ''
            ? CarbonImmutable::parse($row->settled_at)
            : null;

        if ($settled === null || $updated->greaterThan($settled)) {
            return $updated;
        }

        return $settled;
    }

    private function instant(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->toIso8601String();
    }

    /**
     * @param  list<array{id: int, status: string, odd: string, points: string, hit: int, result: ?string, home_team: string, away_team: string, kickoff: ?string, counted_at: CarbonImmutable, day: string}>  $events
     * @return array{grain: string, points: list<array{period: string, points: string, hits: int, cumulative: string}>}
     */
    private function series(array $events): array
    {
        $days = [];

        foreach ($events as $event) {
            $days[$event['day']][] = $event;
        }

        ksort($days);

        if (count($days) <= 14) {
            return ['grain' => 'day', 'points' => $this->accumulate($days)];
        }

        $first = CarbonImmutable::parse((string) array_key_first($days), self::TIMEZONE);
        $last = CarbonImmutable::parse((string) array_key_last($days), self::TIMEZONE);
        $byMonth = $first->diffInDays($last) > 120;
        $groups = [];

        foreach ($days as $day => $rows) {
            $date = CarbonImmutable::parse($day, self::TIMEZONE);
            $period = $byMonth
                ? $date->format('Y-m')
                : $date->startOfWeek(CarbonImmutable::MONDAY)->toDateString();

            foreach ($rows as $row) {
                $groups[$period][] = $row;
            }
        }

        if (! $byMonth && count($groups) > 16) {
            $groups = [];

            foreach ($days as $day => $rows) {
                $period = CarbonImmutable::parse($day, self::TIMEZONE)->format('Y-m');

                foreach ($rows as $row) {
                    $groups[$period][] = $row;
                }
            }

            $byMonth = true;
        }

        return [
            'grain' => $byMonth ? 'month' : 'week',
            'points' => $this->accumulate($groups),
        ];
    }

    /**
     * @param  array<string, list<array{points: string, hit: int}>>  $groups
     * @return list<array{period: string, points: string, hits: int, cumulative: string}>
     */
    private function accumulate(array $groups): array
    {
        $cumulative = '0.00';
        $points = [];

        foreach ($groups as $period => $rows) {
            $earned = '0.00';
            $hits = 0;

            foreach ($rows as $row) {
                $earned = bcadd($earned, $row['points'], 2);
                $hits += $row['hit'];
            }

            $cumulative = bcadd($cumulative, $earned, 2);
            $points[] = [
                'period' => $period,
                'points' => $earned,
                'hits' => $hits,
                'cumulative' => $cumulative,
            ];
        }

        return $points;
    }

    /**
     * @param  list<array{id: int, status: string, odd: string, points: string, result: ?string, home_team: string, away_team: string, kickoff: ?string, counted_at: CarbonImmutable}>  $events
     * @return list<array{id: int, home_team: string, away_team: string, kickoff: ?string, counted_at: string, status: string, result: ?string, odd: string, points: string}>
     */
    private function recent(array $events): array
    {
        usort($events, function (array $left, array $right): int {
            $time = $right['counted_at']->getTimestamp() <=> $left['counted_at']->getTimestamp();

            if ($time !== 0) {
                return $time;
            }

            return $right['id'] <=> $left['id'];
        });

        $recent = [];

        foreach (array_slice($events, 0, 5) as $event) {
            $recent[] = [
                'id' => $event['id'],
                'home_team' => $event['home_team'],
                'away_team' => $event['away_team'],
                'kickoff' => $event['kickoff'],
                'counted_at' => $event['counted_at']->toIso8601String(),
                'status' => $event['status'],
                'result' => $event['result'],
                'odd' => $event['odd'],
                'points' => $event['points'],
            ];
        }

        return $recent;
    }

    private function rate(int $hits, int $settled): ?string
    {
        if ($settled < 1) {
            return null;
        }

        return bcdiv(bcmul((string) $hits, '100', 4), (string) $settled, 2);
    }
}
