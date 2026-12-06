<?php

namespace App\Console\Commands;

use App\Services\Seasons\SeasonCalendar;
use App\Services\Seasons\SeasonScheduleException;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;

class CreateSeason extends Command
{
    protected $signature = 'seasons:create {name} {starts_at} {ends_at} {--description=}';

    protected $description = 'Abre uma temporada. Data sem fuso é lida em America/Sao_Paulo.';

    public function handle(SeasonCalendar $calendar): int
    {
        try {
            $description = $this->option('description');
            $season = $calendar->open(
                (string) $this->argument('name'),
                is_string($description) ? $description : null,
                $calendar->parse((string) $this->argument('starts_at')),
                $calendar->parse((string) $this->argument('ends_at')),
            );
        } catch (SeasonScheduleException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (InvalidFormatException) {
            $this->error('Informe início e encerramento com data e hora válidas.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Temporada %d aberta, de %s até %s.',
            $season->id,
            $season->starts_at->utc()->toIso8601String(),
            $season->ends_at->utc()->toIso8601String(),
        ));

        return self::SUCCESS;
    }
}
