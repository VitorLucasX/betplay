<?php

namespace App\Console\Commands;

use App\Services\Betting\SettleTickets;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SettleBets extends Command
{
    protected $signature = 'bets:settle';

    protected $description = 'Liquida os bilhetes pendentes com o resultado oficial das partidas';

    public function handle(SettleTickets $settlement): int
    {
        $lock = null;

        try {
            $lock = Cache::lock('bets:settle', 110);

            if (! $lock->get()) {
                $this->info('A liquidação já está em execução.');

                return self::SUCCESS;
            }
        } catch (Throwable $exception) {
            Log::warning('Não foi possível obter o bloqueio da liquidação.', [
                'message' => $exception->getMessage(),
            ]);
            $lock = null;
        }

        try {
            $run = $settlement->run();
            $this->info(sprintf(
                'Partidas consultadas: %d. Bilhetes liquidados: %d. Falhas: %d.',
                $run->consulted,
                $run->settled,
                $run->failures,
            ));
        } finally {
            $lock?->release();
        }

        return self::SUCCESS;
    }
}
