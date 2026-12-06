<?php

namespace App\Http\Controllers;

use App\Services\ApiFootballClient;
use App\Services\ApiFootballException;
use App\Services\Betting\PrematchSelectionOdds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FootballController extends Controller
{
    public function __construct(
        private readonly ApiFootballClient $client,
        private readonly PrematchSelectionOdds $prematch,
    ) {}

    public function fixtures(Request $request): JsonResponse
    {
        $rejected = $this->rejectUnknownParameters($request, []);

        if ($rejected !== null) {
            return $rejected;
        }

        return $this->respond(fn (): array => $this->prematch->decorate($this->client->fixtures()));
    }

    public function competitions(Request $request): JsonResponse
    {
        $rejected = $this->rejectUnknownParameters($request, []);

        if ($rejected !== null) {
            return $rejected;
        }

        return $this->respond(fn (): array => $this->client->competitions());
    }

    /**
     * @param  list<string>  $allowed
     */
    private function rejectUnknownParameters(Request $request, array $allowed): ?JsonResponse
    {
        $unknown = array_values(array_diff(array_keys($request->query()), $allowed));

        if ($unknown === []) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Parâmetros não permitidos: '.implode(', ', $unknown).'.',
        ], 422);
    }

    /**
     * @param  callable(): list<array<string, mixed>>  $callback
     */
    private function respond(callable $callback): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $callback(),
            ]);
        } catch (ApiFootballException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        }
    }
}
