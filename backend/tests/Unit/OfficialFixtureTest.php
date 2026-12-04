<?php

namespace Tests\Unit;

use App\Services\Betting\OfficialFixture;
use PHPUnit\Framework\TestCase;

class OfficialFixtureTest extends TestCase
{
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
}
