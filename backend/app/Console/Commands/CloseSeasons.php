<?php

namespace App\Console\Commands;

use App\Services\Seasons\SeasonArchive;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class CloseSeasons extends Command
{
    protected $signature = 'seasons:close';

    protected $description = 'Congela a classificação das temporadas cujo encerramento já passou';

    public function handle(SeasonArchive $archive): int
    {
        $closed = $archive->closeDue(CarbonImmutable::now());
        $this->info(sprintf('Temporadas encerradas: %d.', $closed));

        return self::SUCCESS;
    }
}
