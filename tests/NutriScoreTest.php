<?php

use CookApp\NutriScore;
use PHPUnit\Framework\TestCase;

class NutriScoreTest extends TestCase {
    /** @dataProvider category_cases */
    public function test_updated_category_rules( array $nutrition, array $inputs, string $grade, ?int $score ): void {
        $result = ( new NutriScore() )->calculate( $nutrition, $inputs );
        $this->assertSame( $grade, $result['grade'] );
        $this->assertSame( $score, $result['score'] );
    }

    public static function category_cases(): array {
        $nutrition = [ 'calories' => 215, 'fat' => 3, 'saturated_fat' => 0, 'sugar' => 3, 'salt' => 1, 'protein' => 18, 'fiber' => 6 ];
        $inputs = [ 'category' => 'general', 'portion_amount' => 100, 'energy_kj_100' => 900, 'plants_percent' => 0, 'sweeteners' => 'no' ];
        $salty = array_merge( $nutrition, [ 'salt' => 2.4, 'fiber' => 0 ] );
        $drink = array_fill_keys( array_keys( $nutrition ), 0 );
        return [
            'general protein counted below N=11' => [ $nutrition, $inputs, 'A', -4 ],
            'red meat protein capped at two points' => [ $nutrition, array_merge( $inputs, [ 'category' => 'red_meat' ] ), 'B', 1 ],
            'general excludes protein at high N' => [ $salty, $inputs, 'D', 13 ],
            'cheese still counts protein at high N' => [ $salty, array_merge( $inputs, [ 'category' => 'cheese' ] ), 'C', 6 ],
            'olive oil uses saturate energy and ratio' => [ array_merge( $drink, [ 'fat' => 100, 'saturated_fat' => 14 ] ), array_merge( $inputs, [ 'category' => 'fats', 'plants_percent' => 100 ] ), 'B', 0 ],
            'unsweetened zero-energy beverage is B' => [ $drink, array_merge( $inputs, [ 'category' => 'beverage', 'energy_kj_100' => 0 ] ), 'B', 0 ],
            'non-nutritive sweeteners add four points' => [ $drink, array_merge( $inputs, [ 'category' => 'beverage', 'energy_kj_100' => 0, 'sweeteners' => 'yes' ] ), 'C', 4 ],
            'sugary drink' => [ array_merge( $drink, [ 'sugar' => 10.6 ] ), array_merge( $inputs, [ 'category' => 'beverage', 'energy_kj_100' => 180 ] ), 'E', 12 ],
            'plain water is the only A beverage' => [ [], [ 'category' => 'water' ], 'A', null ],
            'exact thresholds do not add points' => [ array_merge( $drink, [ 'saturated_fat' => 1, 'sugar' => 3.4, 'salt' => .2, 'protein' => 2.4, 'fiber' => 3 ] ), array_merge( $inputs, [ 'energy_kj_100' => 335, 'plants_percent' => 40 ] ), 'A', 0 ],
        ];
    }

    public function test_portion_size_is_normalized_and_missing_inputs_are_never_assumed_zero(): void {
        $calculator = new NutriScore();
        $nutrition = [ 'calories' => 624, 'fat' => 16.8, 'saturated_fat' => 6.4, 'sugar' => 10.4, 'salt' => 3.2, 'protein' => 44.8, 'fiber' => 14 ];
        $inputs = [ 'category' => 'general', 'portion_amount' => 400, 'energy_kj_100' => 656, 'plants_percent' => 0 ];
        $result = $calculator->calculate( $nutrition, $inputs );
        $this->assertSame( 'A', $result['grade'] );
        $this->assertSame( 0, $result['score'] );
        $inputs['plants_percent'] = null;
        $result = $calculator->calculate( $nutrition, $inputs );
        $this->assertNull( $result['grade'] );
        $this->assertSame( [ 'plants_percent' ], $result['missing'] );
        $inputs['plants_percent'] = 0;
        unset( $nutrition['saturated_fat'] );
        $result = $calculator->calculate( $nutrition, $inputs );
        $this->assertNull( $result['grade'] );
        $this->assertSame( [ 'saturated_fat' ], $result['missing'] );
    }
}
