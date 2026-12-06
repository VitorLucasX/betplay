<?php

namespace App\Services\Ranked;

use App\Services\Betting\Credits;
use InvalidArgumentException;

/**
 * Escada competitiva em memória.
 * Não lê temporada, ranking, carteira nem liquidação.
 */
final class RankedLadder
{
    public const FERRO_III = 0;

    public const FERRO_II = 1;

    public const FERRO_I = 2;

    public const BRONZE_III = 3;

    public const BRONZE_II = 4;

    public const BRONZE_I = 5;

    public const PRATA_III = 6;

    public const PRATA_II = 7;

    public const PRATA_I = 8;

    public const OURO_III = 9;

    public const OURO_II = 10;

    public const OURO_I = 11;

    public const PLATINA_III = 12;

    public const PLATINA_II = 13;

    public const PLATINA_I = 14;

    public const ESMERALDA_III = 15;

    public const ESMERALDA_II = 16;

    public const ESMERALDA_I = 17;

    public const DIAMANTE_III = 18;

    public const DIAMANTE_II = 19;

    public const DIAMANTE_I = 20;

    public const MESTRE = 21;

    public const GRAO_MESTRE = 22;

    public const DESAFIANTE = 23;

    public const PROMOTED = 'promoted';

    public const STAYED = 'stayed';

    public const RELEGATED = 'relegated';

    private const PATENTS = [
        'Ferro',
        'Bronze',
        'Prata',
        'Ouro',
        'Platina',
        'Esmeralda',
        'Diamante',
        'Mestre',
        'Grão-Mestre',
        'Desafiante',
    ];

    public function ceiling(int $scorers): int
    {
        if ($scorers < 1) {
            throw new InvalidArgumentException('A contagem de pontuadores começa em 1.');
        }

        return match (true) {
            $scorers <= 1 => self::FERRO_III,
            $scorers <= 3 => self::FERRO_I,
            $scorers <= 6 => self::BRONZE_I,
            $scorers <= 12 => self::PRATA_I,
            $scorers <= 24 => self::OURO_I,
            $scorers <= 49 => self::PLATINA_I,
            $scorers <= 99 => self::ESMERALDA_I,
            $scorers <= 199 => self::DIAMANTE_I,
            $scorers <= 399 => self::MESTRE,
            $scorers <= 799 => self::GRAO_MESTRE,
            default => self::DESAFIANTE,
        };
    }

    public function patent(int $tier): string
    {
        $this->assertTier($tier);

        $index = $tier <= self::DIAMANTE_I ? intdiv($tier, 3) : $tier - 14;

        return self::PATENTS[$index];
    }

    public function division(int $tier): ?int
    {
        $this->assertTier($tier);

        if ($tier >= self::MESTRE) {
            return null;
        }

        return 3 - ($tier % 3);
    }

    public function label(int $tier): string
    {
        $division = $this->division($tier);

        if ($division === null) {
            return $this->patent($tier);
        }

        return $this->patent($tier).' '.$this->roman($division);
    }

    public function higher(int $tier): ?int
    {
        $this->assertTier($tier);

        return $tier === self::DESAFIANTE ? null : $tier + 1;
    }

    public function lower(int $tier): ?int
    {
        $this->assertTier($tier);

        return $tier === self::FERRO_III ? null : $tier - 1;
    }

    /**
     * Chegada depois do posicionamento. A pontuação não escolhe o degrau.
     */
    public function entryTier(int $settled): ?int
    {
        if ($settled < 0) {
            throw new InvalidArgumentException('Liquidações inválidas.');
        }

        return $settled >= 1 ? self::FERRO_III : null;
    }

    /**
     * Temporada de posicionamento.
     * Quem não liquidou seleção fica sem patente.
     * Quem liquidou e zerou fica em Ferro III, fora da conta do teto.
     * Pontuadores vão do Ferro III até o teto da população. O melhor recebe o teto.
     * Empate desce o grupo inteiro para o pior degrau calculado no grupo.
     *
     * @param  list<array{user_id: int, points: string, settled: int}>  $players
     * @return list<array{user_id: int, tier: ?int}>
     */
    public function place(array $players): array
    {
        $rows = $this->contestants($players);
        $scorers = [];
        $placed = [];

        foreach ($rows as $row) {
            if ($row['settled'] < 1) {
                $placed[] = ['user_id' => $row['user_id'], 'tier' => null];

                continue;
            }

            if (Credits::compare($row['points'], '0.00') <= 0) {
                $placed[] = ['user_id' => $row['user_id'], 'tier' => self::FERRO_III];

                continue;
            }

            $scorers[] = $row;
        }

        foreach ($this->spread($scorers) as $userId => $tier) {
            $placed[] = ['user_id' => $userId, 'tier' => $tier];
        }

        usort($placed, fn (array $left, array $right): int => $left['user_id'] <=> $right['user_id']);

        return $placed;
    }

    /**
     * Temporada de escada, dentro de uma divisão.
     * Cota é a parte inteira de 20%. Abaixo de 5 pessoas a cota é zero.
     * Grupo empatado que não cabe inteiro na cota permanece.
     * Ponto zero ou seleção não liquidada não sobe, e a vaga não é repassada.
     * Ferro não desce. Desafiante não sobe.
     *
     * @param  list<array{user_id: int, points: string, settled: int}>  $players
     * @return list<array{user_id: int, from_tier: int, to_tier: int, movement: string, position: int, cohort_size: int}>
     */
    public function move(int $tier, array $players): array
    {
        $this->assertTier($tier);
        $ranked = $this->withPositions($this->byStanding($this->contestants($players)));
        $count = count($ranked);
        $quota = $count < 5 ? 0 : intdiv($count * 20, 100);
        $promoteQuota = $tier === self::DESAFIANTE ? 0 : $quota;
        $relegateQuota = $tier <= self::FERRO_I ? 0 : $quota;
        $groups = $this->tieGroups($ranked);
        $promoted = $this->takeGroups($groups, $promoteQuota, true);
        $relegated = $this->takeGroups(array_reverse($groups), $relegateQuota, false, $promoted);
        $moved = [];

        foreach ($ranked as $row) {
            $userId = $row['user_id'];
            $target = $tier;
            $movement = self::STAYED;

            if (isset($promoted[$userId])) {
                $target = $tier + 1;
                $movement = self::PROMOTED;
            } elseif (isset($relegated[$userId])) {
                $target = $tier - 1;
                $movement = self::RELEGATED;
            }

            $moved[] = [
                'user_id' => $userId,
                'from_tier' => $tier,
                'to_tier' => $target,
                'movement' => $movement,
                'position' => $row['position'],
                'cohort_size' => $count,
            ];
        }

        return $moved;
    }

    /**
     * Melhor posição da divisão com pontos acima de zero e seleção liquidada.
     * Empate divide o título.
     *
     * @param  list<array{user_id: int, points: string, settled: int}>  $players
     * @return list<int>
     */
    public function champions(array $players): array
    {
        $eligible = [];

        foreach ($this->byStanding($this->contestants($players)) as $row) {
            if ($row['settled'] >= 1 && Credits::compare($row['points'], '0.00') > 0) {
                $eligible[] = $row;
            }
        }

        if ($eligible === []) {
            return [];
        }

        $best = $eligible[0]['points'];
        $champions = [];

        foreach ($eligible as $row) {
            if (Credits::compare($row['points'], $best) !== 0) {
                break;
            }

            $champions[] = $row['user_id'];
        }

        return $champions;
    }

    /**
     * @param  list<array{user_id: int, points: string, settled: int}>  $scorers
     * @return array<int, int>
     */
    private function spread(array $scorers): array
    {
        if ($scorers === []) {
            return [];
        }

        $ordered = $this->byStanding($scorers);
        $count = count($ordered);
        $ceiling = $this->ceiling($count);
        $assigned = [];

        foreach ($ordered as $index => $row) {
            $tier = $count === 1 ? self::FERRO_III : intdiv(($count - 1 - $index) * $ceiling, $count - 1);
            $assigned[] = ['user_id' => $row['user_id'], 'points' => $row['points'], 'tier' => $tier];
        }

        $spread = [];
        $cursor = 0;
        $last = count($assigned);

        while ($cursor < $last) {
            $end = $cursor + 1;

            while ($end < $last && Credits::compare($assigned[$end]['points'], $assigned[$cursor]['points']) === 0) {
                $end++;
            }

            $worst = $assigned[$cursor]['tier'];

            for ($index = $cursor + 1; $index < $end; $index++) {
                $worst = min($worst, $assigned[$index]['tier']);
            }

            for ($index = $cursor; $index < $end; $index++) {
                $spread[$assigned[$index]['user_id']] = $worst;
            }

            $cursor = $end;
        }

        return $spread;
    }

    /**
     * @param  list<array{user_id: int, points: string, settled: int, position: int}>  $ranked
     * @return list<list<array{user_id: int, points: string, settled: int, position: int}>>
     */
    private function tieGroups(array $ranked): array
    {
        $groups = [];

        foreach ($ranked as $row) {
            $current = $groups === [] ? null : $groups[array_key_last($groups)];

            if ($current === null || Credits::compare($current[0]['points'], $row['points']) !== 0) {
                $groups[] = [$row];

                continue;
            }

            $groups[array_key_last($groups)][] = $row;
        }

        return $groups;
    }

    /**
     * @param  list<list<array{user_id: int, points: string, settled: int, position: int}>>  $groups
     * @param  array<int, true>  $blocked
     * @return array<int, true>
     */
    private function takeGroups(array $groups, int $quota, bool $rising, array $blocked = []): array
    {
        $chosen = [];
        $used = 0;

        foreach ($groups as $group) {
            if ($quota === 0 || $used >= $quota) {
                break;
            }

            foreach ($group as $row) {
                if (isset($blocked[$row['user_id']])) {
                    return $chosen;
                }
            }

            $size = count($group);

            if ($used + $size > $quota) {
                break;
            }

            if ($rising && ! $this->groupCanRise($group)) {
                break;
            }

            foreach ($group as $row) {
                $chosen[$row['user_id']] = true;
            }

            $used += $size;
        }

        return $chosen;
    }

    /**
     * @param  list<array{user_id: int, points: string, settled: int}>  $group
     */
    private function groupCanRise(array $group): bool
    {
        foreach ($group as $row) {
            if ($row['settled'] < 1 || Credits::compare($row['points'], '0.00') <= 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{user_id: int, points: string, settled: int}>  $players
     * @return list<array{user_id: int, points: string, settled: int}>
     */
    private function contestants(array $players): array
    {
        $seen = [];
        $rows = [];

        foreach ($players as $player) {
            if (! is_array($player) || ! isset($player['user_id'], $player['points'], $player['settled'])) {
                throw new InvalidArgumentException('Jogador incompleto.');
            }

            $userId = $player['user_id'];
            $settled = $player['settled'];

            if (! is_int($userId) || $userId < 1 || ! is_int($settled) || $settled < 0) {
                throw new InvalidArgumentException('Jogador inválido.');
            }

            if (isset($seen[$userId])) {
                throw new InvalidArgumentException('Jogador repetido.');
            }

            $seen[$userId] = true;
            $rows[] = [
                'user_id' => $userId,
                'points' => Credits::canonical((string) $player['points']),
                'settled' => $settled,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{user_id: int, points: string, settled: int}>  $rows
     * @return list<array{user_id: int, points: string, settled: int}>
     */
    private function byStanding(array $rows): array
    {
        usort($rows, function (array $left, array $right): int {
            $points = Credits::compare($right['points'], $left['points']);

            return $points !== 0 ? $points : $left['user_id'] <=> $right['user_id'];
        });

        return $rows;
    }

    /**
     * @param  list<array{user_id: int, points: string, settled: int}>  $ranked
     * @return list<array{user_id: int, points: string, settled: int, position: int}>
     */
    private function withPositions(array $ranked): array
    {
        $placed = [];

        foreach ($ranked as $index => $row) {
            $position = $index + 1;

            if ($index > 0 && Credits::compare($row['points'], $ranked[$index - 1]['points']) === 0) {
                $position = $placed[$index - 1]['position'];
            }

            $row['position'] = $position;
            $placed[] = $row;
        }

        return $placed;
    }

    private function roman(int $division): string
    {
        return match ($division) {
            3 => 'III',
            2 => 'II',
            1 => 'I',
            default => throw new InvalidArgumentException('Divisão inválida.'),
        };
    }

    private function assertTier(int $tier): void
    {
        if ($tier < self::FERRO_III || $tier > self::DESAFIANTE) {
            throw new InvalidArgumentException('Patente inválida.');
        }
    }
}
