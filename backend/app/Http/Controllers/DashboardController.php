<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ranking\PlayerDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly PlayerDashboard $dashboard) {}

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return response()->json([
            'success' => true,
            'data' => $this->dashboard->forUser($user),
        ]);
    }
}
