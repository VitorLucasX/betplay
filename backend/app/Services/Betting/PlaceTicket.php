<?php

namespace App\Services\Betting;

use App\Enums\BetMarket;
use App\Enums\BetStatus;
use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PlaceTicket
{
    public function __construct(
        private readonly FixtureLookup $fixtures,
        private readonly SelectionOdds $odds,
        private readonly OpenWallet $wallets,
        private readonly WalletLedger $ledger,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $selections
     */
    public function place(User $user, mixed $stake, array $selections, ?string $idempotencyKey): Ticket
    {
        $idempotencyKey = $this->idempotencyKey($idempotencyKey);
        $normalizedStake = $this->stake($stake);
        $hash = $this->hash($normalizedStake, $selections);

        if ($idempotencyKey !== null) {
            $existing = $this->existing($user, $idempotencyKey, $hash);
            if ($existing) {
                return $existing;
            }
        }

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
            return DB::transaction(function () use ($user, $normalizedStake, $priced, $totalOdd, $potentialReturn, $idempotencyKey, $hash): Ticket {
                if ($idempotencyKey !== null) {
                    $existing = $this->existing($user, $idempotencyKey, $hash);
                    if ($existing) {
                        return $existing;
                    }
                }

                foreach ($priced as $index => $row) {
                    $reason = OpenFixture::refusal($row['quote']);
                    if ($reason !== null) {
                        throw ValidationException::withMessages([
                            "selections.$index.fixture_id" => $reason,
                        ]);
                    }
                }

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
                    $quote = $row['quote'];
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
                        'status' => BetStatus::Pending,
                        'result' => null,
                    ]);
                }

                return $ticket->load('selections');
            });
        } catch (UniqueConstraintViolationException) {
            if ($idempotencyKey === null) {
                throw ValidationException::withMessages([
                    'stake' => 'Não foi possível registrar o bilhete.',
                ]);
            }

            return $this->existing($user, $idempotencyKey, $hash)
                ?? throw new ConflictHttpException('A chave de idempotência já foi usada em outro bilhete.');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $selections
     * @return list<array{quote: FixtureQuote, selection: string, odd: string}>
     */
    private function price(array $selections): array
    {
        $seen = [];
        $priced = [];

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

            $priced[] = [
                'quote' => $this->bettable($index, $fixtureId),
                'selection' => (string) $selection['selection'],
                'odd' => $this->odds->price($fixtureId, (string) $selection['selection']),
            ];
        }

        return $priced;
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

    private function idempotencyKey(?string $key): ?string
    {
        if ($key === null || trim($key) === '') {
            return null;
        }

        $key = trim($key);
        if (! preg_match('/^[A-Za-z0-9._:-]{1,80}$/', $key)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'A chave de idempotência é inválida.',
            ]);
        }

        return $key;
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
