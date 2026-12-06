<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTicketRequest;
use App\Models\Ticket;
use App\Services\ApiFootballException;
use App\Services\Betting\CancelTicket;
use App\Services\Betting\OddsChangedException;
use App\Services\Betting\PlaceTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __construct(
        private readonly PlaceTicket $placeTicket,
        private readonly CancelTicket $cancelTicket,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tickets = Ticket::query()
            ->where('user_id', $request->user()->id)
            ->with('selections')
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $tickets->map->present()->all(),
        ]);
    }

    public function show(Request $request, int $ticket): JsonResponse
    {
        $found = Ticket::query()
            ->whereKey($ticket)
            ->where('user_id', $request->user()->id)
            ->with('selections')
            ->firstOrFail();

        return response()->json($found->present());
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        try {
            $ticket = $this->placeTicket->place(
                $request->user(),
                $request->validated('stake'),
                $request->validated('selections'),
                $request->header('Idempotency-Key'),
            );
        } catch (OddsChangedException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'odds' => $exception->odds,
            ], 409);
        } catch (ApiFootballException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        }

        return response()->json($ticket->present(), $ticket->wasRecentlyCreated ? 201 : 200);
    }

    public function cancel(Request $request, int $ticket): JsonResponse
    {
        try {
            $cancelled = $this->cancelTicket->cancel($request->user(), $ticket);
        } catch (ApiFootballException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        }

        return response()->json($cancelled->present());
    }
}
