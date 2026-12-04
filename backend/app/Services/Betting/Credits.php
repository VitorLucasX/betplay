<?php

namespace App\Services\Betting;

use InvalidArgumentException;

final class Credits
{
    public const COLUMN_MAX = '999999999999.99';

    public static function parse(mixed $value): string
    {
        if (is_int($value)) {
            return $value.'.00';
        }

        if (is_float($value)) {
            $rounded = round($value, 2);
            if (abs($value - $rounded) > 0.0000001) {
                throw new InvalidArgumentException('Informe um valor com no máximo duas casas decimais.');
            }

            return number_format($rounded, 2, '.', '');
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException('Informe um valor válido.');
        }

        $normalized = trim(str_replace(',', '.', $value));
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $normalized)) {
            throw new InvalidArgumentException('Informe um valor com no máximo duas casas decimais.');
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '00');

        return $whole.'.'.str_pad(substr($fraction, 0, 2), 2, '0');
    }

    public static function canonical(mixed $value): string
    {
        return self::parse(is_string($value) ? $value : (string) $value);
    }

    public static function add(string $left, string $right): string
    {
        return bcadd($left, $right, 2);
    }

    public static function sub(string $left, string $right): string
    {
        return bcsub($left, $right, 2);
    }

    public static function compare(string $left, string $right): int
    {
        return bccomp($left, $right, 2);
    }

    /**
     * Produto na mesma conta do cupom: doubles IEEE-754 e Math.round((valor + EPSILON) * 100) / 100.
     * O half-up incide sobre o valor que o navegador realmente multiplica.
     *
     * @param  list<string>  $odds
     */
    public static function product(array $odds): string
    {
        $total = 1.0;

        foreach ($odds as $odd) {
            $total *= (float) $odd;
        }

        return self::roundSlip($total);
    }

    public static function multiply(string $amount, string $odd): string
    {
        return self::roundSlip((float) $amount * (float) $odd);
    }

    public static function exceedsColumn(string $amount): bool
    {
        return self::compare($amount, self::COLUMN_MAX) > 0;
    }

    private static function roundSlip(float $value): string
    {
        if (! is_finite($value) || $value < 0) {
            throw new InvalidArgumentException('Valor monetário inválido.');
        }

        $epsilon = 2.2204460492503130808472633361816e-16;
        $cents = self::mathRound(($value + $epsilon) * 100);

        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Math.round do JavaScript: no meio, o positivo sobe.
     */
    private static function mathRound(float $value): float
    {
        $floor = floor($value);
        $fraction = $value - $floor;

        if ($fraction < 0.5) {
            return $floor;
        }

        return $floor + 1.0;
    }

    public static function roundHalfUp(string $value): string
    {
        if (! preg_match('/^\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException('Valor monetário inválido.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '000');
        $fraction = str_pad($fraction, 3, '0');
        $cents = substr($fraction, 0, 2);
        $base = $whole.'.'.$cents;

        if ($fraction[2] >= '5') {
            return bcadd($base, '0.01', 2);
        }

        return $base;
    }
}
