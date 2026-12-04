<?php

namespace App\Services\Betting;

use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\Wallet;
use App\Models\WalletEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletLedger
{
    public function apply(
        Wallet $wallet,
        WalletEntryType $type,
        string $amount,
        ?Ticket $ticket,
        string $idempotencyKey,
    ): WalletEntry {
        return DB::transaction(function () use ($wallet, $type, $amount, $ticket, $idempotencyKey): WalletEntry {
            $locked = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            $current = Credits::canonical($locked->balance);
            $normalized = Credits::parse($amount);
            $next = $type->isDebit()
                ? Credits::sub($current, $normalized)
                : Credits::add($current, $normalized);

            if (Credits::compare($next, '0.00') < 0) {
                throw ValidationException::withMessages([
                    'stake' => 'Saldo insuficiente.',
                ]);
            }

            $locked->balance = $next;
            $locked->save();

            return WalletEntry::query()->create([
                'wallet_id' => $locked->id,
                'ticket_id' => $ticket?->id,
                'type' => $type,
                'amount' => $normalized,
                'balance_after' => $next,
                'idempotency_key' => $idempotencyKey,
            ]);
        });
    }
}
