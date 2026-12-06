<?php

namespace App\Services\Betting;

use App\Enums\BetMarket;
use App\Enums\BetStatus;
use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\TicketSelection;
use App\Models\Wallet;
use App\Services\Achievements\AchievementUnlocker;
use App\Services\ApiFootballException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SettleTickets
{
    public function __construct(
        private readonly ResultLookup $results,
        private readonly WalletLedger $ledger,
        private readonly AchievementUnlocker $achievements,
    ) {}

    public function run(int $limit = 8): SettlementRun
    {
        $fixtureIds = $this->dueFixtureIds($limit);

        if ($fixtureIds === []) {
            Log::info('Liquidação sem partidas para consultar.');

            return new SettlementRun(0, 0, 0);
        }

        $decisions = [];
        $consulted = 0;
        $failures = 0;

        foreach ($fixtureIds as $fixtureId) {
            try {
                $decision = $this->results->find($fixtureId);
                $consulted++;
            } catch (ApiFootballException $exception) {
                $failures++;
                Log::warning('Falha ao consultar partida para liquidação.', [
                    'fixture_id' => $fixtureId,
                    'message' => $exception->getMessage(),
                ]);

                if ($exception->statusCode() === 429) {
                    break;
                }

                $this->pause($fixtureId, 120);

                continue;
            }

            if ($decision === null) {
                Log::warning('Partida indisponível para liquidação.', [
                    'fixture_id' => $fixtureId,
                ]);
                $this->pause($fixtureId, 120);

                continue;
            }

            Log::info('Consulta de liquidação.', [
                'fixture_id' => $fixtureId,
                'short' => $decision->short,
                'action' => $decision->action,
            ]);
            $decisions[$fixtureId] = $decision;

            if ($decision->action === 'wait') {
                $this->pause($fixtureId, $decision->retryAfterSeconds());
            }
        }

        $settled = 0;

        foreach ($this->ticketIds(array_keys($decisions)) as $ticketId) {
            try {
                if ($this->settleOne($ticketId, $decisions)) {
                    $settled++;
                }
            } catch (UniqueConstraintViolationException) {
                Log::info('Bilhete já liquidado por outra execução.', [
                    'ticket_id' => $ticketId,
                ]);
            } catch (Throwable $exception) {
                $failures++;
                Log::error('Falha ao liquidar bilhete.', [
                    'ticket_id' => $ticketId,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        return new SettlementRun($consulted, $settled, $failures);
    }

    /**
     * @param  array<int, FixtureDecision>  $decisions
     */
    private function settleOne(int $ticketId, array $decisions): bool
    {
        $userId = null;
        $closed = DB::transaction(function () use ($ticketId, $decisions, &$userId): bool {
            $ticket = Ticket::query()->whereKey($ticketId)->lockForUpdate()->first();

            if ($ticket === null || $ticket->status === BetStatus::Cancelled) {
                return false;
            }

            if (! in_array($ticket->status, [BetStatus::Pending, BetStatus::Lost], true)) {
                return false;
            }

            $userId = (int) $ticket->user_id;

            $ticket->load('selections');

            if ($ticket->status === BetStatus::Pending) {
                Wallet::query()->where('user_id', $ticket->user_id)->lockForUpdate()->firstOrFail();
            }

            $this->applyResults($ticket, $decisions);

            if ($ticket->status === BetStatus::Lost) {
                return false;
            }

            return $this->closePendingTicket($ticket);
        });

        if ($userId !== null) {
            $this->syncAchievements($userId);
        }

        return $closed;
    }

    private function syncAchievements(int $userId): void
    {
        try {
            $this->achievements->evaluate($userId);
        } catch (Throwable $exception) {
            Log::error('Falha ao avaliar conquistas.', [
                'user_id' => $userId,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<int, FixtureDecision>  $decisions
     */
    private function applyResults(Ticket $ticket, array $decisions): void
    {
        foreach ($ticket->selections as $selection) {
            if ($selection->status !== BetStatus::Pending || $selection->market !== BetMarket::Result) {
                continue;
            }

            if (! in_array($selection->selection, ['home', 'draw', 'away'], true)) {
                continue;
            }

            $decision = $decisions[(int) $selection->fixture_id] ?? null;

            if (! $decision instanceof FixtureDecision || $decision->action === 'wait') {
                continue;
            }

            $graded = $this->grade($selection, $decision);

            if ($graded === null) {
                continue;
            }

            $selection->status = $graded['status'];
            $selection->result = $graded['result'];
            $selection->save();
        }
    }

    /**
     * @return array{status: BetStatus, result: string}|null
     */
    private function grade(TicketSelection $selection, FixtureDecision $decision): ?array
    {
        if ($decision->action === 'void') {
            return [
                'status' => BetStatus::Void,
                'result' => $decision->label(),
            ];
        }

        if ($decision->action !== 'grade' || $decision->home === null || $decision->away === null) {
            return null;
        }

        $outcome = match (true) {
            $decision->home > $decision->away => 'home',
            $decision->home < $decision->away => 'away',
            default => 'draw',
        };

        return [
            'status' => $selection->selection === $outcome ? BetStatus::Won : BetStatus::Lost,
            'result' => $decision->label(),
        ];
    }

    private function closePendingTicket(Ticket $ticket): bool
    {
        $statuses = $ticket->selections->map(
            fn (TicketSelection $selection): BetStatus => $selection->status,
        );

        if ($statuses->contains(BetStatus::Lost)) {
            $ticket->status = BetStatus::Lost;
            $ticket->settled_at = now();
            $ticket->save();
            $this->logSettlement($ticket, null);

            return true;
        }

        if ($statuses->contains(BetStatus::Pending) || $statuses->isEmpty()) {
            return false;
        }

        if (! $statuses->every(fn (BetStatus $status): bool => in_array($status, [BetStatus::Won, BetStatus::Void], true))) {
            return false;
        }

        $voided = $statuses->every(fn (BetStatus $status): bool => $status === BetStatus::Void);
        $amount = $voided
            ? Credits::canonical($ticket->stake)
            : $this->payout($ticket);

        if (Credits::exceedsColumn($amount)) {
            throw new \RuntimeException('O retorno da liquidação excede o limite permitido.');
        }

        $ticket->status = $voided ? BetStatus::Void : BetStatus::Won;
        $ticket->settled_at = now();
        $ticket->save();

        $wallet = Wallet::query()->where('user_id', $ticket->user_id)->lockForUpdate()->firstOrFail();
        $this->ledger->apply(
            $wallet,
            $voided ? WalletEntryType::VoidRefund : WalletEntryType::WinCredit,
            $amount,
            $ticket,
            'ticket:'.$ticket->id.':'.($voided ? 'void' : 'win'),
        );
        $this->logSettlement($ticket, $amount);

        return true;
    }

    private function payout(Ticket $ticket): string
    {
        $hasVoid = $ticket->selections->contains(
            fn (TicketSelection $selection): bool => $selection->status === BetStatus::Void,
        );

        if (! $hasVoid) {
            return Credits::canonical($ticket->potential_return);
        }

        $odds = [];

        foreach ($ticket->selections as $selection) {
            $odds[] = $selection->status === BetStatus::Void
                ? '1.00'
                : Credits::canonical($selection->odd);
        }

        $totalOdd = Credits::product($odds);

        return Credits::multiply(Credits::canonical($ticket->stake), $totalOdd);
    }

    private function logSettlement(Ticket $ticket, ?string $amount): void
    {
        Log::info('Bilhete liquidado.', [
            'ticket_id' => $ticket->id,
            'user_id' => $ticket->user_id,
            'status' => $ticket->status->value,
            'amount' => $amount,
        ]);
    }

    /**
     * @return list<int>
     */
    private function dueFixtureIds(int $limit): array
    {
        $candidates = TicketSelection::query()
            ->select('fixture_id')
            ->where('status', BetStatus::Pending)
            ->where('kickoff', '<=', now())
            ->whereHas('ticket', function ($query): void {
                $query->whereIn('status', [BetStatus::Pending, BetStatus::Lost]);
            })
            ->distinct()
            ->orderBy('fixture_id')
            ->limit(100)
            ->pluck('fixture_id');

        $due = [];

        foreach ($candidates as $fixtureId) {
            $fixtureId = (int) $fixtureId;

            if ($this->paused($fixtureId)) {
                continue;
            }

            $due[] = $fixtureId;

            if (count($due) >= $limit) {
                break;
            }
        }

        return $due;
    }

    /**
     * @param  list<int>  $fixtureIds
     * @return list<int>
     */
    private function ticketIds(array $fixtureIds): array
    {
        if ($fixtureIds === []) {
            return [];
        }

        return Ticket::query()
            ->whereIn('status', [BetStatus::Pending, BetStatus::Lost])
            ->whereHas('selections', function ($query) use ($fixtureIds): void {
                $query->where('status', BetStatus::Pending)
                    ->whereIn('fixture_id', $fixtureIds);
            })
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    private function paused(int $fixtureId): bool
    {
        try {
            return Cache::has($this->pauseKey($fixtureId));
        } catch (Throwable $exception) {
            Log::warning('Não foi possível ler a pausa da consulta.', [
                'fixture_id' => $fixtureId,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function pause(int $fixtureId, int $seconds): void
    {
        try {
            Cache::put($this->pauseKey($fixtureId), true, now()->addSeconds($seconds));
        } catch (Throwable $exception) {
            Log::warning('Não foi possível registrar a pausa da consulta.', [
                'fixture_id' => $fixtureId,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function pauseKey(int $fixtureId): string
    {
        return 'settlement:wait:'.$fixtureId;
    }
}
