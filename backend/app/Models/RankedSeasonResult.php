<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'season_id',
    'user_id',
    'username',
    'avatar',
    'state',
    'tier_before',
    'tier_after',
    'movement',
    'division_position',
    'cohort_size',
    'points',
    'hits',
    'settled',
    'division_champion',
])]
class RankedSeasonResult extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tier_before' => 'integer',
            'tier_after' => 'integer',
            'division_position' => 'integer',
            'cohort_size' => 'integer',
            'points' => 'decimal:2',
            'hits' => 'integer',
            'settled' => 'integer',
            'division_champion' => 'boolean',
        ];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
