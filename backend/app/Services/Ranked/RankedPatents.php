<?php

namespace App\Services\Ranked;

use App\Models\UserRankedRating;

/**
 * Rótulo público da patente atual.
 * Uma consulta para o conjunto inteiro. Quem não tem linha continua sem patente.
 */
final class RankedPatents
{
    public function __construct(private readonly RankedLadder $ladder) {}

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{tier: int, patent: string, division: ?int, label: string}>
     */
    public function forUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter($userIds, fn (int $id): bool => $id > 0)));

        if ($userIds === []) {
            return [];
        }

        $patents = [];

        foreach (UserRankedRating::query()->whereIn('user_id', $userIds)->get(['user_id', 'tier']) as $rating) {
            $tier = (int) $rating->tier;
            $patents[(int) $rating->user_id] = [
                'tier' => $tier,
                'patent' => $this->ladder->patent($tier),
                'division' => $this->ladder->division($tier),
                'label' => $this->ladder->label($tier),
            ];
        }

        return $patents;
    }

    /**
     * @return array{tier: int, patent: string, division: ?int, label: string}|null
     */
    public function forUser(int $userId): ?array
    {
        return $this->forUsers([$userId])[$userId] ?? null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function apply(array $rows): array
    {
        $patents = $this->forUsers(array_map(
            fn (array $row): int => isset($row['user_id']) ? (int) $row['user_id'] : 0,
            $rows,
        ));

        return array_map(function (array $row) use ($patents): array {
            $userId = isset($row['user_id']) ? (int) $row['user_id'] : 0;
            $row['ranked'] = $userId > 0 ? ($patents[$userId] ?? null) : null;

            return $row;
        }, $rows);
    }
}
