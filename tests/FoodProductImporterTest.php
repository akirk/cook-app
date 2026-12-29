<?php

use CookApp\FoodProductImporter;
use CookApp\ServiceContainer;
use PHPUnit\Framework\TestCase;

class FoodProductImporterTest extends TestCase {
    public function test_shelfpedia_barcode_import_preserves_one_package_and_unknown_ingredient_share(): void {
        $url = 'https://shelfpedia.com/de-de/produkt/4070757289146-high-protein-linsen-bolognese/';
        $importer = new FoodProductImporter();
        $this->assertSame( '4070757289146', $importer->barcode( $url ) );
        $this->assertSame( '', $importer->barcode( 'https://example.com/produkt/4070757289146-food/' ) );
        $result = $importer->parse( json_decode( file_get_contents( __DIR__ . '/fixtures/food-openfoodfacts.json' ), true ), $url );
        $this->assertSame( 'Daylicious High Protein Linsen Bolognese', $result['name'] );
        $this->assertSame( '400 g', $result['serving'] );
        $this->assertSame( 624.0, $result['calories'] );
        $this->assertSame( 6.4, $result['saturated_fat'] );
        $this->assertSame( 10.4, $result['sugar'] );
        $this->assertSame( 3.2, $result['salt'] );
        $this->assertNull( $result['score']['plants_percent'] );
        $this->assertSame( 'general', $result['score']['category'] );
        $this->assertSame( 'https://world.openfoodfacts.org/product/4070757289146', $result['data_source_url'] );
        $this->assertSame( 'https://images.openfoodfacts.org/images/products/407/075/728/9146/front_en.3.400.jpg', $result['image_url'] );
        $tracking = ( new ServiceContainer() )->foodTracking();
        $half = $tracking->scale( $tracking->nutrition( $result ), 0.5 );
        $this->assertSame( 3.2, $half['saturated_fat'] );
        $this->assertSame( 5.2, $half['sugar'] );
    }
}
