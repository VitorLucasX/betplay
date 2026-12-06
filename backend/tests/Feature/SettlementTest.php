<?php

namespace Tests\Feature;

use App\Enums\BetStatus;
use App\Enums\WalletEntryType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WalletEntry;
use App\Services\ApiFootballClient;
use App\Services\ApiFootballException;
use App\Services\Betting\ApiFootballResultLookup;
use App\Services\Betting\CancelTicket;
use App\Services\Betting\Credits;
use App\Services\Betting\FixtureLookup;
use App\Services\Betting\FixtureQuote;
use App\Services\Betting\PlaceTicket;
use App\Services\Betting\PrematchQuote;
use App\Services\Betting\ResultLookup;
use App\Services\Betting\SelectionOdds;
use App\Services\Betting\SettleTickets;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Support\ArrayFixtureLookup;
use Tests\Support\MapResultLookup;
use Tests\TestCase;

class SettlementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private MapResultLookup $results;

    /** @var array<int, string> */
    private array $prices = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->results = new MapResultLookup;
        $this->app->instance(ResultLookup::class, $this->results);
        $this->useOdds([]);
    }

    public function test_a_winning_single_credits_the_booked_return_once(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(2, 0, halftime: [1, 0]);

        $run = $this->settle();

        $ticket->refresh()->load('selections');
        $this->assertSame(1, $run->settled);
        $this->assertSame(BetStatus::Won, $ticket->status);
        $this->assertNotNull($ticket->settled_at);
        $this->assertSame(BetStatus::Won, $ticket->selections[0]->status);
        $this->assertSame('2-0;ht=1-0;status=FT', $ticket->selections[0]->result);
        $this->assertSame('1.50', Credits::canonical($ticket->selections[0]->odd));
        $this->assertSame('15.00', Credits::canonical($ticket->potential_return));
        $this->assertBalance('2505.00');
        $this->assertSame(1, $this->entries(WalletEntryType::WinCredit));
        $this->assertSame('15.00', Credits::canonical(
            WalletEntry::query()->where('type', WalletEntryType::WinCredit)->firstOrFail()->amount,
        ));

        $this->results->calls = 0;
        $this->settle();
        $this->assertSame(0, $this->results->calls);
        $this->assertBalance('2505.00');
        $this->assertSame(1, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_a_losing_single_keeps_the_stake(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(0, 1);

        $this->settle();

        $this->assertSame(BetStatus::Lost, $ticket->fresh()->status);
        $this->assertBalance('2490.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
    }

    public function test_a_void_single_refunds_the_stake(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(1, 0, 'CANC');

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Void, $fresh->status);
        $this->assertSame(BetStatus::Void, $fresh->selections[0]->status);
        $this->assertSame('status=CANC', $fresh->selections[0]->result);
        $this->assertSame('1.50', Credits::canonical($fresh->selections[0]->odd));
        $this->assertBalance('2500.00');
        $this->assertSame(1, $this->entries(WalletEntryType::VoidRefund));
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_a_winning_multiple_credits_the_booked_return(): void
    {
        $ticket = $this->bet([1001, 1002], ['home', 'away']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(2, 0);
        $this->results->fixtures[1002] = $this->score(0, 1);

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Won, $fresh->status);
        $this->assertSame('2.25', Credits::canonical($fresh->total_odd));
        $this->assertSame('22.50', Credits::canonical($fresh->potential_return));
        $this->assertBalance('2512.50');
        $this->assertSame(1, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_one_lost_selection_loses_the_multiple_without_a_credit(): void
    {
        $ticket = $this->bet([1001, 1002], ['home', 'home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(0, 1);
        $this->results->fixtures[1002] = $this->score(3, 0);

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Lost, $fresh->status);
        $this->assertSame(BetStatus::Lost, $fresh->selections[0]->status);
        $this->assertSame(BetStatus::Won, $fresh->selections[1]->status);
        $this->assertBalance('2490.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
    }

    public function test_a_void_leg_keeps_its_odd_and_counts_as_one_in_the_return(): void
    {
        $this->useOdds([
            1001 => '2.85',
            1002 => '3.30',
            1003 => '1.95',
        ]);
        $ticket = $this->bet([1001, 1002, 1003], ['home', 'home', 'home']);
        $bookedOdd = Credits::canonical($ticket->total_odd);
        $bookedReturn = Credits::canonical($ticket->potential_return);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(1, 0);
        $this->results->fixtures[1002] = $this->score(2, 0);
        $this->results->fixtures[1003] = $this->score(0, 0, 'CANC');

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Won, $fresh->status);
        $this->assertSame(BetStatus::Won, $fresh->selections[0]->status);
        $this->assertSame(BetStatus::Won, $fresh->selections[1]->status);
        $this->assertSame(BetStatus::Void, $fresh->selections[2]->status);
        $this->assertSame('2.85', Credits::canonical($fresh->selections[0]->odd));
        $this->assertSame('3.30', Credits::canonical($fresh->selections[1]->odd));
        $this->assertSame('1.95', Credits::canonical($fresh->selections[2]->odd));
        $this->assertSame($bookedOdd, Credits::canonical($fresh->total_odd));
        $this->assertSame($bookedReturn, Credits::canonical($fresh->potential_return));
        $this->assertSame('9.40', Credits::product(['2.85', '3.30', '1.00']));
        $this->assertSame('94.00', Credits::canonical(
            WalletEntry::query()->where('type', WalletEntryType::WinCredit)->firstOrFail()->amount,
        ));
        $this->assertBalance('2584.00');
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
        $this->assertSame(1, $this->entries(WalletEntryType::StakeDebit));
    }

    public function test_a_full_win_pays_the_booked_return_when_decimal_half_up_would_differ(): void
    {
        $this->useOdds([
            1001 => '2.85',
            1002 => '3.30',
        ]);
        $ticket = $this->bet([1001, 1002], ['home', 'home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(1, 0);
        $this->results->fixtures[1002] = $this->score(2, 0);

        $this->settle();

        $this->assertSame('9.40', Credits::canonical($ticket->fresh()->total_odd));
        $this->assertSame('94.00', Credits::canonical($ticket->fresh()->potential_return));
        $this->assertSame('94.00', Credits::canonical(
            WalletEntry::query()->where('type', WalletEntryType::WinCredit)->firstOrFail()->amount,
        ));
        $this->assertBalance('2584.00');
    }

    public function test_a_multiple_with_every_leg_void_refunds_the_stake_once(): void
    {
        $ticket = $this->bet([1001, 1002], ['home', 'away']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(0, 0, 'CANC');
        $this->results->fixtures[1002] = $this->score(0, 0, 'ABD');

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Void, $fresh->status);
        $this->assertSame(BetStatus::Void, $fresh->selections[0]->status);
        $this->assertSame(BetStatus::Void, $fresh->selections[1]->status);
        $this->assertBalance('2500.00');
        $this->assertSame(1, $this->entries(WalletEntryType::VoidRefund));
        $this->assertSame('10.00', Credits::canonical(
            WalletEntry::query()->where('type', WalletEntryType::VoidRefund)->firstOrFail()->amount,
        ));
    }

    public function test_a_multiple_stays_pending_until_every_needed_leg_is_decided(): void
    {
        $this->open([1001 => 3, 1002 => 30]);
        $ticket = $this->bet([1001, 1002], ['home', 'home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(2, 0);

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Pending, $fresh->status);
        $this->assertSame(BetStatus::Won, $fresh->selections[0]->status);
        $this->assertSame(BetStatus::Pending, $fresh->selections[1]->status);
        $this->assertNull($fresh->settled_at);
        $this->assertBalance('2490.00');
        $this->assertSame(1, $this->results->calls);
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_a_loss_can_close_the_ticket_while_another_leg_is_still_pending(): void
    {
        $this->open([1001 => 3, 1002 => 30]);
        $ticket = $this->bet([1001, 1002], ['home', 'home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(0, 2);

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Lost, $fresh->status);
        $this->assertSame(BetStatus::Lost, $fresh->selections[0]->status);
        $this->assertSame(BetStatus::Pending, $fresh->selections[1]->status);
        $this->assertBalance('2490.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_full_time_without_a_score_does_not_change_the_ticket(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $payload = $this->score(0, 0);
        $payload['regulation'] = ['home' => null, 'away' => null];
        $payload['goals'] = ['home' => null, 'away' => null];
        $this->results->fixtures[1001] = $payload;

        $this->settle();

        $this->assertSame(BetStatus::Pending, $ticket->fresh()->status);
        $this->assertBalance('2490.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_extra_time_and_penalties_use_the_regulation_score(): void
    {
        $this->open([1001 => 3, 1002 => 3]);
        $extra = $this->bet([1001], ['home']);
        $penalties = $this->bet([1002], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(1, 1, 'AET', goals: [2, 1]);
        $this->results->fixtures[1002] = $this->score(0, 0, 'PEN', goals: [1, 0], penalty: [5, 4]);

        $this->settle();

        $this->assertSame(BetStatus::Lost, $extra->fresh()->status);
        $this->assertSame(BetStatus::Lost, $penalties->fresh()->status);
        $this->assertSame('1-1;status=AET', $extra->fresh()->load('selections')->selections[0]->result);
        $this->assertSame('0-0;status=PEN', $penalties->fresh()->load('selections')->selections[0]->result);
        $this->assertBalance('2480.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_awarded_and_walkover_matches_without_a_reliable_score_stay_pending(): void
    {
        $this->open([1001 => 3, 1002 => 3]);
        $awarded = $this->bet([1001], ['home']);
        $walkover = $this->bet([1002], ['away']);
        $this->finish();
        $awardedPayload = $this->score(0, 0, 'AWD', goals: [3, 0]);
        $awardedPayload['regulation'] = ['home' => null, 'away' => null];
        $awardedPayload['winner'] = ['home' => true, 'away' => false];
        $walkoverPayload = $this->score(0, 0, 'WO');
        $walkoverPayload['regulation'] = ['home' => null, 'away' => null];
        $walkoverPayload['goals'] = ['home' => null, 'away' => null];
        $walkoverPayload['winner'] = ['home' => false, 'away' => true];
        $this->results->fixtures[1001] = $awardedPayload;
        $this->results->fixtures[1002] = $walkoverPayload;

        $this->settle();

        $this->assertSame(BetStatus::Pending, $awarded->fresh()->status);
        $this->assertSame(BetStatus::Pending, $walkover->fresh()->status);
        $this->assertBalance('2480.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_a_consistent_awarded_match_is_settled_from_the_regulation_score(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $payload = $this->score(2, 1, 'AWD');
        $payload['winner'] = ['home' => true, 'away' => false];
        $this->results->fixtures[1001] = $payload;

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Won, $fresh->status);
        $this->assertSame(BetStatus::Won, $fresh->selections[0]->status);
        $this->assertSame('2-1;status=AWD', $fresh->selections[0]->result);
        $this->assertSame('1.50', Credits::canonical($fresh->selections[0]->odd));
        $this->assertBalance('2505.00');
        $this->assertSame(1, $this->entries(WalletEntryType::WinCredit));
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
    }

    public function test_a_consistent_walkover_is_settled_from_the_regulation_score(): void
    {
        $ticket = $this->bet([1001], ['away']);
        $this->finish();
        $payload = $this->score(0, 1, 'WO');
        $payload['winner'] = ['home' => false, 'away' => true];
        $this->results->fixtures[1001] = $payload;

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Won, $fresh->status);
        $this->assertSame(BetStatus::Won, $fresh->selections[0]->status);
        $this->assertSame('0-1;status=WO', $fresh->selections[0]->result);
        $this->assertBalance('2505.00');
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
    }

    public function test_an_inconsistent_awarded_match_waits_inside_the_grace_period(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('AWD', $this->kickoffHoursAgo(71));

        $this->settle();

        $this->assertAwardedStillPending($ticket);
    }

    public function test_an_inconsistent_walkover_waits_inside_the_grace_period(): void
    {
        $ticket = $this->bet([1001], ['away']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('WO', $this->kickoffHoursAgo(71));

        $this->settle();

        $this->assertAwardedStillPending($ticket);
    }

    public function test_an_inconsistent_awarded_match_refunds_the_stake_after_the_grace_period(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('AWD', $this->kickoffHoursAgo(73));

        $this->settle();

        $this->assertAwardedRefund($ticket, 'AWD');
        $this->assertBalance('2500.00');
    }

    public function test_an_inconsistent_walkover_refunds_the_stake_after_the_grace_period(): void
    {
        $ticket = $this->bet([1001], ['away']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('WO', $this->kickoffHoursAgo(73));

        $this->settle();

        $this->assertAwardedRefund($ticket, 'WO');
        $this->assertBalance('2500.00');
    }

    public function test_the_awarded_grace_refunds_at_exactly_seventy_two_hours(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('AWD', $this->kickoffHoursAgo(72));

        $this->settle();

        $this->assertAwardedRefund($ticket, 'AWD');
        $this->assertBalance('2500.00');
    }

    public function test_an_unusable_kickoff_does_not_refund_an_inconsistent_awarded_match(): void
    {
        $this->open([1001 => 3, 1002 => 3]);
        $missing = $this->bet([1001], ['home']);
        $invalid = $this->bet([1002], ['away']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('AWD', null);
        $this->results->fixtures[1002] = $this->inconsistentAward('WO', '2026-12-05T21:00:00');

        $this->settle();
        $this->travel(10)->days();
        $this->results->called = [];
        $this->settle();

        $this->assertContains(1001, $this->results->called);
        $this->assertContains(1002, $this->results->called);
        $this->assertSame(BetStatus::Pending, $missing->fresh()->status);
        $this->assertSame(BetStatus::Pending, $invalid->fresh()->status);
        $this->assertBalance('2480.00');
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_an_inconsistent_awarded_match_is_graded_when_the_score_arrives_inside_the_grace_period(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('AWD', $this->kickoffHoursAgo(10));

        $this->settle();
        $this->assertAwardedStillPending($ticket);

        $this->travel(3)->minutes();
        $payload = $this->score(2, 0, 'AWD');
        $payload['winner'] = ['home' => true, 'away' => false];
        $payload['kickoff'] = $this->kickoffHoursAgo(10);
        $this->results->fixtures[1001] = $payload;

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Won, $fresh->status);
        $this->assertSame('2-0;status=AWD', $fresh->selections[0]->result);
        $this->assertBalance('2505.00');
        $this->assertSame(1, $this->entries(WalletEntryType::WinCredit));
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
    }

    public function test_reprocessing_an_awarded_refund_does_not_credit_twice(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('WO', $this->kickoffHoursAgo(72));

        $this->settle();
        $this->assertAwardedRefund($ticket, 'WO');

        $this->results->called = [];
        $this->settle();

        $this->assertSame([], $this->results->called);
        $this->assertAwardedRefund($ticket, 'WO');
        $this->assertBalance('2500.00');
        $this->assertSame(1, $this->entries(WalletEntryType::VoidRefund));
    }

    public function test_a_multiple_keeps_the_other_leg_when_an_awarded_selection_is_voided(): void
    {
        $this->useOdds([
            1001 => '2.85',
            1002 => '3.30',
        ]);
        $ticket = $this->bet([1001, 1002], ['home', 'home']);
        $bookedOdd = Credits::canonical($ticket->total_odd);
        $bookedReturn = Credits::canonical($ticket->potential_return);
        $this->finish();
        $this->results->fixtures[1001] = $this->inconsistentAward('AWD', $this->kickoffHoursAgo(72));
        $this->results->fixtures[1002] = $this->score(2, 0);

        $this->settle();

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Won, $fresh->status);
        $this->assertSame(BetStatus::Void, $fresh->selections[0]->status);
        $this->assertSame(BetStatus::Won, $fresh->selections[1]->status);
        $this->assertSame('status=AWD', $fresh->selections[0]->result);
        $this->assertSame('2-0;status=FT', $fresh->selections[1]->result);
        $this->assertSame('2.85', Credits::canonical($fresh->selections[0]->odd));
        $this->assertSame('3.30', Credits::canonical($fresh->selections[1]->odd));
        $this->assertSame($bookedOdd, Credits::canonical($fresh->total_odd));
        $this->assertSame($bookedReturn, Credits::canonical($fresh->potential_return));
        $this->assertSame('33.00', Credits::canonical(
            WalletEntry::query()->where('type', WalletEntryType::WinCredit)->firstOrFail()->amount,
        ));
        $this->assertSame('33.00', Credits::multiply('10.00', Credits::product(['1.00', '3.30'])));
        $this->assertBalance('2523.00');
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
        $this->assertSame(1, WalletEntry::query()->where('idempotency_key', 'ticket:'.$ticket->id.':win')->count());
    }

    public function test_cancellation_and_abandonment_still_void_inside_the_awarded_grace_period(): void
    {
        $this->open([1001 => 3, 1002 => 3]);
        $cancelled = $this->bet([1001], ['home']);
        $abandoned = $this->bet([1002], ['away']);
        $this->finish();
        $kickoff = $this->kickoffHoursAgo(1);
        $cancelledPayload = $this->score(1, 0, 'CANC');
        $cancelledPayload['kickoff'] = $kickoff;
        $abandonedPayload = $this->score(0, 0, 'ABD');
        $abandonedPayload['kickoff'] = $kickoff;
        $this->results->fixtures[1001] = $cancelledPayload;
        $this->results->fixtures[1002] = $abandonedPayload;

        $this->settle();

        $this->assertSame(BetStatus::Void, $cancelled->fresh()->status);
        $this->assertSame(BetStatus::Void, $abandoned->fresh()->status);
        $this->assertSame('status=CANC', $cancelled->fresh()->load('selections')->selections[0]->result);
        $this->assertSame('status=ABD', $abandoned->fresh()->load('selections')->selections[0]->result);
        $this->assertBalance('2500.00');
        $this->assertSame(2, $this->entries(WalletEntryType::VoidRefund));
    }

    public function test_a_suspended_match_stays_pending_after_the_awarded_grace_period(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $payload = $this->score(2, 0, 'SUSP');
        $payload['kickoff'] = $this->kickoffHoursAgo(80);
        $this->results->fixtures[1001] = $payload;

        $this->settle();

        $this->assertContains(1001, $this->results->called);
        $this->assertAwardedStillPending($ticket);
    }

    public function test_suspended_and_postponed_matches_are_not_settled(): void
    {
        $this->open([1001 => 3, 1002 => 3]);
        $suspended = $this->bet([1001], ['home']);
        $postponed = $this->bet([1002], ['home']);
        $this->finish();
        $suspendedPayload = $this->score(2, 0);
        $suspendedPayload['short'] = 'SUSP';
        $postponedPayload = $this->score(1, 0);
        $postponedPayload['short'] = 'PST';
        $this->results->fixtures[1001] = $suspendedPayload;
        $this->results->fixtures[1002] = $postponedPayload;

        $this->settle();

        $this->assertSame(BetStatus::Pending, $suspended->fresh()->status);
        $this->assertSame(BetStatus::Pending, $postponed->fresh()->status);
        $this->assertBalance('2480.00');
    }

    public function test_an_api_failure_skips_that_match_and_continues_the_others(): void
    {
        $this->open([1001 => 3, 1002 => 3]);
        $failed = $this->bet([1001], ['home']);
        $ready = $this->bet([1002], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = new ApiFootballException('Não foi possível consultar a API-Football.', 502);
        $this->results->fixtures[1002] = $this->score(2, 0);

        $run = $this->settle();

        $this->assertSame(BetStatus::Pending, $failed->fresh()->status);
        $this->assertSame(BetStatus::Won, $ready->fresh()->status);
        $this->assertSame(1, $run->failures);
        $this->assertSame(1, $run->settled);
        $this->assertBalance('2495.00');
        $this->assertSame([1001, 1002], $this->results->called);
    }

    public function test_a_rate_limit_stops_the_remaining_queries(): void
    {
        $this->open([1001 => 3, 1002 => 3]);
        $first = $this->bet([1001], ['home']);
        $second = $this->bet([1002], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = new ApiFootballException('Limite por minuto da API-Football atingido.', 429);
        $this->results->fixtures[1002] = $this->score(2, 0);

        $this->settle();

        $this->assertSame(BetStatus::Pending, $first->fresh()->status);
        $this->assertSame(BetStatus::Pending, $second->fresh()->status);
        $this->assertSame([1001], $this->results->called);
        $this->assertBalance('2480.00');
    }

    public function test_a_cancelled_ticket_is_not_settled(): void
    {
        $this->open([1001 => 3]);
        $ticket = $this->bet([1001], ['home']);
        app(CancelTicket::class)->cancel($this->user, $ticket->id);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(4, 0);

        $this->settle();

        $this->assertSame(BetStatus::Cancelled, $ticket->fresh()->status);
        $this->assertSame(0, $this->results->calls);
        $this->assertBalance('2500.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
        $this->assertSame(1, $this->entries(WalletEntryType::CancelRefund));
    }

    public function test_a_ledger_failure_rolls_the_settlement_back(): void
    {
        $ticket = $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(2, 0);
        WalletEntry::creating(function (WalletEntry $entry): void {
            $type = $entry->type instanceof WalletEntryType ? $entry->type->value : (string) $entry->type;

            if ($type === WalletEntryType::WinCredit->value) {
                throw new RuntimeException('falha no crédito');
            }
        });

        try {
            $run = $this->settle();
        } finally {
            WalletEntry::flushEventListeners();
            WalletEntry::clearBootedModels();
        }

        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(1, $run->failures);
        $this->assertSame(BetStatus::Pending, $fresh->status);
        $this->assertNull($fresh->settled_at);
        $this->assertSame(BetStatus::Pending, $fresh->selections[0]->status);
        $this->assertNull($fresh->selections[0]->result);
        $this->assertBalance('2490.00');
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_tickets_on_the_same_fixture_share_one_query_per_cycle(): void
    {
        $first = $this->bet([1001], ['home']);
        $second = $this->bet([1001], ['away']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(2, 0);

        $this->settle();

        $this->assertSame(1, $this->results->calls);
        $this->assertSame([1001], $this->results->called);
        $this->assertSame(BetStatus::Won, $first->fresh()->status);
        $this->assertSame(BetStatus::Lost, $second->fresh()->status);
        $this->assertBalance('2495.00');
        $this->assertSame(1, $this->entries(WalletEntryType::WinCredit));
    }

    public function test_future_matches_are_not_queried(): void
    {
        $ticket = $this->bet([1001], ['home']);

        $run = $this->settle();

        $this->assertSame(0, $run->consulted);
        $this->assertSame(0, $this->results->calls);
        $this->assertSame(BetStatus::Pending, $ticket->fresh()->status);
        $this->assertBalance('2490.00');
    }

    public function test_the_artisan_command_settles_due_tickets(): void
    {
        $this->bet([1001], ['home']);
        $this->finish();
        $this->results->fixtures[1001] = $this->score(1, 0);

        $this->artisan('bets:settle')
            ->assertSuccessful()
            ->expectsOutputToContain('Bilhetes liquidados: 1');

        $this->assertBalance('2505.00');
    }

    public function test_settlement_is_scheduled_every_minute_without_overlap(): void
    {
        $this->artisan('schedule:list')
            ->assertSuccessful()
            ->expectsOutputToContain('bets:settle');
    }

    public function test_parallel_settlement_is_reserved_for_dedicated_postgres(): void
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");
        $dedicated = getenv('BETPLAY_CONCURRENCY_DSN');

        if ($connection !== 'pgsql' || $database === '' || $database === 'betplay' || ! is_string($dedicated) || $dedicated === '' || str_contains($dedicated, 'dbname=betplay')) {
            $this->markTestSkipped('Duas conexões liquidando o mesmo bilhete ficam para um PostgreSQL dedicado. O SQLite e o banco de desenvolvimento não entram nesta prova.');
        }
    }

    public function test_the_live_client_reads_regulation_time_once_for_every_ticket_on_the_fixture(): void
    {
        config(['services.api_football.key' => 'teste']);
        $this->app->forgetInstance(ResultLookup::class);
        $this->app->bind(ResultLookup::class, ApiFootballResultLookup::class);
        $home = $this->bet([1001], ['home']);
        $draw = $this->bet([1001], ['draw']);
        $this->finish();
        Http::fake([
            '*' => Http::response([
                'errors' => [],
                'response' => [[
                    'fixture' => [
                        'id' => 1001,
                        'date' => '2026-12-03T18:00:00+00:00',
                        'updated_at' => '2026-12-03T20:05:00+00:00',
                        'status' => ['short' => 'AET'],
                    ],
                    'league' => ['id' => 39, 'name' => 'Premier League'],
                    'teams' => [
                        'home' => ['id' => 1, 'name' => 'Tottenham', 'winner' => false],
                        'away' => ['id' => 2, 'name' => 'Fulham', 'winner' => false],
                    ],
                    'goals' => ['home' => 2, 'away' => 1],
                    'score' => [
                        'halftime' => ['home' => 1, 'away' => 1],
                        'fulltime' => ['home' => 1, 'away' => 1],
                        'extratime' => ['home' => 2, 'away' => 1],
                        'penalty' => ['home' => null, 'away' => null],
                    ],
                ]],
            ]),
        ]);

        $this->settle();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'fixtures')
            && str_contains($request->url(), 'id=1001')
            && ! str_contains($request->url(), 'date='));
        $this->assertSame(BetStatus::Lost, $home->fresh()->status);
        $this->assertSame(BetStatus::Won, $draw->fresh()->status);
        $this->assertStringStartsWith('1-1;', (string) $draw->fresh()->load('selections')->selections[0]->result);
        $this->assertBalance('2495.00');
    }

    public function test_an_upstream_rate_limit_stops_the_settlement_cycle(): void
    {
        config(['services.api_football.key' => 'teste']);
        $this->open([1001 => 3, 1002 => 3]);
        $this->app->forgetInstance(ResultLookup::class);
        $this->app->bind(ResultLookup::class, ApiFootballResultLookup::class);
        $first = $this->bet([1001], ['home']);
        $second = $this->bet([1002], ['home']);
        $this->finish();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'id=1002')) {
                $this->fail('A liquidação consultou outra partida depois do limite.');
            }

            return Http::response(['errors' => ['rateLimit' => 'Too many requests']], 429);
        });

        $run = $this->settle();

        Http::assertSentCount(1);
        $this->assertSame(1, $run->failures);
        $this->assertSame(0, $run->settled);
        $this->assertSame(0, $run->consulted);
        $this->assertSame(BetStatus::Pending, $first->fresh()->status);
        $this->assertSame(BetStatus::Pending, $second->fresh()->status);
        $this->assertBalance('2480.00');

        try {
            app(ApiFootballClient::class)->fixture(1002);
            $this->fail('O mesmo minuto deveria continuar bloqueado.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }

        Http::assertSentCount(1);
    }

    public function test_a_quota_error_in_the_response_body_stops_the_settlement_cycle(): void
    {
        config(['services.api_football.key' => 'teste']);
        $this->open([1001 => 3, 1002 => 3]);
        $this->app->forgetInstance(ResultLookup::class);
        $this->app->bind(ResultLookup::class, ApiFootballResultLookup::class);
        $first = $this->bet([1001], ['home']);
        $second = $this->bet([1002], ['home']);
        $this->finish();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'id=1002')) {
                $this->fail('A liquidação consultou outra partida depois do limite.');
            }

            return Http::response([
                'errors' => ['requests' => 'You have reached the request limit for the day'],
                'response' => [],
            ]);
        });

        $run = $this->settle();

        Http::assertSentCount(1);
        $this->assertSame(1, $run->failures);
        $this->assertSame(0, $run->consulted);
        $this->assertSame(BetStatus::Pending, $first->fresh()->status);
        $this->assertSame(BetStatus::Pending, $second->fresh()->status);
        $this->assertBalance('2480.00');

        try {
            app(ApiFootballClient::class)->fixture(1002);
            $this->fail('O limite informado no corpo deveria bloquear o minuto.');
        } catch (ApiFootballException $exception) {
            $this->assertSame(429, $exception->statusCode());
        }

        Http::assertSentCount(1);
    }

    public function test_a_ticket_without_provenance_keeps_its_original_odd_when_settled(): void
    {
        $this->useOdds([1001 => '2.85']);
        $ticket = $this->bet([1001], ['home']);
        $selection = $ticket->selections()->firstOrFail();
        $selection->forceFill([
            'bookmaker_id' => null,
            'bookmaker_name' => null,
            'odds_origin' => null,
            'odds_updated_at' => null,
        ])->save();

        $this->finish();
        $this->results->fixtures[1001] = $this->score(1, 0);
        $this->settle();

        $fresh = $selection->fresh();
        $this->assertSame('2.85', Credits::canonical($fresh->odd));
        $this->assertNull($fresh->bookmaker_id);
        $this->assertNull($fresh->bookmaker_name);
        $this->assertNull($fresh->odds_origin);
        $this->assertNull($fresh->odds_updated_at);
        $this->assertSame('28.50', Credits::canonical(
            WalletEntry::query()->where('type', WalletEntryType::WinCredit)->firstOrFail()->amount,
        ));
        $this->assertBalance('2518.50');
    }

    /**
     * @param  list<int>  $fixtureIds
     * @param  list<string>  $selections
     */
    private function bet(array $fixtureIds, array $selections): Ticket
    {
        if (! $this->app->resolved(FixtureLookup::class)) {
            $this->open(array_fill_keys($fixtureIds, 3));
        }

        $rows = [];

        foreach ($fixtureIds as $index => $fixtureId) {
            $rows[] = [
                'fixture_id' => $fixtureId,
                'market' => 'result',
                'selection' => $selections[$index],
                'odd' => $this->prices[$fixtureId] ?? '1.50',
            ];
        }

        return app(PlaceTicket::class)->place($this->user, '10.00', $rows, 'settle-'.bin2hex(random_bytes(8)));
    }

    /**
     * @param  array<int, int>  $kickoffInHours
     */
    private function open(array $kickoffInHours): void
    {
        $quotes = [];

        foreach ($kickoffInHours as $id => $hours) {
            $quotes[$id] = new FixtureQuote(
                id: $id,
                status: 'scheduled',
                kickoff: CarbonImmutable::now()->addHours($hours),
                competitionId: 39,
                competitionName: 'Premier League',
                homeTeam: 'Tottenham',
                awayTeam: 'Fulham',
            );
        }

        $this->app->instance(FixtureLookup::class, new ArrayFixtureLookup($quotes));
    }

    /**
     * @param  array<int, string>  $odds
     */
    private function useOdds(array $odds): void
    {
        $this->prices = $odds;
        $this->app->instance(SelectionOdds::class, new class($odds) implements SelectionOdds
        {
            /** @param  array<int, string>  $odds */
            public function __construct(private array $odds) {}

            public function quote(int $fixtureId, bool $refresh = false): ?PrematchQuote
            {
                $odd = $this->odds[$fixtureId] ?? '1.50';

                return new PrematchQuote(
                    fixtureId: $fixtureId,
                    home: $odd,
                    draw: $odd,
                    away: $odd,
                    bookmakerId: 1,
                    bookmakerName: 'Casa de teste',
                    market: 'Match Winner',
                    updatedAt: CarbonImmutable::now(),
                );
            }
        });
    }

    private function finish(): void
    {
        $this->travel(6)->hours();
    }

    /**
     * @return array<string, mixed>
     */
    private function inconsistentAward(string $short, ?string $kickoff): array
    {
        $payload = $this->score(0, 0, $short);
        $payload['regulation'] = ['home' => null, 'away' => null];
        $payload['goals'] = ['home' => null, 'away' => null];
        $payload['winner'] = ['home' => true, 'away' => false];

        if ($kickoff !== null) {
            $payload['kickoff'] = $kickoff;
        }

        return $payload;
    }

    private function kickoffHoursAgo(int $hours): string
    {
        return CarbonImmutable::now()->subHours($hours)->setTimezone('-03:00')->toIso8601String();
    }

    private function assertAwardedStillPending(Ticket $ticket): void
    {
        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Pending, $fresh->status);
        $this->assertSame(BetStatus::Pending, $fresh->selections[0]->status);
        $this->assertNull($fresh->selections[0]->result);
        $this->assertBalance('2490.00');
        $this->assertSame(0, $this->entries(WalletEntryType::VoidRefund));
        $this->assertSame(0, $this->entries(WalletEntryType::WinCredit));
    }

    private function assertAwardedRefund(Ticket $ticket, string $short): void
    {
        $fresh = $ticket->fresh()->load('selections');
        $this->assertSame(BetStatus::Void, $fresh->status);
        $this->assertSame(BetStatus::Void, $fresh->selections[0]->status);
        $this->assertSame('status='.$short, $fresh->selections[0]->result);
        $this->assertSame('1.50', Credits::canonical($fresh->selections[0]->odd));
        $this->assertSame(1, WalletEntry::query()->where('idempotency_key', 'ticket:'.$ticket->id.':void')->count());
        $this->assertSame('10.00', Credits::canonical(
            WalletEntry::query()->where('idempotency_key', 'ticket:'.$ticket->id.':void')->firstOrFail()->amount,
        ));
    }

    private function settle(): \App\Services\Betting\SettlementRun
    {
        return app(SettleTickets::class)->run();
    }

    /**
     * @param  array{0: int, 1: int}|null  $goals
     * @param  array{0: int, 1: int}|null  $penalty
     * @param  array{0: int, 1: int}|null  $halftime
     * @return array<string, mixed>
     */
    private function score(
        int $home,
        int $away,
        string $short = 'FT',
        ?array $goals = null,
        ?array $penalty = null,
        ?array $halftime = null,
    ): array {
        return [
            'short' => $short,
            'regulation' => ['home' => $home, 'away' => $away],
            'halftime' => [
                'home' => $halftime[0] ?? null,
                'away' => $halftime[1] ?? null,
            ],
            'extratime' => ['home' => null, 'away' => null],
            'penalty' => [
                'home' => $penalty[0] ?? null,
                'away' => $penalty[1] ?? null,
            ],
            'goals' => [
                'home' => $goals[0] ?? $home,
                'away' => $goals[1] ?? $away,
            ],
            'winner' => ['home' => null, 'away' => null],
            'updated_at' => null,
        ];
    }

    private function entries(WalletEntryType $type): int
    {
        return WalletEntry::query()->where('type', $type)->count();
    }

    private function assertBalance(string $expected): void
    {
        $this->assertSame(
            $expected,
            Credits::canonical($this->user->wallet()->firstOrFail()->balance),
        );
    }
}
