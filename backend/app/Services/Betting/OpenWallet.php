<?php

namespace App\Services\Betting;

use App\Enums\WalletEntryType;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class OpenWallet
{
    public function __construct(private readonly WalletLedger $ledger) {}

    public function for(User $user): Wallet
    {
        $existing = Wallet::query()->where('user_id', $user->id)->first();
        if ($existing) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($user): Wallet {
                $wallet = Wallet::query()->where('user_id', $user->id)->lockForUpdate()->first();
                if ($wallet) {
                    return $wallet;
                }

                $wallet = Wallet::query()->create([
                    'user_id' => $user->id,
                    'balance' => '0.00',
                ]);
                $this->ledger->apply(
                    $wallet,
                    WalletEntryType::OpeningCredit,
                    '2500.00',
                    null,
                    'wallet:'.$user->id.':opening',
                );

                return $wallet->fresh() ?? $wallet;
            });
        } catch (UniqueConstraintViolationException) {
            return Wallet::query()->where('user_id', $user->id)->firstOrFail();
        }
    }
}
