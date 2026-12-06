<?php

namespace Tests\Unit;

use App\Services\Betting\OfficialFixture;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class OfficialFixtureTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow(null);
        parent::tearDown();
    }

    public function test_full_time_uses_the_regulation_score_when_it_is_complete(): void
    {
        $decision = OfficialFixture::decide($this->fixture('FT', [2, 1], [2, 1], halftime: [1, 0]));

        $this->assertSame('grade', $decision->action);
        $this->assertSame(2, $decision->home);
        $this->assertSame(1, $decision->away);
        $this->assertSame('2-1;ht=1-0;status=FT', $decision->label());
    }

    public function test_full_time_without_a_score_stays_open(): void
    {
        $decision = OfficialFixture::decide($this->fixture('FT', [null, null], [null, null]));

        $this->assertSame('wait', $decision->action);
    }

    public function test_full_time_with_disagreement_between_scores_stays_open(): void
    {
        $decision = OfficialFixture::decide($this->fixture('FT', [1, 0], [2, 0]));

        $this->assertSame('wait', $decision->action);
    }

    public function test_extra_time_uses_regulation_and_ignores_the_later_winner(): void
    {
        $decision = OfficialFixture::decide($this->fixture('AET', [1, 1], [2, 1]));

        $this->assertSame('grade', $decision->action);
        $this->assertSame(1, $decision->home);
        $this->assertSame(1, $decision->away);
        $this->assertSame('1-1;status=AET', $decision->label());
    }

    public function test_penalties_do_not_decide_the_result_market(): void
    {
        $decision = OfficialFixture::decide($this->fixture('PEN', [0, 0], [1, 0], penalty: [5, 4]));

        $this->assertSame('grade', $decision->action);
        $this->assertSame(0, $decision->home);
        $this->assertSame(0, $decision->away);
    }

    public function test_extra_time_and_penalties_without_regulation_score_stay_open(): void
    {
        $this->assertSame('wait', OfficialFixture::decide($this->fixture('AET', [null, null], [2, 1]))->action);
        $this->assertSame('wait', OfficialFixture::decide($this->fixture('PEN', [null, null], [null, null], penalty: [5, 4]))->action);
    }

    public function test_awarded_and_walkover_without_a_reliable_score_stay_open(): void
    {
        $awarded = $this->fixture('AWD', [null, null], [3, 0]);
        $awarded['winner'] = ['home' => true, 'away' => false];
        $walkover = $this->fixture('WO', [null, null], [null, null]);
        $walkover['winner'] = ['home' => false, 'away' => true];
        $disagreement = $this->fixture('AWD', [1, 0], [3, 0]);
        $disagreement['winner'] = ['home' => true, 'away' => false];

        $this->assertSame('wait', OfficialFixture::decide($awarded)->action);
        $this->assertSame('wait', OfficialFixture::decide($walkover)->action);
        $this->assertSame('wait', OfficialFixture::decide($disagreement)->action);
    }

    public function test_awarded_match_with_a_consistent_regulation_score_can_be_graded(): void
    {
        $fixture = $this->fixture('AWD', [2, 1], [2, 1]);
        $fixture['winner'] = ['home' => true, 'away' => false];

        $decision = OfficialFixture::decide($fixture);

        $this->assertSame('grade', $decision->action);
        $this->assertSame(2, $decision->home);
        $this->assertSame(1, $decision->away);
    }

    public function test_inconsistent_awarded_result_uses_the_absolute_kickoff_instant(): void
    {
        $this->assertSame(72, OfficialFixture::AWARDED_INCONSISTENT_GRACE_HOURS);

        $kickoff = '2026-12-05T21:00:00-03:00';
        $sameKickoffInUtc = '2026-12-06T00:00:00Z';

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08T20:59:59-03:00'));
        $this->assertSame('wait', OfficialFixture::decide($this->inconsistentAward('AWD', $kickoff))->action);
        $this->assertSame('wait', OfficialFixture::decide($this->inconsistentAward('WO', $sameKickoffInUtc))->action);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09T00:00:00Z'));
        $awarded = OfficialFixture::decide($this->inconsistentAward('AWD', $kickoff));
        $this->assertSame('void', $awarded->action);
        $this->assertSame('status=AWD', $awarded->label());

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08T21:00:00-03:00'));
        $walkover = OfficialFixture::decide($this->inconsistentAward('WO', $sameKickoffInUtc));
        $this->assertSame('void', $walkover->action);
        $this->assertSame('status=WO', $walkover->label());

        $disagreement = $this->fixture('AWD', [1, 0], [3, 0]);
        $disagreement['winner'] = ['home' => true, 'away' => false];
        $disagreement['kickoff'] = $kickoff;
        $decision = OfficialFixture::decide($disagreement);
        $this->assertSame('void', $decision->action);
        $this->assertSame('status=AWD', $decision->label());
    }

    public function test_inconsistent_awarded_result_without_a_usable_kickoff_stays_open(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20T00:00:00Z'));

        $missing = $this->inconsistentAward('AWD', null);
        unset($missing['kickoff']);
        $this->assertSame('wait', OfficialFixture::decide($missing)->action);

        foreach (['', '2026-12-05T21:00:00', 'amanha', '2026-12-05T21:00:00-0300'] as $kickoff) {
            $this->assertSame('wait', OfficialFixture::decide($this->inconsistentAward('WO', $kickoff))->action, $kickoff);
        }
    }

    public function test_a_consistent_score_is_graded_after_the_grace_period(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20T00:00:00Z'));
        $fixture = $this->fixture('WO', [0, 1], [0, 1]);
        $fixture['winner'] = ['home' => false, 'away' => true];
        $fixture['kickoff'] = '2026-12-01T00:00:00Z';

        $decision = OfficialFixture::decide($fixture);

        $this->assertSame('grade', $decision->action);
        $this->assertSame(0, $decision->home);
        $this->assertSame(1, $decision->away);
    }

    public function test_cancellation_ignores_the_awarded_grace_and_suspension_stays_open(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-20T00:00:00Z'));
        $recent = '2026-12-19T23:00:00Z';
        $old = '2026-12-01T00:00:00Z';

        $cancelled = $this->fixture('CANC', [1, 0], [1, 0]);
        $cancelled['kickoff'] = $recent;
        $abandoned = $this->fixture('ABD', [null, null], [null, null]);
        $abandoned['kickoff'] = $recent;
        $suspended = $this->fixture('SUSP', [2, 0], [2, 0]);
        $suspended['kickoff'] = $old;

        $this->assertSame('void', OfficialFixture::decide($cancelled)->action);
        $this->assertSame('void', OfficialFixture::decide($abandoned)->action);
        $this->assertSame('wait', OfficialFixture::decide($suspended)->action);
    }

    public function test_open_postponed_and_suspended_matches_are_not_settled(): void
    {
        foreach (['NS', '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE', 'INT', 'PST', 'SUSP'] as $short) {
            $fixture = $this->fixture($short, [2, 0], [2, 0]);

            $this->assertSame('wait', OfficialFixture::decide($fixture)->action, $short);
        }
    }

    public function test_official_cancellation_and_abandonment_void_the_match(): void
    {
        $this->assertSame('void', OfficialFixture::decide($this->fixture('CANC', [1, 0], [1, 0]))->action);
        $this->assertSame('void', OfficialFixture::decide($this->fixture('ABD', [null, null], [null, null]))->action);
        $this->assertSame('status=CANC', OfficialFixture::decide($this->fixture('CANC', [1, 0], [1, 0]))->label());
    }

    /**
     * @param  array{0: int|null, 1: int|null}  $fulltime
     * @param  array{0: int|null, 1: int|null}  $goals
     * @param  array{0: int|null, 1: int|null}|null  $penalty
     * @param  array{0: int, 1: int}|null  $halftime
     * @return array<string, mixed>
     */
    private function fixture(string $short, array $fulltime, array $goals, ?array $penalty = null, ?array $halftime = null): array
    {
        return [
            'id' => 1001,
            'short' => $short,
            'regulation' => ['home' => $fulltime[0], 'away' => $fulltime[1]],
            'halftime' => [
                'home' => $halftime[0] ?? null,
                'away' => $halftime[1] ?? null,
            ],
            'extratime' => ['home' => null, 'away' => null],
            'penalty' => [
                'home' => $penalty[0] ?? null,
                'away' => $penalty[1] ?? null,
            ],
            'goals' => ['home' => $goals[0], 'away' => $goals[1]],
            'winner' => ['home' => null, 'away' => null],
            'updated_at' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inconsistentAward(string $short, ?string $kickoff): array
    {
        $fixture = $this->fixture($short, [null, null], [3, 0]);
        $fixture['winner'] = ['home' => true, 'away' => false];

        if ($kickoff !== null) {
            $fixture['kickoff'] = $kickoff;
        }

        return $fixture;
    }
}
