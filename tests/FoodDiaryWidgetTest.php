<?php

use CookApp\ServiceContainer;
use PHPUnit\Framework\TestCase;

class FoodDiaryWidgetTest extends TestCase {
    public function test_today_widget_separates_planned_from_eaten_and_marks_incomplete_totals(): void {
        $services = new ServiceContainer();
        $nutrition = $services->foodTracking()->nutrition( [ 'calories' => 624, 'fat' => 16.8, 'carbs' => 66.4, 'protein' => 44.8 ] );
        $eaten = [ 'date' => '2026-12-29', 'kind' => 'eaten', 'quantity' => 1.0, 'nutrition' => $nutrition, 'name' => 'Lentil bolognese', 'slot' => 'lunch' ];
        $planned = array_merge( $eaten, [ 'kind' => 'planned', 'quantity' => 0.5 ] );
        $widget = $services->foodDiaryWidget();
        $summary = $widget->summary( [ $eaten, $planned ], [], '2026-12-29', 2000 );
        $this->assertSame( 624.0, $summary['totals']['values']['calories'] );
        $this->assertSame( 1376.0, $summary['remaining'] );
        $this->assertCount( 1, $summary['entries'] );
        $this->assertSame( 'eaten', $summary['view'] );
        $summary = $widget->summary( [ $eaten, $planned ], [ 'view' => 'planned' ], '2026-12-29', 2000 );
        $this->assertSame( 312.0, $summary['totals']['values']['calories'] );
        $this->assertSame( 1688.0, $summary['remaining'] );
        $unknown = array_merge( $eaten, [ 'nutrition' => $services->foodTracking()->nutrition( [] ) ] );
        $summary = $widget->summary( [ $eaten, $unknown ], [], '2026-12-29', 2000 );
        $this->assertSame( 624.0, $summary['totals']['values']['calories'] );
        $this->assertSame( 1, $summary['totals']['missing']['calories'] );
        $this->assertNull( $summary['remaining'] );
        $this->assertSame( [], $widget->summary( [ $planned ], [], '2026-12-29' )['entries'] );
    }
}
