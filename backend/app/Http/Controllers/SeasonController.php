<?php

namespace App\Http\Controllers;

use App\Models\Season;
use App\Services\Ranked\RankedPatents;
use App\Services\Seasons\SeasonBoard;
use App\Support\BrazilianStates;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SeasonController extends Controller
{
    public function __construct(
        private readonly SeasonBoard $board,
        private readonly RankedPatents $patents,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->board->overview(CarbonImmutable::now()),
        ]);
    }

    public function show(Request $request, Season $season): JsonResponse
    {
        $viewerId = $request->user()?->id;

        $detail = $this->board->detail(
            $season,
            is_int($viewerId) ? $viewerId : null,
            $this->state($request),
            $this->search($request),
            CarbonImmutable::now(),
        );
        $detail['ranking'] = $this->patents->apply($detail['ranking']);

        return response()->json([
            'success' => true,
            'data' => $detail,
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

    private function search(Request $request): string
    {
        $query = $request->query('q', '');

        if ($query === null || $query === '') {
            return '';
        }

        if (! is_string($query)) {
            throw ValidationException::withMessages([
                'q' => 'Informe um nome de usuário.',
            ]);
        }

        $query = trim($query);

        if (mb_strlen($query) > 80) {
            throw ValidationException::withMessages([
                'q' => 'A busca aceita até 80 caracteres.',
            ]);
        }

        return $query;
    }
}
