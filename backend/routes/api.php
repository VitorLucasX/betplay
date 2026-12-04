<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FootballController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');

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

Route::get('/fixtures', [FootballController::class, 'fixtures']);
Route::get('/competitions', [FootballController::class, 'competitions']);
