<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions become escaped flash messages, never raw output.

/** Read nutrition without executing page scripts or guessing a missing serving basis. */
class FoodNutritionParser {
    public function parse( string $html, string $url ): array {
        $previous = libxml_use_internal_errors( true );
        $dom = new \DOMDocument();
        $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );
        $xpath = new \DOMXPath( $dom );
        foreach ( $xpath->query( '//script[@type="application/ld+json"]' ) as $script ) {
            $result = $this->structured( json_decode( $script->textContent, true ) );
            if ( $result ) {
                return array_merge( $result, [ 'source_url' => $url ] );
            }
        }
        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
        if ( preg_match( '/(^|\.)fatsecret\.[a-z.]+$/', $host ) ) {
            $result = [ 'name' => '', 'serving' => '', 'source_url' => $url ];
            $heading = $xpath->query( '//h1' )->item( 0 );
            if ( $heading ) {
                $brand = $xpath->query( '//h2[contains(@class,"manufacturer")]' )->item( 0 );
                $result['name'] = trim( ( $brand ? $brand->textContent . ' ' : '' ) . $heading->textContent );
            }
            $fields = [ 'Kal' => 'calories', 'Fett' => 'fat', 'Kohlh' => 'carbs', 'Eiw' => 'protein' ];
            foreach ( $xpath->query( '//td[contains(concat(" ",normalize-space(@class)," ")," fact ")]' ) as $cell ) {
                $label = $xpath->query( './/*[contains(@class,"factTitle")]', $cell )->item( 0 );
                $value = $xpath->query( './/*[contains(@class,"factValue")]', $cell )->item( 0 );
                if ( $label && $value && isset( $fields[ trim( $label->textContent ) ] ) ) {
                    $result[ $fields[ trim( $label->textContent ) ] ] = $this->number( $value->textContent );
                }
            }
            $text = $dom->textContent;
            if ( preg_match( '/Es sind\s+[\d,.]+\s+Kalorien in\s+([^\.\r\n]+)[.]/u', $text, $match ) ) {
                $result['serving'] = trim( $match[1] );
                if ( is_numeric( $result['serving'] ) ) {
                    /* translators: %s: portion label from the source page. */
                    $result['serving'] = sprintf( __( '1 portion (%s)', 'cook-app' ), $result['serving'] );
                }
            }
            if ( $result['name'] !== '' && isset( $result['calories'] ) ) {
                return $result;
            }
        }
        throw new \InvalidArgumentException( __( 'No supported nutrition data found. Enter the label values manually.', 'cook-app' ) );
    }

    private function structured( $node ): array {
        if ( ! is_array( $node ) ) {
            return [];
        }
        if ( ! empty( $node['name'] ) && is_string( $node['name'] ) && isset( $node['nutrition'] ) && is_array( $node['nutrition'] ) ) {
            $nutrition = $node['nutrition'];
            $result = [ 'name' => (string) $node['name'], 'serving' => ( is_scalar( $nutrition['servingSize'] ?? null ) ? (string) $nutrition['servingSize'] : '' ) ];
            foreach ( [ 'calories' => 'calories', 'fatContent' => 'fat', 'carbohydrateContent' => 'carbs', 'proteinContent' => 'protein', 'fiberContent' => 'fiber', 'sugarContent' => 'sugar' ] as $source => $field ) {
                if ( isset( $nutrition[ $source ] ) && is_scalar( $nutrition[ $source ] ) ) {
                    $value = (string) $nutrition[ $source ];
                    // kJ and mg are different units; never silently treat them as kcal or grams.
                    if ( preg_match( '/(kj|mg)\b/i', $value ) ) {
                        continue;
                    }
                    $result[ $field ] = $this->number( $value );
                }
            }
            if ( isset( $result['calories'] ) ) {
                return $result;
            }
        }
        foreach ( $node as $child ) {
            $result = $this->structured( $child );
            if ( $result ) {
                return $result;
            }
        }
        return [];
    }

    private function number( string $value ): ?float {
        return preg_match( '/\d+(?:[.,]\d+)?/', $value, $match ) ? (float) str_replace( ',', '.', $match[0] ) : null;
    }
}
