<?php

namespace App\Http\Controllers;

use App\Models\Season;
use App\Services\Seasons\SeasonArchive;
use App\Services\Seasons\SeasonBoard;
use App\Services\Seasons\SeasonCalendar;
use App\Services\Seasons\SeasonScheduleException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AdminSeasonController extends Controller
{
    public function index(SeasonBoard $board): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $board->catalog(CarbonImmutable::now()),
        ]);
    }

    public function store(Request $request, SeasonCalendar $calendar): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'starts_at' => ['required', 'string'],
            'ends_at' => ['required', 'string'],
        ], [
            'name.required' => 'Informe o nome da temporada.',
            'description.string' => 'A descrição precisa ser um texto.',
            'starts_at.required' => 'Informe a data e a hora de início.',
            'ends_at.required' => 'Informe a data e a hora de encerramento.',
        ]);

        try {
            $season = $calendar->open(
                $data['name'],
                $data['description'] ?? null,
                $calendar->parse($data['starts_at']),
                $calendar->parse($data['ends_at']),
            );
        } catch (SeasonScheduleException $exception) {
            throw ValidationException::withMessages([
                'season' => $exception->getMessage(),
            ]);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'starts_at' => 'Informe data e hora válidas.',
                'ends_at' => 'Informe data e hora válidas.',
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $season->id,
                'name' => $season->name,
                'description' => $season->description,
                'starts_at' => $season->starts_at->utc()->toIso8601String(),
                'ends_at' => $season->ends_at->utc()->toIso8601String(),
            ],
        ], 201);
    }

    public function close(Season $season, SeasonArchive $archive): JsonResponse
    {
        try {
            $closed = $archive->finish($season, CarbonImmutable::now());
        } catch (SeasonScheduleException $exception) {
            throw ValidationException::withMessages([
                'season' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $closed->id,
                'name' => $closed->name,
                'ends_at' => $closed->ends_at->utc()->toIso8601String(),
                'frozen' => $closed->frozen_at !== null,
            ],
        ]);
    }
}
