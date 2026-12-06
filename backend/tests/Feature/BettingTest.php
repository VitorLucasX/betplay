<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\TicketSelection;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\ApiFootballException;
use App\Services\Betting\Credits;
use App\Services\Betting\FixtureLookup;
use App\Services\Betting\FixtureQuote;
use App\Services\Betting\PlaceTicket;
use App\Services\Betting\PrematchQuote;
use App\Services\Betting\SelectionOdds;
use App\Services\Betting\WalletLedger;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\ArrayFixtureLookup;
use Tests\Support\FixedSelectionOdds;
use Tests\TestCase;

class BettingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $idempotencySequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->useFixtures([
            $this->quote(1557496),
            $this->quote(1575239, home: 'Bayern München', away: 'SC Paderborn 07', competition: 'Bundesliga', competitionId: 78),
        ]);
        $this->app->instance(SelectionOdds::class, new FixedSelectionOdds([
            1557496 => ['home' => '1.22', 'draw' => '5.80', 'away' => '9.40'],
            1575239 => ['home' => '2.25', 'draw' => '3.40', 'away' => '2.80'],
        ]));
    }

    public function test_new_user_receives_a_wallet_with_the_initial_credit(): void
    {
        $this->assertBalance('2500.00');
        $this->assertSame(1, $this->user->wallet->entries()->count());
        $this->assertSame(WalletEntryType::OpeningCredit, $this->user->wallet->entries()->firstOrFail()->type);

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
        ])->postJson('/api/register', [
            'username' => 'caixa',
            'email' => 'caixa@example.com',
            'password' => 'senha-segura',
            'password_confirmation' => 'senha-segura',
            'state' => 'SP',
        ])->assertCreated();

        $registered = User::query()->where('username', 'caixa')->firstOrFail();
        $this->assertBalance('2500.00', $registered);
        $this->assertSame(WalletEntryType::OpeningCredit, $registered->wallet->entries()->firstOrFail()->type);

        $this->actingAs($registered);
        $this->getJson('/api/wallet')->assertOk()->assertJsonPath('balance', '2500.00');
    }

    public function test_simple_ticket_debits_the_stake_and_stores_the_server_snapshot(): void
    {
        $this->act();

        $response = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home', 'odd' => '1.22'],
        ], '10.00', ['total_odd' => '50.00', 'potential_return' => '500.00']));

        $response->assertCreated()
            ->assertJsonPath('stake', '10.00')
            ->assertJsonPath('total_odd', '1.22')
            ->assertJsonPath('potential_return', '12.20')
            ->assertJsonPath('status', 'pendente')
            ->assertJsonPath('settled_at', null)
            ->assertJsonPath('cancelled_at', null)
            ->assertJsonPath('selections.0.fixture_id', 1557496)
            ->assertJsonPath('selections.0.competition.name', 'Premier League')
            ->assertJsonPath('selections.0.home_team', 'Tottenham')
            ->assertJsonPath('selections.0.away_team', 'Fulham')
            ->assertJsonPath('selections.0.market', 'result')
            ->assertJsonPath('selections.0.selection', 'home')
            ->assertJsonPath('selections.0.line', null)
            ->assertJsonPath('selections.0.odd', '1.22')
            ->assertJsonPath('selections.0.bookmaker_name', 'Casa de teste')
            ->assertJsonPath('selections.0.odds_origin', 'prematch')
            ->assertJsonPath('selections.0.status', 'pendente')
            ->assertJsonPath('selections.0.result', null);

        $this->assertBalance('2490.00');
        $this->getJson('/api/wallet')->assertJsonPath('balance', '2490.00');
        $this->getJson('/api/wallet/entries')
            ->assertJsonPath('data.0.type', 'debito_aposta')
            ->assertJsonPath('data.0.amount', '10.00')
            ->assertJsonPath('data.0.balance_after', '2490.00')
            ->assertJsonPath('data.0.ticket_id', $response->json('id'))
            ->assertJsonPath('data.1.type', 'credito_inicial')
            ->assertJsonPath('data.1.amount', '2500.00')
            ->assertJsonPath('data.1.balance_after', '2500.00');
        $this->getJson('/api/tickets')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $response->json('id'));
        $this->getJson('/api/tickets/'.$response->json('id'))->assertOk()->assertJsonPath('potential_return', '12.20');
    }

    public function test_a_manipulated_odd_is_rejected_without_a_debit(): void
    {
        $this->act();

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home', 'odd' => '99.00'],
        ]))->assertConflict()
            ->assertJsonPath('message', 'A cotação mudou. Atualize o cupom antes de confirmar.')
            ->assertJsonPath('odds.0.fixture_id', 1557496)
            ->assertJsonPath('odds.0.selection', 'home')
            ->assertJsonPath('odds.0.odd', '1.22');

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_multiple_ticket_multiplies_the_selection_odds(): void
    {
        $this->act();

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'home'],
        ]))->assertCreated()
            ->assertJsonPath('stake', '10.00')
            ->assertJsonPath('total_odd', '2.75')
            ->assertJsonPath('potential_return', '27.50')
            ->assertJsonCount(2, 'selections')
            ->assertJsonPath('selections.1.odd', '2.25')
            ->assertJsonPath('selections.1.home_team', 'Bayern München');

        $this->assertBalance('2490.00');
        $this->assertSame(1, WalletEntry::query()->where('type', WalletEntryType::StakeDebit)->count());
    }

    public function test_second_bet_cannot_spend_the_same_balance(): void
    {
        $this->act();
        $body = $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ], '2000.00');

        $this->postJson('/api/tickets', $body)->assertCreated();
        $this->postJson('/api/tickets', $body)->assertUnprocessable()->assertJsonValidationErrors(['stake']);

        $this->assertBalance('500.00');
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_insufficient_balance_does_not_create_a_ticket(): void
    {
        $this->act();

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ], '3000.00'))->assertUnprocessable()->assertJsonValidationErrors(['stake']);

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_started_match_is_rejected(): void
    {
        $this->act();
        $this->useFixtures([
            $this->quote(1557496, 'live'),
        ]);

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['selections.0.fixture_id']);

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_finished_and_cancelled_matches_are_rejected(): void
    {
        $this->act();
        $this->useFixtures([
            $this->quote(1557496, 'finished'),
            $this->quote(1575239, 'cancelled'),
        ]);

        $finished = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable();
        $this->assertSame('A partida já foi encerrada.', $finished->json('errors')['selections.0.fixture_id'][0]);

        $cancelled = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable();
        $this->assertSame('A partida foi cancelada.', $cancelled->json('errors')['selections.0.fixture_id'][0]);

        $this->useFixtures([]);
        $missing = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable();
        $this->assertSame('A partida não está disponível para apostas.', $missing->json('errors')['selections.0.fixture_id'][0]);

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_match_that_starts_before_the_scheduled_kickoff_is_rejected(): void
    {
        $this->act();
        $this->useFixtures([
            $this->quote(1557496, 'live', kickoff: CarbonImmutable::now()->addHour()),
        ]);

        $response = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable();

        $this->assertSame('A partida já começou.', $response->json('errors')['selections.0.fixture_id'][0]);
        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_live_match_is_rejected_while_the_scheduled_kickoff_is_still_ahead(): void
    {
        $this->act();
        $this->useFixtures([
            $this->quote(1557496, 'live', kickoff: CarbonImmutable::now()->addHours(2)),
        ]);

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['selections.0.fixture_id']);

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_postponed_and_suspended_matches_are_rejected(): void
    {
        $this->act();
        $this->useFixtures([
            $this->quote(1557496, 'postponed'),
            $this->quote(1575239, 'suspended'),
        ]);

        $postponed = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable();
        $this->assertSame('A partida foi adiada.', $postponed->json('errors')['selections.0.fixture_id'][0]);

        $suspended = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable();
        $this->assertSame('A partida está suspensa.', $suspended->json('errors')['selections.0.fixture_id'][0]);

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_an_api_failure_does_not_debit_the_stake(): void
    {
        $this->act();
        $this->currentFixtures()->throwOnFind(new ApiFootballException('Não foi possível consultar a API-Football.', 502));

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertStatus(502);

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_return_above_the_column_limit_is_a_validation_error(): void
    {
        $this->act();
        $this->app->instance(SelectionOdds::class, new class implements SelectionOdds
        {
            public function quote(int $fixtureId, bool $refresh = false): ?PrematchQuote
            {
                return new PrematchQuote(
                    fixtureId: $fixtureId,
                    home: '1000.00',
                    draw: '1000.00',
                    away: '1000.00',
                    bookmakerId: 1,
                    bookmakerName: 'Casa de teste',
                    market: 'Match Winner',
                    updatedAt: CarbonImmutable::now(),
                );
            }
        });

        $response = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'home'],
        ], '1000000.00'))->assertUnprocessable();

        $this->assertSame('O retorno potencial excede o limite permitido.', $response->json('errors')['stake'][0]);
        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_ticket_accepts_one_selection_per_match_and_no_line_on_the_result_market(): void
    {
        $this->act();

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'away'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['selections.1.fixture_id']);

        $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home', 'line' => '2.50'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['selections.0.line']);

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_cancel_before_kickoff_refunds_the_whole_ticket_once(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'away'],
        ]))->assertCreated();

        $cancelled = $this->postJson('/api/tickets/'.$created->json('id').'/cancel');

        $cancelled->assertOk()
            ->assertJsonPath('status', 'cancelado')
            ->assertJsonPath('selections.0.status', 'cancelado')
            ->assertJsonPath('selections.1.status', 'cancelado');
        $this->assertNotNull($cancelled->json('cancelled_at'));
        $this->assertBalance('2500.00');
        $this->assertSame(1, WalletEntry::query()->where('type', WalletEntryType::CancelRefund)->count());
        $this->getJson('/api/wallet/entries')
            ->assertJsonPath('data.0.type', 'devolucao_cancelamento')
            ->assertJsonPath('data.0.amount', '10.00')
            ->assertJsonPath('data.0.balance_after', '2500.00');

        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ticket']);
        $this->assertBalance('2500.00');
        $this->assertSame(1, WalletEntry::query()->where('type', WalletEntryType::CancelRefund)->count());
    }

    public function test_cancel_after_kickoff_keeps_the_debit(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertCreated();

        $kickoff = CarbonImmutable::parse(
            Ticket::query()->firstOrFail()->selections()->firstOrFail()->kickoff,
        );
        $this->travelTo($kickoff);
        $this->useFixtures([
            $this->quote(1557496, 'scheduled', kickoff: $kickoff),
        ]);

        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ticket']);

        $this->assertBalance('2490.00');
        $this->assertSame(BetStatus::Pending, Ticket::query()->firstOrFail()->status);
        $this->assertSame(0, WalletEntry::query()->where('type', WalletEntryType::CancelRefund)->count());
    }

    public function test_a_multiple_cannot_be_cancelled_after_one_match_starts(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'away'],
        ]))->assertCreated();

        $this->useFixtures([
            $this->quote(1557496, 'live', kickoff: CarbonImmutable::now()->addHours(2)),
            $this->quote(1575239, 'scheduled', kickoff: CarbonImmutable::now()->addHours(4)),
        ]);

        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ticket']);

        $this->assertBalance('2490.00');
        $this->assertSame(BetStatus::Pending, Ticket::query()->findOrFail($created->json('id'))->status);
        $this->assertSame(0, WalletEntry::query()->where('type', WalletEntryType::CancelRefund)->count());
    }

    public function test_a_postponed_match_can_still_be_cancelled_after_the_saved_kickoff(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'away'],
        ]))->assertCreated();

        $this->useFixtures([
            $this->quote(1557496, 'postponed', kickoff: CarbonImmutable::now()->subHour()),
            $this->quote(1575239, 'scheduled', kickoff: CarbonImmutable::now()->addHours(4)),
        ]);

        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')->assertOk();

        $this->assertBalance('2500.00');
        $this->assertSame(BetStatus::Cancelled, Ticket::query()->findOrFail($created->json('id'))->status);
        $this->assertSame(1, WalletEntry::query()->where('type', WalletEntryType::CancelRefund)->count());
    }

    public function test_a_cancelled_or_suspended_match_blocks_the_refund(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'away'],
        ]))->assertCreated();

        $this->useFixtures([
            $this->quote(1557496, 'cancelled', kickoff: CarbonImmutable::now()->addHours(2)),
            $this->quote(1575239, 'scheduled', kickoff: CarbonImmutable::now()->addHours(4)),
        ]);

        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')
            ->assertUnprocessable()
            ->assertJsonPath('errors.ticket.0', 'A partida foi cancelada.');

        $this->useFixtures([
            $this->quote(1557496, 'suspended', kickoff: CarbonImmutable::now()->addHours(2)),
            $this->quote(1575239, 'scheduled', kickoff: CarbonImmutable::now()->addHours(4)),
        ]);

        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')
            ->assertUnprocessable()
            ->assertJsonPath('errors.ticket.0', 'Não foi possível confirmar a situação da partida.');

        $this->assertBalance('2490.00');
        $this->assertSame(BetStatus::Pending, Ticket::query()->findOrFail($created->json('id'))->status);
        $this->assertSame(0, WalletEntry::query()->where('type', WalletEntryType::CancelRefund)->count());
    }

    public function test_cancel_is_refused_when_the_api_cannot_confirm_the_matches(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
            ['fixture_id' => 1575239, 'market' => 'result', 'selection' => 'away'],
        ]))->assertCreated();

        $this->currentFixtures()->throwOnFind(new ApiFootballException('Não foi possível consultar a API-Football.', 502));

        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')->assertStatus(502);

        $this->assertBalance('2490.00');
        $this->assertSame(BetStatus::Pending, Ticket::query()->findOrFail($created->json('id'))->status);
        $this->assertSame(0, WalletEntry::query()->where('type', WalletEntryType::CancelRefund)->count());
    }

    public function test_user_cannot_view_or_cancel_another_users_ticket(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertCreated();

        $other = User::factory()->create();
        $this->actingAs($other);

        $this->getJson('/api/tickets/'.$created->json('id'))->assertNotFound();
        $this->postJson('/api/tickets/'.$created->json('id').'/cancel')->assertNotFound();
        $this->getJson('/api/tickets')->assertOk()->assertJsonCount(0, 'data');

        $this->assertSame(BetStatus::Pending, Ticket::query()->findOrFail($created->json('id'))->status);
        $this->assertBalance('2490.00');
        $this->assertBalance('2500.00', $other);
    }

    public function test_replaying_an_idempotency_key_does_not_debit_twice(): void
    {
        $this->act();
        $body = $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]);

        $first = $this->withHeader('Idempotency-Key', 'bet-1')->postJson('/api/tickets', $body)->assertCreated();
        $second = $this->withHeader('Idempotency-Key', 'bet-1')->postJson('/api/tickets', $body)->assertOk();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertBalance('2490.00');
        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame(1, WalletEntry::query()->where('type', WalletEntryType::StakeDebit)->count());

        $body['selections'][0]['selection'] = 'away';
        $this->withHeader('Idempotency-Key', 'bet-1')->postJson('/api/tickets', $body)->assertConflict();
        $body['selections'][0]['selection'] = 'home';
        $body['selections'][0]['odd'] = '9.99';
        $body['stake'] = '11.00';
        $this->withHeader('Idempotency-Key', 'bet-1')->postJson('/api/tickets', $body)->assertConflict();
        $this->assertBalance('2490.00');
        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame(1, WalletEntry::query()->where('type', WalletEntryType::StakeDebit)->count());
    }

    public function test_a_ticket_requires_an_idempotency_key(): void
    {
        $this->act();

        parent::postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['idempotency_key']);

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_a_blank_or_invalid_idempotency_key_is_rejected(): void
    {
        $this->act();
        $body = $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]);

        foreach (['   ', 'chave invalida', str_repeat('a', 81)] as $key) {
            $this->withHeader('Idempotency-Key', $key)
                ->postJson('/api/tickets', $body)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['idempotency_key']);
        }

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_different_users_can_use_the_same_idempotency_key(): void
    {
        $this->act();
        $body = $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]);

        $first = $this->withHeader('Idempotency-Key', 'shared-key')->postJson('/api/tickets', $body)->assertCreated();

        $other = User::factory()->create();
        $this->actingAs($other);
        $second = $this->withHeader('Idempotency-Key', 'shared-key')->postJson('/api/tickets', $body)->assertCreated();

        $this->assertNotSame($first->json('id'), $second->json('id'));
        $this->assertBalance('2490.00');
        $this->assertBalance('2490.00', $other);
        $this->assertSame(2, Ticket::query()->count());
        $this->assertSame(2, WalletEntry::query()->where('type', WalletEntryType::StakeDebit)->count());
    }

    public function test_ledger_rejects_duplicate_debit_and_duplicate_win_credit(): void
    {
        $this->act();
        $created = $this->postJson('/api/tickets', $this->slip([
            ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home'],
        ]))->assertCreated();
        $ticket = Ticket::query()->findOrFail($created->json('id'));
        $ledger = app(WalletLedger::class);
        $wallet = $this->user->wallet()->firstOrFail();

        try {
            $ledger->apply($wallet, WalletEntryType::StakeDebit, '10.00', $ticket, 'ticket:'.$ticket->id.':stake');
            $this->fail('O segundo débito deveria falhar.');
        } catch (UniqueConstraintViolationException) {
            // A chave do lançamento impede debitar a mesma aposta duas vezes.
        }

        $this->assertBalance('2490.00');

        $ledger->apply($wallet, WalletEntryType::WinCredit, '12.20', $ticket, 'ticket:'.$ticket->id.':win');
        try {
            $ledger->apply($wallet, WalletEntryType::WinCredit, '12.20', $ticket, 'ticket:'.$ticket->id.':win');
            $this->fail('O segundo crédito deveria falhar.');
        } catch (UniqueConstraintViolationException) {
            // A mesma chave não credita o prêmio outra vez.
        }

        $this->assertBalance('2502.20');
        $this->assertSame(1, WalletEntry::query()->where('idempotency_key', 'ticket:'.$ticket->id.':win')->count());
        $this->assertSame(1, WalletEntry::query()->where('idempotency_key', 'ticket:'.$ticket->id.':stake')->count());
    }

    public function test_failure_while_saving_selections_rolls_back_the_debit(): void
    {
        $this->act();
        TicketSelection::creating(function (): void {
            throw new RuntimeException('falha');
        });

        try {
            app(PlaceTicket::class)->place($this->user, '10.00', [
                ['fixture_id' => 1557496, 'market' => 'result', 'selection' => 'home', 'odd' => '1.22'],
            ], 'rollback-1');
            $this->fail('A falha deveria desfazer o bilhete.');
        } catch (RuntimeException $exception) {
            $this->assertSame('falha', $exception->getMessage());
        } finally {
            TicketSelection::flushEventListeners();
            TicketSelection::clearBootedModels();
        }

        $this->assertBalance('2500.00');
        $this->assertSame(0, Ticket::query()->count());
        $this->assertSame(1, WalletEntry::query()->count());
    }

    public function test_guests_cannot_use_the_wallet_or_tickets(): void
    {
        $this->getJson('/api/wallet')->assertUnauthorized();
        $this->getJson('/api/wallet/entries')->assertUnauthorized();
        $this->getJson('/api/tickets')->assertUnauthorized();
        $this->postJson('/api/tickets', [])->assertUnauthorized();
        $this->getJson('/api/tickets/1')->assertUnauthorized();
        $this->postJson('/api/tickets/1/cancel')->assertUnauthorized();
    }

    public function test_parallel_wallet_locks_are_not_claimed_from_sqlite_or_the_development_database(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $dedicated = getenv('BETPLAY_CONCURRENCY_DSN');

        if ($connection !== 'pgsql' || $database === '' || $database === 'betplay' || ! is_string($dedicated) || $dedicated === '' || str_contains($dedicated, 'dbname=betplay')) {
            $this->markTestSkipped('FOR UPDATE com duas conexões fica para um PostgreSQL dedicado. O SQLite e o banco de desenvolvimento não entram nesta prova.');
        }
    }

    private function act(): void
    {
        $this->actingAs($this->user);
    }

    public function postJson($uri, array $data = [], array $headers = [], $options = 0)
    {
        if ($uri === '/api/tickets' && $this->idempotencyHeader($headers) === null) {
            $headers['Idempotency-Key'] = 'test-'.$this->user->id.'-'.(++$this->idempotencySequence);
        }

        return parent::postJson($uri, $data, $headers, $options);
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private function idempotencyHeader(array $headers): ?string
    {
        foreach ([$headers, $this->defaultHeaders] as $source) {
            foreach ($source as $name => $value) {
                if (strcasecmp((string) $name, 'Idempotency-Key') === 0) {
                    return is_string($value) ? $value : '';
                }
            }
        }

        return null;
    }

    /**
     * @param  list<FixtureQuote>  $quotes
     */
    private function useFixtures(array $quotes): void
    {
        $indexed = [];
        foreach ($quotes as $quote) {
            $indexed[$quote->id] = $quote;
        }

        if ($this->app->resolved(FixtureLookup::class)) {
            $current = $this->app->make(FixtureLookup::class);

            if ($current instanceof ArrayFixtureLookup) {
                $current->replace($indexed);

                return;
            }
        }

        $this->app->instance(FixtureLookup::class, new ArrayFixtureLookup($indexed));
    }

    private function currentFixtures(): ArrayFixtureLookup
    {
        $lookup = $this->app->make(FixtureLookup::class);
        $this->assertInstanceOf(ArrayFixtureLookup::class, $lookup);

        return $lookup;
    }

    private function quote(
        int $id,
        string $status = 'scheduled',
        string $home = 'Tottenham',
        string $away = 'Fulham',
        string $competition = 'Premier League',
        int $competitionId = 39,
        ?CarbonImmutable $kickoff = null,
    ): FixtureQuote {
        return new FixtureQuote(
            id: $id,
            status: $status,
            kickoff: $kickoff ?? CarbonImmutable::now()->addHours(3),
            competitionId: $competitionId,
            competitionName: $competition,
            homeTeam: $home,
            awayTeam: $away,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $selections
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function slip(array $selections, string $stake = '10.00', array $extra = []): array
    {
        $odds = app(SelectionOdds::class);

        foreach ($selections as $index => $selection) {
            if (isset($selection['odd']) && $selection['odd'] !== '') {
                continue;
            }

            $quote = $odds->quote((int) ($selection['fixture_id'] ?? 0));
            $odd = $quote?->odd((string) ($selection['selection'] ?? ''));

            if (is_string($odd)) {
                $selections[$index]['odd'] = $odd;
            }
        }

        return ['stake' => $stake, 'selections' => $selections, ...$extra];
    }

    private function assertBalance(string $expected, ?User $user = null): void
    {
        $user ??= $this->user;
        $balance = Credits::canonical($user->wallet()->firstOrFail()->balance);

        $this->assertSame($expected, $balance);
    }
}
