<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped by the flash-message renderer.

/** Open Food Facts product data behind Shelfpedia's barcode URLs. */
class FoodProductImporter {
    public function barcode( string $url ): string {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || strtolower( $parts['host'] ?? '' ) !== 'shelfpedia.com' ) {
            return '';
        }
        return preg_match( '#/produkt/(\d{8,14})(?:-|/)#', $parts['path'] ?? '', $match ) ? $match[1] : '';
    }

    public function parse( array $response, string $url ): array {
        $product = $response['product'] ?? [];
        if ( ( $response['status'] ?? 0 ) !== 1 || ! is_array( $product ) || empty( $product['product_name'] ) || empty( $product['nutriments'] ) ) {
            throw new \InvalidArgumentException( __( 'No food data found for this barcode.', 'cook-app' ) );
        }
        $n = $product['nutriments'];
        $quantity = $product['product_quantity'] ?? null;
        $unit = $product['product_quantity_unit'] ?? '';
        $amount = is_numeric( $quantity ) && $quantity > 0 && in_array( $unit, [ 'g', 'ml' ], true ) ? (float) $quantity : 100.0;
        $source = 'https://world.openfoodfacts.org/product/' . rawurlencode( $response['code'] ?? '' );
        $result = [
            'name' => trim( ( $product['brands'] ?? '' ) . ' ' . $product['product_name'] ),
            'serving' => $amount === 100.0 ? ( $unit === 'ml' ? '100 ml' : '100 g' ) : (string) $amount . ' ' . $unit,
            'source_url' => $url, 'data_source_url' => $source,
            'image_url' => $product['image_front_url'] ?? '',
            'image_credit' => 'Open Food Facts contributors, CC BY-SA',
            'score' => [ 'portion_amount' => $amount, 'category' => '', 'plants_percent' => null, 'sweeteners' => '', 'energy_kj_100' => $n['energy-kj_100g'] ?? null ],
        ];
        foreach ( [ 'energy-kcal' => 'calories', 'fat' => 'fat', 'saturated-fat' => 'saturated_fat', 'carbohydrates' => 'carbs', 'sugars' => 'sugar', 'fiber' => 'fiber', 'proteins' => 'protein', 'salt' => 'salt' ] as $key => $field ) {
            $result[ $field ] = isset( $n[ $key . '_100g' ] ) && is_numeric( $n[ $key . '_100g' ] ) ? round( $n[ $key . '_100g' ] * $amount / 100, 4 ) : null;
        }
        // Explicit category flags may be used, but missing ingredient percentages stay unknown.
        $score = $product['nutriscore_data'] ?? [];
        if ( is_array( $score ) && ! array_diff( [ 'is_water', 'is_beverage', 'is_cheese', 'is_fat_oil_nuts_seeds', 'is_red_meat_product' ], array_keys( $score ) ) ) {
            $result['score']['category'] = ! empty( $score['is_water'] ) ? 'water'
                : ( ! empty( $score['is_beverage'] ) ? 'beverage'
                : ( ! empty( $score['is_cheese'] ) ? 'cheese'
                : ( ! empty( $score['is_fat_oil_nuts_seeds'] ) ? 'fats'
                : ( ! empty( $score['is_red_meat_product'] ) ? 'red_meat' : 'general' ) ) ) );
        }
        $plants = $n['fruits-vegetables-legumes_100g'] ?? null;
        if ( is_numeric( $plants ) ) {
            $result['score']['plants_percent'] = (float) $plants;
        }
        return $result;
    }
}
