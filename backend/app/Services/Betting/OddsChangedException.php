<?php

namespace App\Services\Betting;

use RuntimeException;

final class OddsChangedException extends RuntimeException
{
    /**
     * @param  list<array<string, mixed>>  $odds
     */
    public function __construct(public readonly array $odds)
    {
        parent::__construct('A cotação mudou. Atualize o cupom antes de confirmar.');
    }
}
