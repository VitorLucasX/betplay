<?php

namespace App\Services\Betting;

final class FictionalOdds
{
    /**
     * Mesma tabela e o mesmo hash do frontend. A odd gravada nasce aqui.
     *
     * @var list<array{home: float, draw: float, away: float}>
     */
    private const TABLE = [
        ['home' => 1.72, 'draw' => 3.45, 'away' => 5.2],
        ['home' => 2.85, 'draw' => 2.7, 'away' => 2.9],
        ['home' => 2.55, 'draw' => 3.05, 'away' => 2.8],
        ['home' => 1.22, 'draw' => 5.8, 'away' => 9.4],
        ['home' => 2.4, 'draw' => 3.15, 'away' => 2.95],
        ['home' => 1.95, 'draw' => 3.3, 'away' => 3.9],
        ['home' => 3.6, 'draw' => 3.4, 'away' => 2],
        ['home' => 2.15, 'draw' => 3.2, 'away' => 3.4],
        ['home' => 2.7, 'draw' => 3.1, 'away' => 2.65],
        ['home' => 2.85, 'draw' => 3.05, 'away' => 2.55],
        ['home' => 2.25, 'draw' => 3.15, 'away' => 3.25],
        ['home' => 4.4, 'draw' => 3.5, 'away' => 1.78],
    ];

    public static function price(int $fixtureId, string $selection): string
    {
        $hash = 0;
        $id = (string) $fixtureId;
        $length = strlen($id);

        for ($index = 0; $index < $length; $index++) {
            $hash = (($hash * 31) + ord($id[$index])) & 0xFFFFFFFF;
        }

        $row = self::TABLE[$hash % count(self::TABLE)];

        return number_format($row[$selection], 2, '.', '');
    }
}
