<?php

namespace App\Support;

final class BrazilianStates
{
    /**
     * @var list<string>
     */
    public const CODES = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO',
        'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI',
        'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    public static function includes(string $code): bool
    {
        return in_array($code, self::CODES, true);
    }

    public static function checkExpression(): string
    {
        $codes = implode(', ', array_map(
            static fn (string $code): string => "'".$code."'",
            self::CODES,
        ));

        return 'state is null or state in ('.$codes.')';
    }
}
