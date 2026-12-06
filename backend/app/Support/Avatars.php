<?php

namespace App\Support;

final class Avatars
{
    public const PHOTO = 'photo';

    /** @var list<string> */
    public const PRESETS = ['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8'];

    public static function checkExpression(): string
    {
        $values = implode(', ', array_map(
            static fn (string $code): string => "'".$code."'",
            [...self::PRESETS, self::PHOTO],
        ));

        return 'avatar is null or avatar in ('.$values.')';
    }
}
