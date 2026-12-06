<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ranked\RankedBoard;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RankedController extends Controller
{
    public function __construct(private readonly RankedBoard $board) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return response()->json([
            'success' => true,
            'data' => $this->board->forUser($user, CarbonImmutable::now()),
        ]);
    }
}
