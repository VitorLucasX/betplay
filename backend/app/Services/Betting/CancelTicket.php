<?php

namespace App\Services\Betting;

use App\Enums\BetStatus;
use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelTicket
{
    public function __construct(
        private readonly FixtureLookup $fixtures,
        private readonly WalletLedger $ledger,
    ) {}

    public function cancel(User $user, int $ticketId): Ticket
    {
        $ticket = Ticket::query()->with('selections')->whereKey($ticketId)->first();

        if ($ticket === null || $ticket->user_id !== $user->id) {
            throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
        }

        if ($ticket->status === BetStatus::Cancelled) {
            throw ValidationException::withMessages([
                'ticket' => 'Este bilhete já foi cancelado.',
            ]);
        }

        if ($ticket->status !== BetStatus::Pending || $ticket->selections->isEmpty()) {
            throw ValidationException::withMessages([
                'ticket' => 'Este bilhete não pode ser cancelado.',
            ]);
        }

        $quotes = [];

        foreach ($ticket->selections as $selection) {
            $quote = $this->fixtures->find((int) $selection->fixture_id);
            $reason = $this->refusal($quote);

            if ($reason !== null) {
                throw ValidationException::withMessages([
                    'ticket' => $reason,
                ]);
            }

            $quotes[] = $quote;
        }

        return DB::transaction(function () use ($user, $ticketId, $quotes): Ticket {
            $ticket = Ticket::query()->whereKey($ticketId)->lockForUpdate()->first();

            if ($ticket === null || $ticket->user_id !== $user->id) {
                throw (new ModelNotFoundException)->setModel(Ticket::class, [$ticketId]);
            }

            if ($ticket->status === BetStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'ticket' => 'Este bilhete já foi cancelado.',
                ]);
            }

            if ($ticket->status !== BetStatus::Pending) {
                throw ValidationException::withMessages([
                    'ticket' => 'Este bilhete não pode ser cancelado.',
                ]);
            }

            foreach ($quotes as $quote) {
                $reason = $this->refusal($quote);

                if ($reason !== null) {
                    throw ValidationException::withMessages([
                        'ticket' => $reason,
                    ]);
                }
            }

            $ticket->status = BetStatus::Cancelled;
            $ticket->cancelled_at = now();
            $ticket->save();

            $ticket->load('selections');

            foreach ($ticket->selections as $selection) {
                $selection->status = BetStatus::Cancelled;
                $selection->save();
            }

            $wallet = Wallet::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $this->ledger->apply(
                $wallet,
                WalletEntryType::CancelRefund,
                Credits::canonical($ticket->stake),
                $ticket,
                'ticket:'.$ticket->id.':cancel',
            );

            return $ticket->fresh('selections') ?? $ticket;
        });
    }

    private function refusal(?FixtureQuote $quote): ?string
    {
        if ($quote === null || in_array($quote->status, ['unavailable', 'suspended'], true)) {
            return 'Não foi possível confirmar a situação da partida.';
        }

        if ($quote->status === 'postponed') {
            return null;
        }

        if ($quote->status === 'finished') {
            return 'A partida já foi encerrada.';
        }

        if ($quote->status === 'cancelled') {
            return 'A partida foi cancelada.';
        }

        if ($quote->status === 'live' || $quote->status !== 'scheduled' || $quote->kickoff->lessThanOrEqualTo(now())) {
            return 'O bilhete não pode ser cancelado depois do início de uma partida.';
        }

        return null;
    }
}
