<?php

namespace App\Services;

class ApiFootballDateLimitException extends ApiFootballException
{
    public function __construct(public readonly string $date)
    {
        parent::__construct('A data solicitada não está disponível no plano da API-Football.', 502);
    }
}
