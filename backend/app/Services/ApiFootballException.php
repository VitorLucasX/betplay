<?php

namespace App\Services;

use RuntimeException;

class ApiFootballException extends RuntimeException
{
    public function __construct(string $message, private readonly int $statusCode = 502)
    {
        parent::__construct($message);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}

class ApiFootballDateLimitException extends ApiFootballException
{
    public function __construct(public readonly string $date)
    {
        parent::__construct('A data solicitada não está disponível no plano da API-Football.', 502);
    }
}
