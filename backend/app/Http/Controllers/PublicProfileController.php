<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ranked\RankedPatents;
use App\Services\Ranking\PlayerDashboard;
use Illuminate\Http\JsonResponse;

class PublicProfileController extends Controller
{
    public function __construct(
        private readonly PlayerDashboard $dashboard,
        private readonly RankedPatents $patents,
    ) {}

    public function show(User $user): JsonResponse
    {
        $summary = $this->dashboard->forUser($user);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'username' => $user->username,
                'avatar' => is_string($user->avatar) && $user->avatar !== '' ? $user->avatar : null,
                'state' => is_string($user->state) && $user->state !== '' ? $user->state : null,
                'points' => $summary['points'],
                'position' => $summary['position'],
                'selections' => $summary['selections'],
                'recent' => $summary['recent'],
                'ranked' => $this->patents->forUser($user->id),
            ],
        ]);
    }
}
