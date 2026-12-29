<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FoodDiaryWidget extends AbstractService {
    public function render( array $settings = [] ): array {
        if ( ! current_user_can( 'read' ) ) {
            return [];
        }
        $date = current_time( 'Y-m-d' );
        $target_value = get_user_meta( get_current_user_id(), FoodTrackingService::TARGET, true );
        $target = $target_value === '' ? null : (float) $target_value;
        $summary = $this->summary( $this->services->foodTracking()->entries( $date ), $settings, $date, $target );
        $view = $summary['view'];
        $entries = $summary['entries'];
        $totals = $summary['totals'];
        $url = add_query_arg( [ 'date' => $date, 'view' => $view ], home_url( '/cook-app/diary' ) );
        if ( ! $entries ) {
            return [ 'title' => $view === 'planned' ? __( 'No food planned today', 'cook-app' ) : __( 'No food recorded today', 'cook-app' ),
                'text' => __( 'Open your food diary to add a meal.', 'cook-app' ), 'url' => $url ];
        }
        $calories = $totals['values']['calories'];
        $known = ! $totals['missing']['calories'];
        $amount = $calories || $known ? number_format_i18n( $calories, 0 ) . ( $known ? '' : '+' ) : '—';
        $title = sprintf(
            /* translators: %s: daily calories. */
            $view === 'planned' ? __( '%s kcal planned today', 'cook-app' ) : __( '%s kcal eaten today', 'cook-app' ), $amount
        );
        $subtitle = '';
        if ( ! $known ) {
            $subtitle = __( 'Some nutrition is unknown', 'cook-app' );
        } elseif ( $summary['remaining'] !== null ) {
            $remaining = $summary['remaining'];
            /* translators: %s: calories left or over target. */
            $subtitle = sprintf( $remaining >= 0 ? __( '%s kcal left', 'cook-app' ) : __( '%s kcal over target', 'cook-app' ), number_format_i18n( abs( $remaining ), 0 ) );
        }
        $macros = [];
        foreach ( [ 'protein' => __( 'Protein', 'cook-app' ), 'carbs' => __( 'Carbs', 'cook-app' ), 'fat' => __( 'Fat', 'cook-app' ) ] as $key => $label ) {
            $value = $totals['missing'][ $key ] && ! $totals['values'][ $key ] ? '—' : number_format_i18n( $totals['values'][ $key ], 1 ) . ( $totals['missing'][ $key ] ? '+' : '' );
            $macros[] = $label . ' ' . $value . ' g';
        }
        $items = [];
        $slots = array_merge( $this->services->planner()->meal_slots(), [ 'snack' => __( 'Snack / drink', 'cook-app' ) ] );
        foreach ( array_slice( $entries, 0, 3 ) as $entry ) {
            $items[] = [ 'title' => ( $slots[ $entry['slot'] ] ?? '' ) . ' · ' . $entry['name'], 'url' => $url ];
        }
        return [ 'title' => $title, 'subtitle' => $subtitle, 'text' => implode( ' · ', $macros ), 'url' => $url, 'items' => $items ];
    }

    public function summary( array $entries, array $settings, string $date, ?float $target = null ): array {
        $view = ( $settings['view'] ?? '' ) === 'planned' ? 'planned' : 'eaten';
        $entries = array_filter( $entries, function( $entry ) use ( $view, $date ) { return $entry['kind'] === $view && $entry['date'] === $date; } );
        $totals = $this->services->foodTracking()->totals( $entries );
        $remaining = $target !== null && ! $totals['missing']['calories'] ? $target - $totals['values']['calories'] : null;
        return compact( 'view', 'entries', 'totals', 'remaining' );
    }
}
