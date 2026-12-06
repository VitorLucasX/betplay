<?php

namespace App\Services\Betting;

use App\Enums\BetMarket;
use App\Enums\BetStatus;
use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\TicketIdempotency;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Achievements\AchievementUnlocker;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class PlaceTicket
{
    public function __construct(
        private readonly FixtureLookup $fixtures,
        private readonly SelectionOdds $odds,
        private readonly OpenWallet $wallets,
        private readonly WalletLedger $ledger,
        private readonly AchievementUnlocker $achievements,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $selections
     */
    public function place(User $user, mixed $stake, array $selections, ?string $idempotencyKey): Ticket
    {
        $idempotencyKey = $this->idempotencyKey($idempotencyKey);
        $normalizedStake = $this->stake($stake);
        $hash = $this->hash($normalizedStake, $selections);

        $existing = $this->existing($user, $idempotencyKey, $hash);
        if ($existing) {
            return $existing;
        }

        $this->claim($user, $idempotencyKey, $hash);
        $this->wallets->for($user);
        $priced = $this->price($selections);
        $totalOdd = Credits::product(array_column($priced, 'odd'));
        if (Credits::compare($totalOdd, '1000000.00') > 0 || Credits::exceedsColumn($totalOdd)) {
            throw ValidationException::withMessages([
                'selections' => 'A odd total excede o limite.',
            ]);
        }
        $potentialReturn = Credits::multiply($normalizedStake, $totalOdd);
        if (Credits::exceedsColumn($normalizedStake) || Credits::exceedsColumn($potentialReturn)) {
            throw ValidationException::withMessages([
                'stake' => 'O retorno potencial excede o limite permitido.',
            ]);
        }

        try {
            $ticket = DB::transaction(function () use ($user, $normalizedStake, $priced, $totalOdd, $potentialReturn, $idempotencyKey, $hash): Ticket {
                $existing = $this->existing($user, $idempotencyKey, $hash);
                if ($existing) {
                    return $existing;
                }

                $priced = $this->confirm($priced);

                $wallet = Wallet::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                $ticket = Ticket::query()->create([
                    'user_id' => $user->id,
                    'stake' => $normalizedStake,
                    'total_odd' => $totalOdd,
                    'potential_return' => $potentialReturn,
                    'status' => BetStatus::Pending,
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $hash,
                ]);
                $this->ledger->apply(
                    $wallet,
                    WalletEntryType::StakeDebit,
                    $normalizedStake,
                    $ticket,
                    'ticket:'.$ticket->id.':stake',
                );

                foreach ($priced as $row) {
                    $quote = $row['fixture'];
                    $prematch = $row['prematch'];
                    $ticket->selections()->create([
                        'fixture_id' => $quote->id,
                        'competition_id' => $quote->competitionId,
                        'competition_name' => $quote->competitionName,
                        'home_team' => $quote->homeTeam,
                        'away_team' => $quote->awayTeam,
                        'kickoff' => $quote->kickoff,
                        'market' => BetMarket::Result,
                        'selection' => $row['selection'],
                        'line' => null,
                        'odd' => $row['odd'],
                        'bookmaker_id' => $prematch->bookmakerId,
                        'bookmaker_name' => $prematch->bookmakerName,
                        'odds_origin' => $prematch->origin,
                        'odds_updated_at' => $prematch->updatedAt,
                        'status' => BetStatus::Pending,
                        'result' => null,
                    ]);
                }

                return $ticket->load('selections');
            });
        } catch (UniqueConstraintViolationException) {
            return $this->existing($user, $idempotencyKey, $hash)
                ?? throw new ConflictHttpException('A chave de idempotência já foi usada em outro bilhete.');
        }

        $this->syncAchievements((int) $user->id);

        return $ticket;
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
     * @param  list<array<string, mixed>>  $selections
     * @return list<array{index: int, fixture: FixtureQuote, selection: string, client_odd: string, odd: string, prematch: PrematchQuote}>
     */
    private function price(array $selections): array
    {
        $seen = [];
        $prepared = [];

        foreach ($selections as $index => $selection) {
            $fixtureId = (int) $selection['fixture_id'];
            $field = "selections.$index.fixture_id";

            if (isset($seen[$fixtureId])) {
                throw ValidationException::withMessages([
                    $field => 'O bilhete só pode ter uma seleção por partida.',
                ]);
            }
            $seen[$fixtureId] = true;

            if (($selection['line'] ?? null) !== null) {
                throw ValidationException::withMessages([
                    "selections.$index.line" => 'Este mercado não usa linha.',
                ]);
            }

            $prepared[] = [
                'index' => $index,
                'fixture' => $this->bettable($index, $fixtureId),
                'selection' => (string) $selection['selection'],
                'client_odd' => $this->clientOdd($index, $selection['odd'] ?? null),
            ];
        }

        $priced = [];

        foreach ($prepared as $row) {
            $row['prematch'] = $this->serverQuote($row['index'], $row['fixture']->id, true);
            $priced[] = $row;
        }

        return $this->guardQuotes($priced);
    }

    /**
     * @param  list<array{index: int, fixture: FixtureQuote, selection: string, client_odd: string, prematch: PrematchQuote}>  $priced
     * @return list<array{index: int, fixture: FixtureQuote, selection: string, client_odd: string, odd: string, prematch: PrematchQuote}>
     */
    private function confirm(array $priced): array
    {
        $confirmed = [];

        foreach ($priced as $row) {
            $reason = OpenFixture::refusal($row['fixture']);

            if ($reason !== null) {
                throw ValidationException::withMessages([
                    "selections.{$row['index']}.fixture_id" => $reason,
                ]);
            }

            $row['prematch'] = $this->serverQuote($row['index'], $row['fixture']->id, false);
            $confirmed[] = $row;
        }

        return $this->guardQuotes($confirmed);
    }

    /**
     * @param  list<array{index: int, fixture: FixtureQuote, selection: string, client_odd: string, prematch: PrematchQuote}>  $rows
     * @return list<array{index: int, fixture: FixtureQuote, selection: string, client_odd: string, odd: string, prematch: PrematchQuote}>
     */
    private function guardQuotes(array $rows): array
    {
        foreach ($rows as $row) {
            if (! is_string($row['prematch']->odd($row['selection']))) {
                throw ValidationException::withMessages([
                    "selections.{$row['index']}.fixture_id" => 'O mercado não está disponível para apostas.',
                ]);
            }
        }

        $changed = false;
        $offers = [];

        foreach ($rows as $index => $row) {
            $serverOdd = $row['prematch']->odd($row['selection']);
            $offers[] = $row['prematch']->offer($row['selection']);
            $rows[$index]['odd'] = $serverOdd;

            if (! hash_equals($row['client_odd'], (string) $serverOdd)) {
                $changed = true;
            }
        }

        if ($changed) {
            throw new OddsChangedException($offers);
        }

        return $rows;
    }

    private function serverQuote(int $index, int $fixtureId, bool $refresh): PrematchQuote
    {
        $quote = $this->odds->quote($fixtureId, $refresh);

        if ($quote === null || ! $quote->isCurrent()) {
            throw ValidationException::withMessages([
                "selections.$index.fixture_id" => 'O mercado não está disponível para apostas.',
            ]);
        }

        return $quote;
    }

    private function clientOdd(int $index, mixed $odd): string
    {
        if (! is_string($odd) || preg_match('/^\d+\.\d{2}$/', $odd) !== 1) {
            throw ValidationException::withMessages([
                "selections.$index.odd" => 'A odd informada é inválida.',
            ]);
        }

        return $odd;
    }

    private function bettable(int $index, int $fixtureId): FixtureQuote
    {
        $quote = $this->fixtures->find($fixtureId);
        $reason = OpenFixture::refusal($quote);

        if ($reason !== null || $quote === null) {
            throw ValidationException::withMessages([
                "selections.$index.fixture_id" => $reason ?? 'A partida não está disponível para apostas.',
            ]);
        }

        return $quote;
    }

    private function stake(mixed $stake): string
    {
        try {
            $normalized = Credits::parse($stake);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'stake' => $exception->getMessage(),
            ]);
        }

        if (Credits::compare($normalized, '0.00') <= 0) {
            throw ValidationException::withMessages([
                'stake' => 'O valor precisa ser maior que zero.',
            ]);
        }

        if (Credits::compare($normalized, '1000000.00') > 0) {
            throw ValidationException::withMessages([
                'stake' => 'O valor máximo é 1000000.00.',
            ]);
        }

        return $normalized;
    }

    private function idempotencyKey(?string $key): string
    {
        if ($key === null || trim($key) === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Informe a chave de idempotência.',
            ]);
        }

        $key = trim($key);
        if (! preg_match('/^[A-Za-z0-9._:-]{1,80}$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'A chave de idempotência é inválida.',
            ]);
        }

        return $key;
    }

    private function claim(User $user, string $key, string $hash): void
    {
        $existing = TicketIdempotency::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing !== null) {
            if (! hash_equals($existing->request_hash, $hash)) {
                throw new ConflictHttpException('A chave de idempotência já foi usada em outro bilhete.');
            }

            return;
        }

        try {
            TicketIdempotency::query()->create([
                'user_id' => $user->id,
                'idempotency_key' => $key,
                'request_hash' => $hash,
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->claim($user, $key, $hash);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $selections
     */
    private function hash(string $stake, array $selections): string
    {
        $payload = [
            'stake' => $stake,
            'selections' => array_map(fn (array $selection): array => [
                'fixture_id' => (int) $selection['fixture_id'],
                'market' => (string) $selection['market'],
                'selection' => (string) $selection['selection'],
                'odd' => is_string($selection['odd'] ?? null) ? $selection['odd'] : '',
            ], $selections),
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function existing(User $user, string $key, string $hash): ?Ticket
    {
        $ticket = Ticket::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $key)
            ->first();

        if ($ticket === null) {
            return null;
        }

        if (! hash_equals($ticket->request_hash, $hash)) {
            throw new ConflictHttpException('A chave de idempotência já foi usada em outro bilhete.');
        }

        return $ticket->load('selections');
    }
}
