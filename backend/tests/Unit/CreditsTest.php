<?php

namespace Tests\Unit;

use App\Services\Betting\Credits;
use App\Services\Betting\FictionalOdds;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CreditsTest extends TestCase
{
    public function test_products_and_returns_round_half_up(): void
    {
        $this->assertSame('2.75', Credits::product(['1.22', '2.25']));
        $this->assertSame('4.15', Credits::product(['1.22', '3.40']));
        $this->assertSame('12.20', Credits::multiply('10.00', '1.22'));
        $this->assertSame('27.50', Credits::multiply('10.00', '2.75'));
        $this->assertSame('10.50', Credits::parse('10,5'));
    }

    public function test_slip_rounding_matches_the_audit_examples(): void
    {
        $cases = [
            ['2.85', '3.30', '9.40', '94.00'],
            ['2.90', '3.05', '8.84', '88.40'],
            ['2.90', '1.95', '5.65', '56.50'],
            ['2.90', '3.25', '9.42', '94.20'],
            ['2.55', '3.30', '8.41', '84.10'],
            ['2.55', '3.90', '9.94', '99.40'],
            ['2.55', '3.10', '7.90', '79.00'],
            ['2.55', '3.50', '8.92', '89.20'],
            ['3.30', '2.65', '8.74', '87.40'],
            ['1.22', '2.25', '2.75', '27.50'],
        ];

        foreach ($cases as [$left, $right, $total, $payout]) {
            $odd = Credits::product([$left, $right]);

            $this->assertSame($total, $odd);
            $this->assertSame($payout, Credits::multiply('10.00', $odd));
        }

        $this->assertTrue(Credits::exceedsColumn('1000000000000.00'));
        $this->assertFalse(Credits::exceedsColumn('999999999999.99'));
    }

    public function test_a_void_leg_uses_the_same_slip_rounding_as_confirmation(): void
    {
        $odd = Credits::product(['2.85', '3.30', '1.00']);

        $this->assertSame('9.40', $odd);
        $this->assertSame('9.40', Credits::product(['2.85', '3.30']));
        $this->assertSame('94.00', Credits::multiply('10.00', $odd));
    }

    public function test_money_rejects_extra_decimal_places(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Credits::parse('10.555');
    }

    public function test_fictional_odds_match_the_frontend_hash(): void
    {
        $this->assertSame('1.22', FictionalOdds::price(1557496, 'home'));
        $this->assertSame('5.80', FictionalOdds::price(1557496, 'draw'));
        $this->assertSame('9.40', FictionalOdds::price(1557496, 'away'));
        $this->assertSame('2.25', FictionalOdds::price(1575239, 'home'));
    }
}
