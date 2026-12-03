<?php

use App\Http\Controllers\FootballController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/status', function () {
    return response()->json([
        'success' => true,
        'message' => 'BET PLAY API funcionando!',
    ]);
});

Route::get('/fixtures', [FootballController::class, 'fixtures']);
Route::get('/competitions', [FootballController::class, 'competitions']);
