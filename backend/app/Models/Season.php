<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'starts_at', 'ends_at', 'frozen_at'])]
class Season extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'frozen_at' => 'datetime',
            'ranked_processed_at' => 'datetime',
        ];
    }

    public function standings(): HasMany
    {
        return $this->hasMany(SeasonStanding::class);
    }

    public function statusAt(CarbonInterface $now): string
    {
        if ($now->lessThan($this->starts_at)) {
            return 'agendada';
        }

        if ($now->lessThan($this->ends_at)) {
            return 'em_andamento';
        }

        return 'encerrada';
    }
}
