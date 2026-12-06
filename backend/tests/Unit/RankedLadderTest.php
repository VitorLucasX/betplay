<?php

namespace Tests\Unit;

use App\Services\Ranked\RankedLadder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RankedLadderTest extends TestCase
{
    public function test_ladder_has_twenty_four_steps_and_apex_ranks_have_no_division(): void
    {
        $ladder = new RankedLadder();
        $labels = [];

        for ($tier = RankedLadder::FERRO_III; $tier <= RankedLadder::DESAFIANTE; $tier++) {
            $labels[] = $ladder->label($tier);
        }

        $this->assertCount(24, $labels);
        $this->assertSame('Ferro III', $labels[0]);
        $this->assertSame('Ferro II', $ladder->label(RankedLadder::FERRO_II));
        $this->assertSame('Ferro I', $ladder->label(RankedLadder::FERRO_I));
        $this->assertSame('Bronze III', $ladder->label(RankedLadder::BRONZE_III));
        $this->assertSame('Diamante I', $ladder->label(RankedLadder::DIAMANTE_I));
        $this->assertSame('Mestre', $ladder->label(RankedLadder::MESTRE));
        $this->assertSame('Grão-Mestre', $ladder->label(RankedLadder::GRAO_MESTRE));
        $this->assertSame('Desafiante', $ladder->label(RankedLadder::DESAFIANTE));
        $this->assertSame(3, $ladder->division(RankedLadder::FERRO_III));
        $this->assertSame(2, $ladder->division(RankedLadder::OURO_II));
        $this->assertSame(1, $ladder->division(RankedLadder::DIAMANTE_I));
        $this->assertNull($ladder->division(RankedLadder::MESTRE));
        $this->assertNull($ladder->division(RankedLadder::GRAO_MESTRE));
        $this->assertNull($ladder->division(RankedLadder::DESAFIANTE));
        $this->assertSame(RankedLadder::FERRO_II, $ladder->higher(RankedLadder::FERRO_III));
        $this->assertSame(RankedLadder::BRONZE_III, $ladder->higher(RankedLadder::FERRO_I));
        $this->assertSame(RankedLadder::MESTRE, $ladder->higher(RankedLadder::DIAMANTE_I));
        $this->assertSame(RankedLadder::DESAFIANTE, $ladder->higher(RankedLadder::GRAO_MESTRE));
        $this->assertNull($ladder->higher(RankedLadder::DESAFIANTE));
        $this->assertNull($ladder->lower(RankedLadder::FERRO_III));
        $this->assertSame(RankedLadder::FERRO_I, $ladder->lower(RankedLadder::BRONZE_III));
        $this->assertSame(RankedLadder::DIAMANTE_I, $ladder->lower(RankedLadder::MESTRE));
    }

    public function test_ceiling_follows_the_approved_population_table(): void
    {
        $ladder = new RankedLadder();
        $cases = [
            1 => RankedLadder::FERRO_III,
            2 => RankedLadder::FERRO_I,
            3 => RankedLadder::FERRO_I,
            4 => RankedLadder::BRONZE_I,
            6 => RankedLadder::BRONZE_I,
            7 => RankedLadder::PRATA_I,
            12 => RankedLadder::PRATA_I,
            13 => RankedLadder::OURO_I,
            24 => RankedLadder::OURO_I,
            25 => RankedLadder::PLATINA_I,
            49 => RankedLadder::PLATINA_I,
            50 => RankedLadder::ESMERALDA_I,
            99 => RankedLadder::ESMERALDA_I,
            100 => RankedLadder::DIAMANTE_I,
            199 => RankedLadder::DIAMANTE_I,
            200 => RankedLadder::MESTRE,
            399 => RankedLadder::MESTRE,
            400 => RankedLadder::GRAO_MESTRE,
            799 => RankedLadder::GRAO_MESTRE,
            800 => RankedLadder::DESAFIANTE,
            5000 => RankedLadder::DESAFIANTE,
        ];

        foreach ($cases as $scorers => $tier) {
            $this->assertSame($tier, $ladder->ceiling($scorers), (string) $scorers);
        }
    }

    public function test_single_scorer_is_placed_in_iron_iii(): void
    {
        $tiers = $this->tiers((new RankedLadder())->place([
            $this->player(7, '45.00'),
        ]));

        $this->assertSame([7 => RankedLadder::FERRO_III], $tiers);
    }

    public function test_zero_point_participants_stay_in_iron_iii_and_do_not_raise_the_ceiling(): void
    {
        $tiers = $this->tiers((new RankedLadder())->place([
            $this->player(1, '30.00'),
            $this->player(2, '20.00'),
            $this->player(3, '10.00'),
            $this->player(4, '0.00'),
            $this->player(5, '0.00'),
            $this->player(6, '0.00'),
            $this->player(7, '0.00'),
        ]));

        $this->assertSame(RankedLadder::FERRO_I, $tiers[1]);
        $this->assertSame(RankedLadder::FERRO_II, $tiers[2]);
        $this->assertSame(RankedLadder::FERRO_III, $tiers[3]);
        $this->assertSame(RankedLadder::FERRO_III, $tiers[4]);
        $this->assertSame(RankedLadder::FERRO_III, $tiers[7]);
    }

    public function test_players_without_a_settled_selection_remain_unranked(): void
    {
        $tiers = $this->tiers((new RankedLadder())->place([
            $this->player(1, '99.00', 0),
            $this->player(2, '0.00', 0),
            $this->player(3, '12.00', 1),
        ]));

        $this->assertNull($tiers[1]);
        $this->assertNull($tiers[2]);
        $this->assertSame(RankedLadder::FERRO_III, $tiers[3]);
    }

    public function test_distinct_scorers_spread_from_iron_iii_up_to_the_ceiling(): void
    {
        $ladder = new RankedLadder();

        $two = $this->tiers($ladder->place([
            $this->player(2, '1.00'),
            $this->player(1, '9.00'),
        ]));
        $this->assertSame(RankedLadder::FERRO_I, $two[1]);
        $this->assertSame(RankedLadder::FERRO_III, $two[2]);

        $three = $this->tiers($ladder->place($this->distinct(3)));
        $this->assertSame(RankedLadder::FERRO_I, $three[1]);
        $this->assertSame(RankedLadder::FERRO_II, $three[2]);
        $this->assertSame(RankedLadder::FERRO_III, $three[3]);

        $four = $this->tiers($ladder->place($this->distinct(4)));
        $this->assertSame(RankedLadder::BRONZE_I, $four[1]);
        $this->assertSame(RankedLadder::BRONZE_III, $four[2]);
        $this->assertSame(RankedLadder::FERRO_II, $four[3]);
        $this->assertSame(RankedLadder::FERRO_III, $four[4]);

        $ten = $this->tiers($ladder->place(array_reverse($this->distinct(10))));
        $this->assertSame([
            1 => RankedLadder::PRATA_I,
            2 => RankedLadder::PRATA_II,
            3 => RankedLadder::PRATA_III,
            4 => RankedLadder::BRONZE_I,
            5 => RankedLadder::BRONZE_II,
            6 => RankedLadder::BRONZE_III,
            7 => RankedLadder::FERRO_I,
            8 => RankedLadder::FERRO_II,
            9 => RankedLadder::FERRO_III,
            10 => RankedLadder::FERRO_III,
        ], $ten);
    }

    public function test_equal_points_all_land_in_iron_iii(): void
    {
        $tiers = $this->tiers((new RankedLadder())->place([
            $this->player(6, '8.00'),
            $this->player(1, '8.00'),
            $this->player(4, '8.00'),
            $this->player(2, '8.00'),
            $this->player(5, '8.00'),
            $this->player(3, '8.00'),
        ]));

        $this->assertSame(array_fill(1, 6, RankedLadder::FERRO_III), $tiers);
    }

    public function test_a_tie_on_the_placement_cut_drops_the_whole_group(): void
    {
        $tiers = $this->tiers((new RankedLadder())->place([
            $this->player(2, '10.00'),
            $this->player(1, '10'),
            $this->player(3, '1.00'),
        ]));

        $this->assertSame(RankedLadder::FERRO_II, $tiers[1]);
        $this->assertSame(RankedLadder::FERRO_II, $tiers[2]);
        $this->assertSame(RankedLadder::FERRO_III, $tiers[3]);
    }

    public function test_entry_is_iron_iii_only_after_a_settled_selection(): void
    {
        $ladder = new RankedLadder();

        $this->assertNull($ladder->entryTier(0));
        $this->assertSame(RankedLadder::FERRO_III, $ladder->entryTier(1));
        $this->assertSame(RankedLadder::FERRO_III, $ladder->entryTier(40));
        $this->assertSame(RankedLadder::PRATA_I, $this->tiers($ladder->place($this->distinct(10)))[1]);
    }

    public function test_ten_player_division_promotes_and_relegates_two(): void
    {
        $rows = $this->movements((new RankedLadder())->move(RankedLadder::OURO_II, $this->distinct(10)));

        $this->assertSame(RankedLadder::PROMOTED, $rows[1]['movement']);
        $this->assertSame(RankedLadder::OURO_I, $rows[1]['to_tier']);
        $this->assertSame(RankedLadder::PROMOTED, $rows[2]['movement']);
        $this->assertSame(RankedLadder::STAYED, $rows[3]['movement']);
        $this->assertSame(RankedLadder::OURO_II, $rows[8]['to_tier']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[9]['movement']);
        $this->assertSame(RankedLadder::OURO_III, $rows[9]['to_tier']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[10]['movement']);
        $this->assertSame(1, $rows[1]['position']);
        $this->assertSame(10, $rows[10]['position']);
        $this->assertSame(10, $rows[5]['cohort_size']);
    }

    public function test_a_tie_that_would_exceed_the_quota_stays_together(): void
    {
        $rows = $this->movements((new RankedLadder())->move(RankedLadder::OURO_II, [
            $this->player(1, '10.00'),
            $this->player(3, '9.00'),
            $this->player(2, '9.00'),
            $this->player(4, '7.00'),
            $this->player(5, '6.00'),
            $this->player(6, '5.00'),
            $this->player(7, '4.00'),
            $this->player(8, '3.00'),
            $this->player(9, '2.00'),
            $this->player(10, '1.00'),
        ]));

        $this->assertSame(RankedLadder::PROMOTED, $rows[1]['movement']);
        $this->assertSame(RankedLadder::STAYED, $rows[2]['movement']);
        $this->assertSame(RankedLadder::STAYED, $rows[3]['movement']);
        $this->assertSame(1, $rows[1]['position']);
        $this->assertSame(2, $rows[2]['position']);
        $this->assertSame(2, $rows[3]['position']);
        $this->assertSame(4, $rows[4]['position']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[9]['movement']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[10]['movement']);
    }

    public function test_a_tie_that_fits_the_quota_moves_together(): void
    {
        $rows = $this->movements((new RankedLadder())->move(RankedLadder::PRATA_II, [
            $this->player(4, '10.00'),
            $this->player(2, '10.00'),
            $this->player(3, '8.00'),
            $this->player(5, '7.00'),
            $this->player(6, '6.00'),
            $this->player(7, '5.00'),
            $this->player(8, '4.00'),
            $this->player(9, '3.00'),
            $this->player(10, '2.00'),
            $this->player(11, '1.00'),
        ]));

        $this->assertSame(RankedLadder::PROMOTED, $rows[2]['movement']);
        $this->assertSame(RankedLadder::PROMOTED, $rows[4]['movement']);
        $this->assertSame(RankedLadder::PRATA_I, $rows[2]['to_tier']);
        $this->assertSame(1, $rows[2]['position']);
        $this->assertSame(1, $rows[4]['position']);
        $this->assertSame(3, $rows[3]['position']);
        $this->assertSame(RankedLadder::STAYED, $rows[3]['movement']);
    }

    public function test_divisions_smaller_than_five_do_not_move(): void
    {
        $ladder = new RankedLadder();

        $this->assertSame([], $ladder->move(RankedLadder::OURO_I, []));

        foreach ([RankedLadder::FERRO_III, RankedLadder::PLATINA_I, RankedLadder::DESAFIANTE] as $tier) {
            $rows = $ladder->move($tier, $this->distinct(4));

            foreach ($rows as $row) {
                $this->assertSame(RankedLadder::STAYED, $row['movement']);
                $this->assertSame($tier, $row['to_tier']);
            }
        }
    }

    public function test_five_players_move_exactly_one_and_nine_does_not_round_the_quota(): void
    {
        $ladder = new RankedLadder();
        $five = $this->movements($ladder->move(RankedLadder::PLATINA_II, $this->distinct(5)));
        $nine = $this->movements($ladder->move(RankedLadder::PLATINA_II, $this->distinct(9)));

        $this->assertSame(RankedLadder::PROMOTED, $five[1]['movement']);
        $this->assertSame(RankedLadder::STAYED, $five[2]['movement']);
        $this->assertSame(RankedLadder::STAYED, $five[4]['movement']);
        $this->assertSame(RankedLadder::RELEGATED, $five[5]['movement']);
        $this->assertSame(RankedLadder::PROMOTED, $nine[1]['movement']);
        $this->assertSame(RankedLadder::STAYED, $nine[2]['movement']);
        $this->assertSame(RankedLadder::RELEGATED, $nine[9]['movement']);
        $this->assertSame(RankedLadder::STAYED, $nine[8]['movement']);
    }

    public function test_iron_never_relegates(): void
    {
        $ladder = new RankedLadder();

        foreach ([RankedLadder::FERRO_III, RankedLadder::FERRO_II, RankedLadder::FERRO_I] as $tier) {
            $rows = $this->movements($ladder->move($tier, $this->distinct(10)));

            $this->assertSame(RankedLadder::PROMOTED, $rows[1]['movement']);
            $this->assertSame(RankedLadder::PROMOTED, $rows[2]['movement']);
            $this->assertSame($tier + 1, $rows[1]['to_tier']);
            $this->assertSame(RankedLadder::STAYED, $rows[9]['movement']);
            $this->assertSame(RankedLadder::STAYED, $rows[10]['movement']);
            $this->assertSame($tier, $rows[10]['to_tier']);
        }
    }

    public function test_challenger_never_promotes(): void
    {
        $rows = $this->movements((new RankedLadder())->move(RankedLadder::DESAFIANTE, $this->distinct(10)));

        $this->assertSame(RankedLadder::STAYED, $rows[1]['movement']);
        $this->assertSame(RankedLadder::STAYED, $rows[2]['movement']);
        $this->assertSame(RankedLadder::DESAFIANTE, $rows[1]['to_tier']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[9]['movement']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[10]['movement']);
        $this->assertSame(RankedLadder::GRAO_MESTRE, $rows[10]['to_tier']);
    }

    public function test_zero_point_players_are_not_promoted_to_fill_a_quota(): void
    {
        $players = [$this->player(1, '10.00')];

        for ($id = 2; $id <= 10; $id++) {
            $players[] = $this->player($id, '0.00');
        }

        $rows = $this->movements((new RankedLadder())->move(RankedLadder::OURO_I, $players));

        $this->assertSame(RankedLadder::PROMOTED, $rows[1]['movement']);

        for ($id = 2; $id <= 10; $id++) {
            $this->assertSame(RankedLadder::STAYED, $rows[$id]['movement']);
        }
    }

    public function test_zero_point_players_can_be_relegated_outside_iron(): void
    {
        $players = [];

        for ($id = 1; $id <= 8; $id++) {
            $players[] = $this->player($id, (11 - $id).'.00');
        }

        $players[] = $this->player(9, '0.00');
        $players[] = $this->player(10, '0.00');
        $rows = $this->movements((new RankedLadder())->move(RankedLadder::ESMERALDA_II, $players));

        $this->assertSame(RankedLadder::PROMOTED, $rows[1]['movement']);
        $this->assertSame(RankedLadder::PROMOTED, $rows[2]['movement']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[9]['movement']);
        $this->assertSame(RankedLadder::RELEGATED, $rows[10]['movement']);
        $this->assertSame(RankedLadder::ESMERALDA_III, $rows[9]['to_tier']);
    }

    public function test_an_entirely_tied_division_does_not_move(): void
    {
        $players = [];

        for ($id = 1; $id <= 10; $id++) {
            $players[] = $this->player($id, '5.00');
        }

        foreach ((new RankedLadder())->move(RankedLadder::DIAMANTE_II, $players) as $row) {
            $this->assertSame(RankedLadder::STAYED, $row['movement']);
            $this->assertSame(1, $row['position']);
            $this->assertSame(RankedLadder::DIAMANTE_II, $row['to_tier']);
        }
    }

    public function test_promotion_and_relegation_cross_patent_boundaries_by_one_step(): void
    {
        $ladder = new RankedLadder();
        $iron = $this->movements($ladder->move(RankedLadder::FERRO_I, $this->distinct(5)));
        $bronze = $this->movements($ladder->move(RankedLadder::BRONZE_III, $this->distinct(5)));
        $diamond = $this->movements($ladder->move(RankedLadder::DIAMANTE_I, $this->distinct(5)));
        $master = $this->movements($ladder->move(RankedLadder::MESTRE, $this->distinct(5)));
        $grandmaster = $this->movements($ladder->move(RankedLadder::GRAO_MESTRE, $this->distinct(5)));

        $this->assertSame(RankedLadder::BRONZE_III, $iron[1]['to_tier']);
        $this->assertSame(RankedLadder::FERRO_I, $iron[5]['to_tier']);
        $this->assertSame(RankedLadder::BRONZE_II, $bronze[1]['to_tier']);
        $this->assertSame(RankedLadder::FERRO_I, $bronze[5]['to_tier']);
        $this->assertSame(RankedLadder::MESTRE, $diamond[1]['to_tier']);
        $this->assertSame(RankedLadder::DIAMANTE_II, $diamond[5]['to_tier']);
        $this->assertSame(RankedLadder::GRAO_MESTRE, $master[1]['to_tier']);
        $this->assertSame(RankedLadder::DIAMANTE_I, $master[5]['to_tier']);
        $this->assertSame(RankedLadder::DESAFIANTE, $grandmaster[1]['to_tier']);
        $this->assertSame(RankedLadder::MESTRE, $grandmaster[5]['to_tier']);
    }

    public function test_champions_are_the_tied_positive_leaders(): void
    {
        $ladder = new RankedLadder();

        $this->assertSame([], $ladder->champions([
            $this->player(1, '0.00'),
            $this->player(2, '15.00', 0),
        ]));
        $this->assertSame([2, 5], $ladder->champions([
            $this->player(5, '10.00'),
            $this->player(2, '10.00'),
            $this->player(9, '10.00', 0),
            $this->player(4, '4.00'),
            $this->player(3, '0.00'),
        ]));
    }

    public function test_duplicate_player_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new RankedLadder())->place([
            $this->player(1, '2.00'),
            $this->player(1, '1.00'),
        ]);
    }

    /**
     * @return array{user_id: int, points: string, settled: int}
     */
    private function player(int $userId, string $points, int $settled = 1): array
    {
        return ['user_id' => $userId, 'points' => $points, 'settled' => $settled];
    }

    /**
     * @return list<array{user_id: int, points: string, settled: int}>
     */
    private function distinct(int $count): array
    {
        $players = [];

        for ($id = 1; $id <= $count; $id++) {
            $players[] = $this->player($id, ($count - $id + 1).'.00');
        }

        return $players;
    }

    /**
     * @param  list<array{user_id: int, tier: ?int}>  $rows
     * @return array<int, ?int>
     */
    private function tiers(array $rows): array
    {
        $tiers = [];

        foreach ($rows as $row) {
            $tiers[$row['user_id']] = $row['tier'];
        }

        return $tiers;
    }

    /**
     * @param  list<array{user_id: int, from_tier: int, to_tier: int, movement: string, position: int, cohort_size: int}>  $rows
     * @return array<int, array{user_id: int, from_tier: int, to_tier: int, movement: string, position: int, cohort_size: int}>
     */
    private function movements(array $rows): array
    {
        $movements = [];

        foreach ($rows as $row) {
            $movements[$row['user_id']] = $row;
        }

        return $movements;
    }
}
