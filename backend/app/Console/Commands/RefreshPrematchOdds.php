<?php

namespace App\Console\Commands;

use App\Services\Betting\PrematchSelectionOdds;
use Illuminate\Console\Command;

class RefreshPrematchOdds extends Command
{
    protected $signature = 'odds:refresh';

    protected $description = 'Atualiza as odds pré-jogo das partidas mapeadas';

    public function handle(PrematchSelectionOdds $odds): int
    {
        $odds->refresh();
        $this->info('Consulta de odds pré-jogo encerrada.');

        return self::SUCCESS;
    }
}
