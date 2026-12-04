<?php

namespace App\Services\Betting;

final class OpenFixture
{
    public static function fromShort(string $short): string
    {
        return match ($short) {
            'NS', 'TBD' => 'scheduled',
            '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE', 'INT' => 'live',
            'FT', 'AET', 'PEN' => 'finished',
            'CANC', 'ABD', 'AWD', 'WO' => 'cancelled',
            'PST' => 'postponed',
            'SUSP' => 'suspended',
            default => 'unavailable',
        };
    }

    public static function refusal(?FixtureQuote $quote): ?string
    {
        if ($quote === null) {
            return 'A partida não está disponível para apostas.';
        }

        return match ($quote->status) {
            'finished' => 'A partida já foi encerrada.',
            'cancelled' => 'A partida foi cancelada.',
            'postponed' => 'A partida foi adiada.',
            'suspended' => 'A partida está suspensa.',
            'live' => 'A partida já começou.',
            'scheduled' => $quote->kickoff->lessThanOrEqualTo(now())
                ? 'A partida já começou.'
                : null,
            default => 'A partida não está disponível para apostas.',
        };
    }
}
