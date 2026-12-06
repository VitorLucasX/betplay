<?php

namespace App\Services\Achievements;

use App\Enums\BetStatus;
use App\Models\AchievementCheck;
use App\Models\AchievementUnlock;
use App\Services\Betting\Credits;
use App\Services\Ranking\UserRanking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class AchievementUnlocker
{
    public function __construct(private readonly UserRanking $ranking) {}

    /**
     * Concede o que já foi merecido e devolve só os códigos novos.
     * A assinatura evita reler o histórico quando nada mudou.
     *
     * @return list<string>
     */
    public function evaluate(int $userId): array
    {
        $signature = $this->signature($userId);
        $check = AchievementCheck::query()->find($userId);

        if ($check !== null && $check->signature === $signature) {
            return [];
        }

        $computed = $this->compute($userId);
        $fresh = $this->store($userId, $computed['metrics'], $computed['moments']);

        AchievementCheck::query()->updateOrCreate(
            ['user_id' => $userId],
            [
                'signature' => $signature,
                'progress' => $computed['metrics'],
            ],
        );

        return $fresh;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(int $userId): array
    {
        $this->evaluate($userId);
        $metrics = $this->metrics($userId);
        $unlocks = AchievementUnlock::query()->where('user_id', $userId)->get()->keyBy('code');
        $categories = [];

        foreach (Catalog::categories() as $category => $label) {
            $categories[$category] = [
                'id' => $category,
                'label' => $label,
                'achievements' => [],
            ];
        }

        $next = null;
        $nextRatio = '-1';

        foreach (Catalog::all() as $item) {
            $unlock = $unlocks->get($item['code']);
            $current = $metrics[$item['metric']] ?? 0;
            $card = $this->card($item, $current, $unlock?->unlocked_at);
            $categories[$item['category']]['achievements'][] = $card;

            if ($unlock !== null) {
                continue;
            }

            $ratio = bcdiv($this->decimal($current), $this->decimal($item['target']), 6);

            if (Credits::compare($ratio, '1') >= 0 || Credits::compare($ratio, $nextRatio) <= 0) {
                continue;
            }

            $next = $card;
            $nextRatio = $ratio;
        }

        $unseen = [];

        foreach (Catalog::all() as $item) {
            $unlock = $unlocks->get($item['code']);

            if ($unlock === null || $unlock->seen_at !== null) {
                continue;
            }

            $unseen[] = [
                'code' => $item['code'],
                'name' => $item['name'],
                'description' => $item['description'],
                'category' => $item['category'],
                'tier' => $item['tier'],
                'unlocked_at' => $unlock->unlocked_at?->toIso8601String(),
            ];
        }

        $unlocked = 0;

        foreach (Catalog::all() as $item) {
            if ($unlocks->has($item['code'])) {
                $unlocked++;
            }
        }

        $total = count(Catalog::all());

        return [
            'unlocked' => $unlocked,
            'total' => $total,
            'percent' => $this->percent($unlocked, $total),
            'next' => $next,
            'unseen' => $unseen,
            'categories' => array_values($categories),
        ];
    }

    /**
     * @return array{unlocked: int, total: int, percent: string, medals: list<array<string, mixed>>}
     */
    public function presentPublic(int $userId): array
    {
        $this->evaluate($userId);
        $unlocks = AchievementUnlock::query()->where('user_id', $userId)->get()->keyBy('code');
        $medals = [];

        foreach (Catalog::all() as $index => $item) {
            $unlock = $unlocks->get($item['code']);

            if ($unlock === null) {
                continue;
            }

            $medals[] = [
                'code' => $item['code'],
                'name' => $item['name'],
                'description' => $item['description'],
                'criterion' => $item['criterion'],
                'category' => $item['category'],
                'tier' => $item['tier'],
                'unlocked_at' => $unlock->unlocked_at?->toIso8601String(),
                'weight' => $this->tierWeight($item['tier']),
                'target' => (float) $this->decimal($item['target']),
                'order' => $index,
            ];
        }

        usort($medals, function (array $left, array $right): int {
            $weight = $right['weight'] <=> $left['weight'];

            if ($weight !== 0) {
                return $weight;
            }

            $target = $right['target'] <=> $left['target'];

            if ($target !== 0) {
                return $target;
            }

            return $left['order'] <=> $right['order'];
        });

        $public = array_map(fn (array $medal): array => [
            'code' => $medal['code'],
            'name' => $medal['name'],
            'description' => $medal['description'],
            'criterion' => $medal['criterion'],
            'category' => $medal['category'],
            'tier' => $medal['tier'],
            'unlocked_at' => $medal['unlocked_at'],
        ], $medals);

        $total = count(Catalog::all());

        return [
            'unlocked' => count($public),
            'total' => $total,
            'percent' => $this->percent(count($public), $total),
            'medals' => $public,
        ];
    }

    /**
     * @param  list<string>  $codes
     */
    public function markSeen(int $userId, array $codes): void
    {
        if ($codes === []) {
            return;
        }

        AchievementUnlock::query()
            ->where('user_id', $userId)
            ->whereIn('code', $codes)
            ->whereNull('seen_at')
            ->update([
                'seen_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<string, int|string>  $metrics
     * @param  array<string, CarbonInterface>  $moments
     * @return list<string>
     */
    private function store(int $userId, array $metrics, array $moments): array
    {
        $existing = AchievementUnlock::query()->where('user_id', $userId)->pluck('code')->all();
        $known = array_fill_keys($existing, true);
        $rows = [];
        $now = now();

        foreach (Catalog::all() as $item) {
            if (isset($known[$item['code']])) {
                continue;
            }

            $current = $metrics[$item['metric']] ?? 0;

            if (! $this->reached($current, $item['target'])) {
                continue;
            }

            $moment = $moments[$item['code']] ?? $now;
            $rows[] = [
                'user_id' => $userId,
                'code' => $item['code'],
                'unlocked_at' => $moment->format('Y-m-d H:i:s'),
                'seen_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('achievement_unlocks')->insertOrIgnore($rows);
        }

        $stored = AchievementUnlock::query()->where('user_id', $userId)->pluck('code')->all();

        return array_values(array_diff($stored, $existing));
    }

    /**
     * @return array{metrics: array<string, int|string>, moments: array<string, CarbonInterface>}
     */
    private function compute(int $userId): array
    {
        $scored = UserRanking::scoredStatuses();
        $tickets = DB::table('tickets')
            ->where('user_id', $userId)
            ->where('status', '!=', BetStatus::Cancelled->value)
            ->orderBy('id')
            ->get(['id', 'status', 'created_at', 'settled_at', 'updated_at']);

        $metrics = [
            'tickets' => $tickets->count(),
            'hits' => 0,
            'settled' => 0,
            'greens' => 0,
            'multiples' => 0,
            'points' => '0.00',
            'streak' => 0,
            'season_titles' => 0,
            'season_podium' => 0,
            'season_entries' => 0,
        ];
        $moments = [];

        if ($tickets->isNotEmpty()) {
            $first = $tickets->sortBy(fn (object $ticket): string => (string) $ticket->created_at.'|'.$ticket->id)->first();
            $moments['primeiro-bilhete'] = $this->instant($first->created_at);
        }

        $ids = $tickets->pluck('id')->all();
        $legs = $ids === []
            ? collect()
            : DB::table('ticket_selections')
                ->whereIn('ticket_id', $ids)
                ->groupBy('ticket_id')
                ->selectRaw(
                    'ticket_id, COUNT(*) as legs, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as wins',
                    [BetStatus::Won->value],
                )
                ->get()
                ->keyBy('ticket_id');

        $greens = [];

        foreach ($tickets as $ticket) {
            if ((string) $ticket->status !== BetStatus::Won->value) {
                continue;
            }

            $stat = $legs->get($ticket->id);

            if ($stat === null) {
                continue;
            }

            $count = (int) $stat->legs;
            $wins = (int) $stat->wins;

            if ($count < 1 || $wins !== $count) {
                continue;
            }

            $greens[] = [
                'id' => (int) $ticket->id,
                'legs' => $count,
                'at' => $this->instant($ticket->settled_at ?? $ticket->updated_at),
            ];
        }

        usort($greens, function (array $left, array $right): int {
            $time = $left['at'] <=> $right['at'];

            return $time !== 0 ? $time : $left['id'] <=> $right['id'];
        });

        $metrics['greens'] = count($greens);

        if ($greens !== []) {
            $moments['primeiro-green'] = $greens[0]['at'];
        }

        $multiples = array_values(array_filter($greens, fn (array $green): bool => $green['legs'] >= 2));
        $metrics['multiples'] = count($multiples);
        $multipleCodes = [1 => 'emocao-em-dobro', 5 => 'multiplicador', 20 => 'mestre-das-multiplas'];

        foreach ($multipleCodes as $target => $code) {
            if (isset($multiples[$target - 1])) {
                $moments[$code] = $multiples[$target - 1]['at'];
            }
        }

        $rows = DB::table('ticket_selections')
            ->join('tickets', function ($join) use ($scored): void {
                $join->on('tickets.id', '=', 'ticket_selections.ticket_id')
                    ->whereIn('tickets.status', $scored);
            })
            ->where('tickets.user_id', $userId)
            ->whereIn('ticket_selections.status', $scored)
            ->get([
                'ticket_selections.id',
                'ticket_selections.status',
                'ticket_selections.odd',
                'ticket_selections.updated_at',
                'tickets.settled_at',
            ])
            ->all();

        usort($rows, function (object $left, object $right): int {
            $time = $this->countedAt($left) <=> $this->countedAt($right);

            return $time !== 0 ? $time : (int) $left->id <=> (int) $right->id;
        });

        $hits = 0;
        $settled = 0;
        $points = '0.00';
        $streak = 0;
        $best = 0;
        $hitMoments = [];
        $settledMoments = [];

        foreach ($rows as $row) {
            $at = $this->countedAt($row);
            $settled++;
            $settledMoments[$settled] = $at;
            $status = (string) $row->status;

            if ($status !== BetStatus::Won->value) {
                $streak = 0;

                continue;
            }

            $hits++;
            $hitMoments[$hits] = $at;
            $points = Credits::add($points, $this->ranking->selectionPoints($status, $row->odd));
            $streak++;

            if ($streak > $best) {
                $best = $streak;
            }

            foreach ([100 => 'pontos-100', 500 => 'pontos-500', 1000 => 'pontos-1000', 5000 => 'pontos-5000'] as $goal => $code) {
                if (! isset($moments[$code]) && Credits::compare($points, $this->decimal($goal)) >= 0) {
                    $moments[$code] = $at;
                }
            }

            foreach ([3 => 'embalado', 5 => 'invicto', 10 => 'sequencia-de-ouro'] as $goal => $code) {
                if (! isset($moments[$code]) && $streak >= $goal) {
                    $moments[$code] = $at;
                }
            }
        }

        foreach ([1 => 'primeiro-acerto', 5 => 'bom-comeco', 25 => 'consistente', 100 => 'maquina-de-acertos'] as $goal => $code) {
            if (isset($hitMoments[$goal])) {
                $moments[$code] = $hitMoments[$goal];
            }
        }

        foreach ([10 => 'veterano', 50 => 'experiente', 100 => 'especialista', 500 => 'lenda'] as $goal => $code) {
            if (isset($settledMoments[$goal])) {
                $moments[$code] = $settledMoments[$goal];
            }
        }

        $metrics['hits'] = $hits;
        $metrics['settled'] = $settled;
        $metrics['points'] = $points;
        $metrics['streak'] = $best;
        $this->applySeasonHonors($userId, $metrics, $moments);

        return ['metrics' => $metrics, 'moments' => $moments];
    }

    /**
     * @return array<string, int|string>
     */
    private function metrics(int $userId): array
    {
        $check = AchievementCheck::query()->find($userId);
        $progress = $check?->progress;

        if (! is_array($progress)) {
            return $this->compute($userId)['metrics'];
        }

        foreach (['tickets', 'hits', 'settled', 'greens', 'multiples', 'points', 'streak', 'season_titles', 'season_podium', 'season_entries'] as $key) {
            if (! array_key_exists($key, $progress)) {
                return $this->compute($userId)['metrics'];
            }
        }

        return $progress;
    }

    private function signature(int $userId): string
    {
        $tickets = DB::table('tickets')
            ->where('user_id', $userId)
            ->selectRaw($this->statusSum('status').' as aggregate_count, MAX(updated_at) as aggregate_at, COALESCE(SUM('.$this->statusWeight('status').'), 0) as aggregate_weight')
            ->first();
        $selections = DB::table('ticket_selections')
            ->join('tickets', 'tickets.id', '=', 'ticket_selections.ticket_id')
            ->where('tickets.user_id', $userId)
            ->selectRaw($this->statusSum('ticket_selections.status').' as aggregate_count, MAX(ticket_selections.updated_at) as aggregate_at, COALESCE(SUM('.$this->statusWeight('ticket_selections.status').'), 0) as aggregate_weight')
            ->first();

        $seasons = DB::table('seasons')
            ->selectRaw('COUNT(*) as aggregate_count, MAX(updated_at) as aggregate_at, COALESCE(SUM(CASE WHEN frozen_at IS NULL THEN 0 ELSE 1 END), 0) as aggregate_weight')
            ->first();
        $standings = DB::table('season_standings')
            ->where('user_id', $userId)
            ->selectRaw('COUNT(*) as aggregate_count, MAX(updated_at) as aggregate_at, COALESCE(SUM(position), 0) as aggregate_weight')
            ->first();

        return implode('|', [
            (int) $tickets->aggregate_count,
            (string) $tickets->aggregate_at,
            (int) $tickets->aggregate_weight,
            (int) $selections->aggregate_count,
            (string) $selections->aggregate_at,
            (int) $selections->aggregate_weight,
            (int) $seasons->aggregate_count,
            (string) $seasons->aggregate_at,
            (int) $seasons->aggregate_weight,
            (int) $standings->aggregate_count,
            (string) $standings->aggregate_at,
            (int) $standings->aggregate_weight,
        ]);
    }

    /**
     * @param  array<string, int|string>  $metrics
     * @param  array<string, CarbonInterface>  $moments
     */
    private function applySeasonHonors(int $userId, array &$metrics, array &$moments): void
    {
        $honors = DB::table('season_standings')
            ->join('seasons', 'seasons.id', '=', 'season_standings.season_id')
            ->where('season_standings.user_id', $userId)
            ->whereNotNull('seasons.frozen_at')
            ->orderBy('seasons.ends_at')
            ->orderBy('seasons.id')
            ->get([
                'seasons.ends_at',
                'season_standings.position',
                'season_standings.points',
                'season_standings.settled',
            ]);

        foreach ($honors as $honor) {
            $at = $this->instant($honor->ends_at);
            $points = $this->decimal(is_string($honor->points) ? $honor->points : (string) $honor->points);
            $position = (int) $honor->position;
            $settled = (int) $honor->settled;
            $scored = Credits::compare($points, '0.00') > 0;

            if ($settled >= 1 && ! isset($moments['participacao-temporada'])) {
                $moments['participacao-temporada'] = $at;
                $metrics['season_entries'] = 1;
            }

            if ($scored && $position <= 3 && ! isset($moments['podio-temporada'])) {
                $moments['podio-temporada'] = $at;
                $metrics['season_podium'] = 1;
            }

            if ($scored && $position === 1 && ! isset($moments['campeao-temporada'])) {
                $moments['campeao-temporada'] = $at;
                $metrics['season_titles'] = 1;
            }
        }
    }

    private function statusSum(string $column): string
    {
        return 'COUNT('.$column.')';
    }

    private function statusWeight(string $column): string
    {
        return "CASE {$column} WHEN 'ganho' THEN 1 WHEN 'perdido' THEN 2 WHEN 'anulado' THEN 3 WHEN 'cancelado' THEN 4 WHEN 'pendente' THEN 5 ELSE 0 END";
    }

    private function countedAt(object $row): CarbonImmutable
    {
        $updated = $this->instant($row->updated_at);
        $settled = is_string($row->settled_at) && $row->settled_at !== ''
            ? $this->instant($row->settled_at)
            : null;

        if ($settled === null || $updated->greaterThan($settled)) {
            return $updated;
        }

        return $settled;
    }

    private function instant(mixed $value): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $value);
    }

    /**
     * @param  array{code: string, category: string, name: string, description: string, criterion: string, tier: string, metric: string, target: int|string}  $item
     * @return array<string, mixed>
     */
    private function card(array $item, int|string $current, ?CarbonInterface $unlockedAt): array
    {
        return [
            'code' => $item['code'],
            'name' => $item['name'],
            'description' => $item['description'],
            'criterion' => $item['criterion'],
            'category' => $item['category'],
            'tier' => $item['tier'],
            'metric' => $item['metric'],
            'current' => $this->metricValue($item['metric'], $current),
            'target' => $this->metricValue($item['metric'], $item['target']),
            'progress' => $this->percent($current, $item['target']),
            'unlocked_at' => $unlockedAt?->toIso8601String(),
        ];
    }

    private function reached(int|string $current, int|string $target): bool
    {
        return Credits::compare($this->decimal($current), $this->decimal($target)) >= 0;
    }

    private function percent(int|string $part, int|string $whole): string
    {
        $wholeDecimal = $this->decimal($whole);

        if (Credits::compare($wholeDecimal, '0.00') <= 0) {
            return '0.00';
        }

        $percent = bcmul(bcdiv($this->decimal($part), $wholeDecimal, 6), '100', 2);

        if (Credits::compare($percent, '100.00') > 0) {
            return '100.00';
        }

        return $percent;
    }

    private function metricValue(string $metric, int|string $value): string
    {
        if ($metric === 'points') {
            return $this->decimal($value);
        }

        return (string) (int) $this->decimal($value);
    }

    private function decimal(int|string $value): string
    {
        if (is_int($value)) {
            return $value.'.00';
        }

        $string = trim($value);

        if (preg_match('/^\d+$/', $string) === 1) {
            return $string.'.00';
        }

        return Credits::canonical($string);
    }

    private function tierWeight(string $tier): int
    {
        return match ($tier) {
            'legend' => 4,
            'gold' => 3,
            'silver' => 2,
            default => 1,
        };
    }
}
