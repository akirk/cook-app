<?php

use CookApp\FoodNutritionParser;
use CookApp\ServiceContainer;
use PHPUnit\Framework\TestCase;

class FoodTrackingTest extends TestCase {
    public function test_imported_whole_meal_can_be_planned_as_half_a_portion(): void {
        $food = ( new FoodNutritionParser() )->parse( file_get_contents( __DIR__ . '/fixtures/food-fatsecret.html' ), 'https://www.fatsecret.at/Kalorien-Ern%C3%A4hrung/daylicious/high-protein-linsen-bolognese/400' );
        $this->assertSame( 'Daylicious High Protein Linsen Bolognese', $food['name'] );
        $this->assertSame( '400', $food['serving'] );
        $tracking = ( new ServiceContainer() )->foodTracking();
        $nutrition = $tracking->nutrition( $food );
        $this->assertSame( [ 'calories' => 312.0, 'fat' => 8.4, 'saturated_fat' => null, 'carbs' => 33.2, 'sugar' => null, 'protein' => 22.4, 'fiber' => null, 'salt' => null ], $tracking->scale( $nutrition, 0.5 ) );
        $totals = $tracking->totals( [
            [ 'nutrition' => $nutrition, 'quantity' => 1.0 ],
            [ 'nutrition' => $tracking->nutrition( [ 'calories' => '', 'fat' => '0', 'protein' => '3,5' ] ), 'quantity' => 2.0 ],
        ] );
        $this->assertSame( 624.0, $totals['values']['calories'] );
        $this->assertSame( 1, $totals['missing']['calories'] );
        $this->assertSame( 16.8, $totals['values']['fat'] );
        $this->assertSame( 0, $totals['missing']['fat'] );
        $this->assertSame( 51.8, $totals['values']['protein'] );
    }

    public function test_structured_import_keeps_its_basis_and_does_not_confuse_kilojoules_or_milligrams(): void {
        $parser = new FoodNutritionParser();
        $html = '<script type="application/ld+json">{"@graph":[{"@type":"Product","name":"Soup","nutrition":{"servingSize":"100 g","calories":"125 kcal","fatContent":"250 mg","proteinContent":"4.2 g"}}]}</script>';
        $food = $parser->parse( $html, 'https://example.com/soup' );
        $this->assertSame( '100 g', $food['serving'] );
        $this->assertSame( 125.0, $food['calories'] );
        $this->assertArrayNotHasKey( 'fat', $food );
        $this->assertSame( 4.2, $food['protein'] );
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'No supported nutrition data found.' );
        $parser->parse( str_replace( '125 kcal', '523 kJ', $html ), 'https://example.com/soup' );
    }

    public function test_invalid_dates_and_nonpositive_portions_are_rejected(): void {
        $tracking = ( new ServiceContainer() )->foodTracking();
        $this->assertSame( '2026-12-30', $tracking->date( '2026-12-30' ) );
        $this->assertSame( 0.5, $tracking->number( '0,5', true ) );
        foreach ( [ '2026-02-30', 'tomorrow', '' ] as $date ) {
            try {
                $tracking->date( $date );
                $this->fail( 'Invalid date was accepted.' );
            } catch ( InvalidArgumentException $error ) {
                $this->assertSame( 'Choose a valid date.', $error->getMessage() );
            }
        }
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'quantity must be greater than zero' );
        $tracking->number( '0', true );
    }

    public function test_another_users_food_cannot_be_used_or_edited(): void {
        $GLOBALS['cook_app_test_posts'][456] = (object) [ 'ID' => 456, 'post_type' => 'cb-food', 'post_author' => 999, 'post_status' => 'private' ];
        try {
            $this->expectException( InvalidArgumentException::class );
            $this->expectExceptionMessage( 'This food or diary entry is unavailable.' );
            ( new ServiceContainer() )->foodTracking()->owned( 456, 'cb-food' );
        } finally {
            unset( $GLOBALS['cook_app_test_posts'][456] );
        }
    }
}
