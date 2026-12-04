<?php

namespace App\Enums;

enum WalletEntryType: string
{
    case OpeningCredit = 'credito_inicial';
    case StakeDebit = 'debito_aposta';
    case CancelRefund = 'devolucao_cancelamento';
    case VoidRefund = 'devolucao_anulacao';
    case WinCredit = 'credito_aposta_ganha';

    public function isDebit(): bool
    {
        return $this === self::StakeDebit;
    }
}
