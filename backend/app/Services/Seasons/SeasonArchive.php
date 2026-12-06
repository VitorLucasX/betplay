<?php

namespace App\Services\Seasons;

use App\Models\Season;
use App\Services\Ranked\RankedSeasonClose;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SeasonArchive
{
    public function __construct(
        private readonly SeasonRanking $ranking,
        private readonly RankedSeasonClose $ranked,
    ) {}

    public function closeDue(CarbonImmutable $now): int
    {
        $ids = Season::query()
            ->whereNull('frozen_at')
            ->where('ends_at', '<=', $now)
            ->orderBy('id')
            ->pluck('id');
        $closed = 0;

        foreach ($ids as $id) {
            $season = Season::query()->find($id);

            if ($season !== null && $this->close($season, $now)) {
                $closed++;
            }
        }

        return $closed;
    }

    public function close(Season $season, CarbonImmutable $now): bool
    {
        if ($season->ends_at->greaterThan($now)) {
            return false;
        }

        return DB::transaction(function () use ($season, $now): bool {
            $locked = Season::query()->whereKey($season->id)->lockForUpdate()->first();

            if ($locked === null || $locked->frozen_at !== null || $locked->ends_at->greaterThan($now)) {
                return false;
            }

            $stamp = $now->utc()->format('Y-m-d H:i:s');
            $payload = [];

            foreach ($this->ranking->live($locked, null, null) as $row) {
                $payload[] = [
                    'season_id' => $locked->id,
                    'user_id' => $row['user_id'],
                    'username' => $row['username'],
                    'avatar' => $row['avatar'],
                    'state' => $row['state'],
                    'points' => $row['points'],
                    'hits' => $row['hits'],
                    'settled' => $row['settled'],
                    'position' => $row['position'],
                    'created_at' => $stamp,
                    'updated_at' => $stamp,
                ];
            }

            foreach (array_chunk($payload, 200) as $chunk) {
                DB::table('season_standings')->insert($chunk);
            }

            $locked->forceFill(['frozen_at' => $now])->save();
            $this->ranked->apply($locked);

            return true;
        });
    }

    public function finish(Season $season, CarbonImmutable $now): Season
    {
        return DB::transaction(function () use ($season, $now): Season {
            $locked = Season::query()->whereKey($season->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new SeasonScheduleException('Temporada não encontrada.');
            }

            if ($locked->frozen_at !== null || $locked->statusAt($now) === 'encerrada') {
                throw new SeasonScheduleException('Esta temporada já está encerrada.');
            }

            if ($locked->statusAt($now) !== 'em_andamento' || ! $now->greaterThan($locked->starts_at)) {
                throw new SeasonScheduleException('Só é possível encerrar uma temporada em andamento.');
            }

            $locked->ends_at = $now;
            $locked->save();

            if (! $this->close($locked, $now)) {
                throw new SeasonScheduleException('Não foi possível encerrar a temporada.');
            }

            return $locked->refresh();
        });
    }
}
