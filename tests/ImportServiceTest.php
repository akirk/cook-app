<?php

use CookApp\ImportService;
use CookApp\ServiceContainer;
use CookApp\RecipeParser;
use CookApp\JsonLdRecipeParser;
use CookApp\MicrodataRecipeParser;
use CookApp\RdfaRecipeParser;
use PHPUnit\Framework\TestCase;

class ImportServiceTest extends TestCase {
    public function test_blummy_configuration_requires_edit_access_and_a_signed_capture(): void {
        $imports = ( new ServiceContainer() )->imports();
        $caps = $GLOBALS['cook_app_test_user_caps'] ?? [];
        $logged_in = $GLOBALS['cook_app_test_user_logged_in'] ?? false;
        $post = $_POST;
        try {
            $GLOBALS['cook_app_test_user_logged_in'] = true;
            $GLOBALS['cook_app_test_user_caps'] = [];
            $this->assertSame( '', $imports->blummy_url() );
            $GLOBALS['cook_app_test_user_caps']['edit_posts'] = true;
            $link = $imports->blummy_url();
            $this->assertStringStartsWith( 'https://blummy.com/#add=', $link );
            $action = json_decode( rawurldecode( explode( '#add=', $link )[1] ), true );
            $this->assertSame( admin_url( 'admin-ajax.php' ), $action['url'] );
            $this->assertSame( 'inline', $action['run'] );
            $this->assertSame( 'cook_app_blummy_save', $action['fields']['action'] );
            $this->assertSame( '{page_html}', $action['fields']['html'] );
            $this->assertSame( '{current_url}', $action['fields']['url'] );
            $this->assertArrayNotHasKey( 'key', $action['fields'] );
            $this->assertNotEmpty( $action['fields']['signature'] );

            $_POST = $action['fields'];
            $_POST['signature'] .= 'changed';
            $this->expectException( RuntimeException::class );
            $this->expectExceptionCode( 403 );
            $imports->ajax_blummy_save();
        } finally {
            $_POST = $post;
            $GLOBALS['cook_app_test_user_caps'] = $caps;
            $GLOBALS['cook_app_test_user_logged_in'] = $logged_in;
        }
    }

    public function test_cook_tonight_rejects_an_invalid_date_before_importing(): void {
        $imports = ( new ServiceContainer() )->imports();
        $caps = $GLOBALS['cook_app_test_user_caps'] ?? [];
        $logged_in = $GLOBALS['cook_app_test_user_logged_in'] ?? false;
        $post = $_POST;
        try {
            $GLOBALS['cook_app_test_user_logged_in'] = true;
            $GLOBALS['cook_app_test_user_caps'] = [ 'edit_posts' => true ];
            $action = json_decode( rawurldecode( explode( '#add=', $imports->blummy_url( true ) )[1] ), true );
            $_POST = $action['fields'] + [ 'date' => '2026-02-30' ];
            $this->expectException( RuntimeException::class );
            $this->expectExceptionCode( 400 );
            $this->expectExceptionMessage( 'Choose a dinner date.' );
            $imports->ajax_blummy_save();
        } finally {
            $_POST = $post;
            $GLOBALS['cook_app_test_user_caps'] = $caps;
            $GLOBALS['cook_app_test_user_logged_in'] = $logged_in;
        }
    }

    public function test_bundled_parser_registers_through_parser_hook(): void {
        $imports = ( new ReflectionClass( ImportService::class ) )->newInstanceWithoutConstructor();

        $this->assertSame(
            JsonLdRecipeParser::NAME,
            $imports->get_registered_parsers()[ JsonLdRecipeParser::SLUG ]
        );
        $this->assertArrayHasKey( MicrodataRecipeParser::SLUG, $imports->get_registered_parsers() );
        $this->assertArrayHasKey( RdfaRecipeParser::SLUG, $imports->get_registered_parsers() );
    }

    public function test_registered_parser_can_handle_a_document(): void {
        $imports = ( new ReflectionClass( ImportService::class ) )->newInstanceWithoutConstructor();
        $parser = new class() extends RecipeParser {
            public function support_confidence( string $url, string $content_type, string $content ): int {
                if ( str_contains( $content, 'custom-recipe' ) ) {
                    return 100;
                }
                return 0;
            }

            public function parse( string $url, string $content_type, string $content ): ?array {
                return [ 'title' => 'Extension Recipe' ];
            }
        };

        $this->assertTrue( $imports->register_parser( 'extension', $parser ) );
        $this->assertSame(
            'Extension Recipe',
            $imports->parse_document( 'https://example.com', 'text/html', '<custom-recipe>')['title']
        );
        $this->assertSame( 'extension', array_key_first( $imports->get_registered_parsers() ) );
    }
}
