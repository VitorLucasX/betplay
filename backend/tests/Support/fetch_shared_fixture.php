<?php

use App\Services\ApiFootballClient;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$sqlite = $argv[1] ?? '';
$counter = $argv[2] ?? '';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.connections.api_football_cache' => [
        'driver' => 'sqlite',
        'database' => $sqlite,
        'prefix' => '',
        'foreign_key_constraints' => false,
        'busy_timeout' => 5000,
        'journal_mode' => 'WAL',
    ],
    'cache.stores.database.connection' => 'api_football_cache',
    'cache.stores.database.lock_connection' => 'api_football_cache',
    'services.api_football.key' => 'teste',
    'services.api_football.url' => 'https://api.example.test',
]);

$app->make('db')->purge('api_football_cache');
Cache::purge('database');

Http::preventStrayRequests();
Http::fake(function () use ($counter) {
    file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
    usleep(1_500_000);

    return Http::response([
        'errors' => [],
        'response' => [[
            'fixture' => [
                'id' => 1557496,
                'date' => '2026-12-20T18:00:00+00:00',
                'status' => ['short' => 'NS'],
            ],
            'league' => ['id' => 39, 'name' => 'Premier League', 'country' => 'England'],
            'teams' => [
                'home' => ['id' => 1, 'name' => 'Tottenham', 'winner' => null],
                'away' => ['id' => 2, 'name' => 'Fulham', 'winner' => null],
            ],
            'goals' => ['home' => null, 'away' => null],
            'score' => [
                'halftime' => ['home' => null, 'away' => null],
                'fulltime' => ['home' => null, 'away' => null],
                'extratime' => ['home' => null, 'away' => null],
                'penalty' => ['home' => null, 'away' => null],
            ],
        ]],
    ]);
});

$fixture = $app->make(ApiFootballClient::class)->fixture(1557496);

if (! is_array($fixture) || (int) ($fixture['id'] ?? 0) !== 1557496) {
    fwrite(STDERR, "A consulta compartilhada não devolveu a partida.\n");
    exit(1);
}

exit(0);
