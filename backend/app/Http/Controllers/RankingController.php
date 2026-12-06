<?php

namespace App\Http\Controllers;

use App\Services\Ranked\RankedPatents;
use App\Services\Ranking\UserRanking;
use App\Support\BrazilianStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RankingController extends Controller
{
    public function __construct(
        private readonly UserRanking $ranking,
        private readonly RankedPatents $patents,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $viewerId = $request->user()?->id;
        $state = $this->state($request);
        $rows = $this->patents->apply($this->ranking->board(is_int($viewerId) ? $viewerId : null, $state));
        $query = $request->query('q', '');

        return response()->json([
            'success' => true,
            'state' => $state,
            'data' => $this->ranking->matching($rows, is_string($query) ? $query : ''),
        ]);
    }

    private function state(Request $request): ?string
    {
        $state = $request->query('state');

        if ($state === null || $state === '') {
            return null;
        }

        if (! is_string($state)) {
            throw ValidationException::withMessages([
                'state' => 'Informe uma UF válida.',
            ]);
        }

        $state = strtoupper(trim($state));

        if (! BrazilianStates::includes($state)) {
            throw ValidationException::withMessages([
                'state' => 'Informe uma UF válida.',
            ]);
        }

        return $state;
    }
}
