<?php

namespace App\Http\Controllers;

use App\Services\Betting\OpenWallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(private readonly OpenWallet $wallets) {}

    public function show(Request $request): JsonResponse
    {
        $wallet = $this->wallets->for($request->user());

        return response()->json($wallet->present());
    }

    public function entries(Request $request): JsonResponse
    {
        $wallet = $this->wallets->for($request->user());
        $entries = $wallet->entries()->latest('id')->limit(100)->get();

        return response()->json([
            'data' => $entries->map->present()->all(),
        ]);
    }
}
