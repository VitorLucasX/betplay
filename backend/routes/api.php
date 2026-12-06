<?php

use App\Http\Controllers\AchievementController;
use App\Http\Controllers\AdminSeasonController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\FootballController;
use App\Http\Controllers\RankedController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\SeasonController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');
Route::get('/me/dashboard', [DashboardController::class, 'show'])->middleware('auth:sanctum');
Route::get('/ranked', [RankedController::class, 'show'])->middleware('auth:sanctum');
Route::get('/me/achievements', [AchievementController::class, 'show'])->middleware('auth:sanctum');
Route::post('/me/achievements/seen', [AchievementController::class, 'seen'])->middleware('auth:sanctum');
Route::patch('/user', [AuthController::class, 'update'])->middleware('auth:sanctum');
Route::patch('/user/password', [AuthController::class, 'password'])->middleware('auth:sanctum');
Route::patch('/user/avatar', [AuthController::class, 'avatar'])->middleware('auth:sanctum');
Route::post('/user/avatar', [AuthController::class, 'photo'])->middleware('auth:sanctum');
Route::get('/users/{user}/avatar', [AuthController::class, 'showAvatar'])->whereNumber('user');
Route::get('/users/{user}/profile', [PublicProfileController::class, 'show'])->whereNumber('user');
Route::get('/users/{user}/achievements', [AchievementController::class, 'publicShow'])->whereNumber('user');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/wallet', [WalletController::class, 'show']);
    Route::get('/wallet/entries', [WalletController::class, 'entries']);
    Route::get('/tickets', [TicketController::class, 'index']);
    Route::post('/tickets', [TicketController::class, 'store']);
    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket');
    Route::post('/tickets/{ticket}/cancel', [TicketController::class, 'cancel'])->whereNumber('ticket');
});

Route::get('/status', function () {
    return response()->json([
        'success' => true,
        'message' => 'BET PLAY API funcionando!',
    ]);
});

Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('/admin/seasons', [AdminSeasonController::class, 'index']);
    Route::post('/admin/seasons', [AdminSeasonController::class, 'store']);
    Route::post('/admin/seasons/{season}/close', [AdminSeasonController::class, 'close'])->whereNumber('season');
});

Route::get('/fixtures', [FootballController::class, 'fixtures']);
Route::get('/competitions', [FootballController::class, 'competitions']);
Route::get('/ranking', [RankingController::class, 'index']);
Route::get('/seasons', [SeasonController::class, 'index']);
Route::get('/seasons/{season}', [SeasonController::class, 'show'])->whereNumber('season');
