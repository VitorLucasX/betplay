<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Achievements\Catalog;
use App\Services\Achievements\AchievementUnlocker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AchievementController extends Controller
{
    public function __construct(private readonly AchievementUnlocker $achievements) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->achievements->present((int) $request->user()->id),
        ]);
    }

    public function seen(Request $request): JsonResponse
    {
        $data = $request->validate([
            'codes' => ['required', 'array', 'min:1', 'max:30'],
            'codes.*' => ['required', 'string', Rule::in(Catalog::codes())],
        ]);

        $this->achievements->markSeen((int) $request->user()->id, $data['codes']);

        return response()->json([
            'success' => true,
        ]);
    }

    public function publicShow(User $user): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->achievements->presentPublic($user->id),
        ]);
    }
}
