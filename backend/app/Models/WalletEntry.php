<?php

namespace App\Models;

use App\Enums\WalletEntryType;
use App\Services\Betting\Credits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['wallet_id', 'ticket_id', 'type', 'amount', 'balance_after', 'idempotency_key'])]
class WalletEntry extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WalletEntryType::class,
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return array{id: int, type: string, amount: string, balance_after: string, ticket_id: int|null, created_at: string|null}
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'amount' => Credits::canonical($this->amount),
            'balance_after' => Credits::canonical($this->balance_after),
            'ticket_id' => $this->ticket_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
