<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Updated (2023) Nutri-Score rules, published by Santé publique France in March 2025.
 * https://www.santepubliquefrance.fr/sites/default/files/rdd/document/FAQ-updatedAlgo-V11.pdf
 * Inputs are declared portion values, converted to 100 g / 100 ml without rounding.
 */
class NutriScore {
    public function categories(): array {
        return [
            'general' => __( 'Food / prepared meal', 'cook-app' ),
            'cheese' => __( 'Cheese', 'cook-app' ),
            'red_meat' => __( 'Red meat / red-meat product', 'cook-app' ),
            'fats' => __( 'Fats, oils, nuts and seeds', 'cook-app' ),
            'beverage' => __( 'Beverage (including milk)', 'cook-app' ),
            'water' => __( 'Plain water', 'cook-app' ),
            'excluded' => __( 'Not eligible (e.g. alcohol or infant food)', 'cook-app' ),
        ];
    }

    public function calculate( array $nutrition, array $inputs ): array {
        $type = $inputs['category'] ?? '';
        $result = [ 'grade' => null, 'score' => null, 'missing' => [], 'version' => '2023' ];
        if ( $type === 'excluded' ) {
            return $result;
        }
        if ( ! isset( $this->categories()[ $type ] ) ) {
            $result['missing'][] = 'category';
        }
        if ( $type === 'water' ) {
            return array_merge( $result, [ 'grade' => 'A' ] );
        }
        if ( empty( $inputs['portion_amount'] ) ) {
            $result['missing'][] = 'portion_amount';
        }
        if ( ! isset( $inputs['plants_percent'] ) ) {
            $result['missing'][] = 'plants_percent';
        }
        $required = [ 'saturated_fat', 'sugar', 'salt', 'fiber', 'protein' ];
        if ( ! isset( $inputs['energy_kj_100'] ) ) {
            $required[] = 'calories';
        }
        if ( $type === 'fats' ) {
            $required[] = 'fat';
        }
        foreach ( $required as $key ) {
            if ( ! isset( $nutrition[ $key ] ) ) {
                $result['missing'][] = $key;
            }
        }
        if ( $type === 'beverage' && ! in_array( $inputs['sweeteners'] ?? '', [ 'yes', 'no' ], true ) ) {
            $result['missing'][] = 'sweeteners';
        }
        if ( $result['missing'] ) {
            return $result;
        }
        $factor = 100 / $inputs['portion_amount'];
        $sat = $nutrition['saturated_fat'] * $factor;
        $sugar = $nutrition['sugar'] * $factor;
        $salt = $nutrition['salt'] * $factor;
        $fiber = $nutrition['fiber'] * $factor;
        $protein = $nutrition['protein'] * $factor;
        $energy = $inputs['energy_kj_100'] ?? $nutrition['calories'] * $factor * 4.184;
        $plants = $inputs['plants_percent'];
        $salt_points = $this->points( $salt, [ .2, .4, .6, .8, 1, 1.2, 1.4, 1.6, 1.8, 2, 2.2, 2.4, 2.6, 2.8, 3, 3.2, 3.4, 3.6, 3.8, 4 ] );
        $fiber_points = $this->points( $fiber, [ 3, 4.1, 5.2, 6.3, 7.4 ] );
        $protein_points = $this->points( $protein, [ 2.4, 4.8, 7.2, 9.6, 12, 14, 17 ] );
        $plants_points = $plants > 80 ? 5 : ( $plants > 60 ? 2 : ( $plants > 40 ? 1 : 0 ) );
        if ( $type === 'beverage' ) {
            $negative = $this->points( $energy, [ 30, 90, 150, 210, 240, 270, 300, 330, 360, 390 ] )
                + $this->points( $sugar, [ .5, 2, 3.5, 5, 6, 7, 8, 9, 10, 11 ] )
                + $this->points( $sat, range( 1, 10 ) ) + $salt_points
                + ( $inputs['sweeteners'] === 'yes' ? 4 : 0 );
            $protein_points = $this->points( $protein, [ 1.2, 1.5, 1.8, 2.1, 2.4, 2.7, 3 ] );
            $plants_points = $plants > 80 ? 6 : ( $plants > 60 ? 4 : ( $plants > 40 ? 2 : 0 ) );
            $score = $negative - $fiber_points - $protein_points - $plants_points;
            $grade = $score <= 2 ? 'B' : ( $score <= 6 ? 'C' : ( $score <= 9 ? 'D' : 'E' ) );
        } else {
            $energy_points = $this->points( $energy, [ 335, 670, 1005, 1340, 1675, 2010, 2345, 2680, 3015, 3350 ] );
            $sat_points = $this->points( $sat, range( 1, 10 ) );
            if ( $type === 'fats' ) {
                $energy_points = $this->points( $sat * 37, [ 120, 240, 360, 480, 600, 720, 840, 960, 1080, 1200 ] );
                $fat = $nutrition['fat'] * $factor;
                $sat_points = $this->points( $fat > 0 ? $sat / $fat * 100 : 0, [ 10, 16, 22, 28, 34, 40, 46, 52, 58, 64 ], true );
            }
            $negative = $energy_points + $sat_points + $salt_points
                + $this->points( $sugar, [ 3.4, 6.8, 10, 14, 17, 20, 24, 27, 31, 34, 37, 41, 44, 48, 51 ] );
            if ( $type === 'red_meat' ) {
                $protein_points = min( 2, $protein_points );
            }
            if ( $type !== 'cheese' && $negative >= ( $type === 'fats' ? 7 : 11 ) ) {
                $protein_points = 0;
            }
            $score = $negative - $fiber_points - $protein_points - $plants_points;
            $grade = $score <= ( $type === 'fats' ? -6 : 0 ) ? 'A' : ( $score <= 2 ? 'B' : ( $score <= 10 ? 'C' : ( $score <= 18 ? 'D' : 'E' ) ) );
        }
        return array_merge( $result, compact( 'grade', 'score' ) );
    }

    private function points( float $value, array $thresholds, bool $inclusive = false ): int {
        $points = 0;
        foreach ( $thresholds as $threshold ) {
            if ( $inclusive ? $value >= $threshold : $value > $threshold ) {
                $points++;
            }
        }
        return $points;
    }
}
