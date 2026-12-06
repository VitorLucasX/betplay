<?php

namespace App\Models;

use App\Enums\BetMarket;
use App\Enums\BetStatus;
use App\Services\Betting\Credits;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ticket_id',
    'fixture_id',
    'competition_id',
    'competition_name',
    'home_team',
    'away_team',
    'kickoff',
    'market',
    'selection',
    'line',
    'odd',
    'bookmaker_id',
    'bookmaker_name',
    'odds_origin',
    'odds_updated_at',
    'status',
    'result',
])]
class TicketSelection extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kickoff' => 'datetime',
            'market' => BetMarket::class,
            'line' => 'decimal:2',
            'odd' => 'decimal:2',
            'odds_updated_at' => 'datetime',
            'status' => BetStatus::class,
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'fixture_id' => $this->fixture_id,
            'competition' => [
                'id' => $this->competition_id,
                'name' => $this->competition_name,
            ],
            'home_team' => $this->home_team,
            'away_team' => $this->away_team,
            'kickoff' => $this->kickoff?->toIso8601String(),
            'market' => $this->market->value,
            'selection' => $this->selection,
            'line' => $this->line === null ? null : Credits::canonical($this->line),
            'odd' => Credits::canonical($this->odd),
            'bookmaker_id' => $this->bookmaker_id,
            'bookmaker_name' => $this->bookmaker_name,
            'odds_origin' => $this->odds_origin,
            'odds_updated_at' => $this->odds_updated_at?->toIso8601String(),
            'status' => $this->status->value,
            'result' => $this->result,
        ];
    }
}
