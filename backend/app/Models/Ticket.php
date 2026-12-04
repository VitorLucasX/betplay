<?php

namespace App\Models;

use App\Enums\BetStatus;
use App\Services\Betting\Credits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'stake',
    'total_odd',
    'potential_return',
    'status',
    'idempotency_key',
    'request_hash',
    'settled_at',
    'cancelled_at',
])]
class Ticket extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stake' => 'decimal:2',
            'total_odd' => 'decimal:2',
            'potential_return' => 'decimal:2',
            'status' => BetStatus::class,
            'settled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function selections(): HasMany
    {
        return $this->hasMany(TicketSelection::class)->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'stake' => Credits::canonical($this->stake),
            'total_odd' => Credits::canonical($this->total_odd),
            'potential_return' => Credits::canonical($this->potential_return),
            'status' => $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
            'settled_at' => $this->settled_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'selections' => $this->selections->map(fn (TicketSelection $selection): array => $selection->present())->all(),
        ];
    }
}
