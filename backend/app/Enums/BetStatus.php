<?php

namespace App\Enums;

enum BetStatus: string
{
    case Pending = 'pendente';
    case Won = 'ganho';
    case Lost = 'perdido';
    case Void = 'anulado';
    case Cancelled = 'cancelado';
}
