<?php

namespace App\Services\Seasons;

use App\Models\Season;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

final class SeasonCalendar
{
    public function open(string $name, ?string $description, CarbonImmutable $startsAt, CarbonImmutable $endsAt): Season
    {
        $name = trim($name);
        $description = $this->description($description);
        $startsAt = $startsAt->utc();
        $endsAt = $endsAt->utc();

        if ($name === '' || mb_strlen($name) > 80) {
            throw new SeasonScheduleException('Informe um nome de até 80 caracteres.');
        }

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw new SeasonScheduleException('O encerramento precisa ser depois do início.');
        }

        $overlap = Season::query()
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();

        if ($overlap) {
            throw new SeasonScheduleException('Esse período cruza outra temporada.');
        }

        $season = Season::query()->create([
            'name' => $name,
            'description' => $description,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
        $season->ranked_role = 'ladder';
        $season->save();

        return $season;
    }

    public function parse(string $value): CarbonImmutable
    {
        $value = trim($value);

        if ($value === '') {
            throw new InvalidFormatException('Informe data e hora válidas.');
        }

        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $value) === 1) {
            return CarbonImmutable::parse($value)->utc();
        }

        return CarbonImmutable::parse($value, 'America/Sao_Paulo')->utc();
    }

    private function description(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        if ($description === '') {
            return null;
        }

        if (mb_strlen($description) > 500) {
            throw new SeasonScheduleException('A descrição aceita até 500 caracteres.');
        }

        return $description;
    }
}
