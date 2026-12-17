<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ImportService extends AbstractService {
    /** @var array<string,RecipeParser> */
    private array $parsers = [];

    private bool $parsers_loaded = false;

    public function register_parser( string $slug, RecipeParser $parser ) {
        $slug = sanitize_key( $slug );
        if ( $slug === '' ) {
            return new \WP_Error( 'cook_app_invalid_parser_slug', __( 'The parser slug is invalid.', 'cook-app' ) );
        }
        if ( isset( $this->parsers[ $slug ] ) ) {
            return new \WP_Error(
                'cook_app_parser_already_registered',
                // translators: %s: Recipe parser slug.
                sprintf( __( 'A recipe parser is already registered as "%s".', 'cook-app' ), $slug )
            );
        }
        $this->parsers[ $slug ] = $parser;
        return true;
    }

    public function unregister_parser( string $slug ): void {
        unset( $this->parsers[ $slug ] );
    }

    public function get_parser( string $slug ): ?RecipeParser {
        $this->load_parsers();
        return $this->parsers[ $slug ] ?? null;
    }

    /** @return array<string,string> */
    public function get_registered_parsers(): array {
        $this->load_parsers();
        $registered = [];
        foreach ( $this->parsers as $slug => $parser ) {
            $name = $slug;
            if ( defined( get_class( $parser ) . '::NAME' ) ) {
                $name = $parser::NAME;
            }
            $registered[ $slug ] = $name;
        }
        return $registered;
    }

    private function load_parsers(): void {
        if ( $this->parsers_loaded ) {
            return;
        }
        $this->parsers_loaded = true;
        do_action( 'cook_app_load_recipe_parsers', $this );
    }

    /**
     * Shared import flow used by the import form, browser extension, and abilities.
     *
     * @return int|\WP_Error Recipe ID on success.
     */
    public function import_recipe( string $url = '', string $paste = '', string $image_url = '', string $html = '' ) {
        $parsed = $this->parse_recipe_input( $url, $paste, $html );
        if ( is_wp_error( $parsed ) ) {
            return $parsed;
        }

        if ( $image_url !== '' ) {
            $parsed['image_url'] = $image_url;
        }

        return $this->create_recipe_from_parsed( $parsed, $url );
    }

    /**
     * Parse recipe input from captured HTML, URL, or pasted text in priority order.
     *
     * @return array|\WP_Error
     */
    private function parse_recipe_input( string $url = '', string $paste = '', string $html = '' ) {
        if ( $url === '' && trim( $paste ) === '' && trim( $html ) === '' ) {
            return new \WP_Error( 'cookbook_import_empty', __( 'Provide a source URL or pasted recipe text.', 'cook-app' ) );
        }

        $parsed = null;
        if ( $html !== '' ) {
            $parsed = $this->parse_document( $url, 'text/html', $html );
        }
        if ( ! $parsed && $url !== '' ) {
            $parsed = $this->parse_url( $url );
        }
        if ( ! $parsed && trim( $paste ) !== '' ) {
            $parsed = Importer::from_text( $paste );
        }
        if ( ! $parsed ) {
            return new \WP_Error( 'cookbook_import_parse_failed', __( 'Could not parse a recipe from that input.', 'cook-app' ) );
        }

        return $this->services->recipes()->sanitize_parsed_payload( $parsed );
    }

    public function parse_url( string $url ): ?array {
        $document = Importer::fetch_url( $url );
        if ( ! $document ) {
            return null;
        }

        return $this->parse_document( $url, $document['content_type'], $document['content'] );
    }

    public function parse_document( string $url, string $content_type, string $content ): ?array {
        $this->load_parsers();
        $parsers = $this->parsers;
        uasort( $parsers, function ( RecipeParser $first, RecipeParser $second ) use ( $url, $content_type, $content ): int {
            return $second->support_confidence( $url, $content_type, $content )
                <=> $first->support_confidence( $url, $content_type, $content );
        } );

        foreach ( $parsers as $parser ) {
            if ( $parser->support_confidence( $url, $content_type, $content ) <= 0 ) {
                continue;
            }
            $parsed = $parser->parse( $url, $content_type, $content );
            if ( $parsed ) {
                return $parsed;
            }
        }
        return null;
    }

    /**
     * Create a recipe from an already parsed payload.
     *
     * @return int|\WP_Error
     */
    private function create_recipe_from_parsed( array $parsed, string $url = '' ) {
        $title = __( 'Imported recipe', 'cook-app' );
        if ( ! empty( $parsed['title'] ) ) {
            $title = $parsed['title'];
        }

        $post_id = wp_insert_post( [
            'post_type'    => App::POST_TYPE,
            'post_status'  => 'publish',
            'post_title'   => $title,
            'post_content' => $parsed['description'] ?? '',
            'post_author'  => get_current_user_id(),
        ], true );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        $this->services->recipes()->apply_parsed_payload( (int) $post_id, $parsed, $url, false );
        return (int) $post_id;
    }

    public function handle_import(): void {
        if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'cook-app' ), 403 );
        }
        check_admin_referer( 'cookbook_import' );

        $url   = isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : '';
        // $paste is HTML-ish recipe text; sanitize via wp_kses_post which preserves line breaks.
        $paste = isset( $_POST['paste'] ) ? wp_kses_post( wp_unslash( $_POST['paste'] ) ) : '';

        $image_url = isset( $_POST['image_url'] ) ? esc_url_raw( wp_unslash( $_POST['image_url'] ) ) : '';
        $existing = $url !== '' ? $this->services->recipes()->find_recipe_by_source_url( $url ) : null;
        if ( $existing ) {
            wp_safe_redirect( home_url( '/' . $this->get_url_path() . '/recipe/' . $existing->ID ) );
            exit;
        }

        $post_id = $this->import_recipe( $url, $paste, $image_url );
        if ( is_wp_error( $post_id ) && in_array( $post_id->get_error_code(), [ 'cookbook_import_empty', 'cookbook_import_parse_failed' ], true ) ) {
            $this->redirect_import_parse_error( $url );
        }
        if ( is_wp_error( $post_id ) ) {
            wp_die( esc_html( $post_id->get_error_message() ) );
        }

        wp_safe_redirect( home_url( '/' . $this->get_url_path() . '/recipe/' . $post_id . '/edit' ) );
        exit;
    }

    /**
     * Re-fetch a recipe from its stored source URL and overwrite parsed fields.
     *
     * Only fields the parser actually returned are touched, so that a partial
     * parse (e.g. missing prep_time) doesn't clobber the recipe's existing data.
     * Notes and taxonomy assignments are always left alone.
     */
    public function handle_refetch(): void {
        if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'cook-app' ), 403 );
        }
        check_admin_referer( 'cookbook_refetch' );

        $id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        $post = $id ? get_post( $id ) : null;
        if ( ! $post || $post->post_type !== App::POST_TYPE ) {
            wp_die( esc_html__( 'Recipe not found.', 'cook-app' ), 404 );
        }
        $url = (string) get_post_meta( $id, App::META_SOURCE_URL, true );
        if ( $url === '' || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
            wp_safe_redirect( home_url( '/' . $this->get_url_path() . '/recipe/' . $id . '?refetch=no_url' ) );
            exit;
        }

        $parsed = $this->parse_recipe_input( $url );
        if ( is_wp_error( $parsed ) ) {
            wp_safe_redirect( home_url( '/' . $this->get_url_path() . '/recipe/' . $id . '?refetch=parse_error' ) );
            exit;
        }

        $update = [ 'ID' => $id ];
        if ( ! empty( $parsed['title'] ) ) {
            $update['post_title'] = $parsed['title'];
        }
        if ( ! empty( $parsed['description'] ) ) {
            $update['post_content'] = $parsed['description'];
        }
        if ( count( $update ) > 1 ) {
            wp_update_post( $update );
        }

        $this->services->recipes()->apply_parsed_payload( $id, $parsed, $url, true );

        wp_safe_redirect( home_url( '/' . $this->get_url_path() . '/recipe/' . $id . '?refetch=ok' ) );
        exit;
    }

    /**
     * Friends browser-extension integration.
     *
     * Adds a "Save to Recipes" action to the Friends extension popup. When the
     * user clicks it, the extension POSTs the current page's HTML to our
     * endpoint with the URL as a query arg. We parse it server-side using the
     * same Importer used for the manual import form.
     *
     * @see https://github.com/akirk/friends-browser-extension/
     */
    public function register_browser_extension_action( $actions, $current_user = null, $context = null ) {
        if ( ! is_array( $actions ) ) $actions = [];

        $browser_key = is_array( $context ) && isset( $context['browser_extension_key'] )
            ? sanitize_text_field( (string) $context['browser_extension_key'] )
            : '';
        if ( $browser_key === '' || ! method_exists( '\\Friends\\REST', 'rest_extension_action' ) ) {
            return $actions;
        }

        $actions[] = $this->extension_action(
            rest_url( 'friends/v1/extension/action' ),
            [ 'action' => 'cook_app_save_recipe', 'key' => $browser_key ]
        );
        return $actions;
    }

    private function extension_action( string $endpoint, array $auth ): array {
        return [
            'id'               => 'cook-app-save-recipe',
            'name'             => __( 'Save as Recipe', 'cook-app' ),
            'url'              => $endpoint,
            'method'           => 'POST',
            'run'              => 'inline',
            'progress_message' => __( 'Saving recipe...', 'cook-app' ),
            'success_message'  => __( 'Recipe saved.', 'cook-app' ),
            'fields'           => $auth + [
                'url'    => '{current_url}',
                'html'   => '{page_html}',
            ],
            'category'         => __( 'Recipes', 'cook-app' ),
        ];
    }

    // Saved blummlets outlive a WP nonce. The signature binds this action to
    // the site and user. A valid WordPress login is still required on every POST.
    private function blummy_signature(): string {
        return wp_hash( 'cook_app_blummy_save:' . get_current_blog_id() . ':' . get_current_user_id(), 'nonce' );
    }

    public function blummy_url(): string {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return '';
        }
        $action = $this->extension_action(
            admin_url( 'admin-ajax.php' ),
            [ 'action' => 'cook_app_blummy_save', 'signature' => $this->blummy_signature() ]
        );
        return 'https://blummy.com/#add=' . rawurlencode( wp_json_encode( $action ) );
    }

    public function ajax_blummy_save(): void {
        if ( ! is_user_logged_in() ) {
            wp_send_json( [ 'success' => false, 'message' => __( 'Sign in to your WordPress site and try again.', 'cook-app' ) ], 401 );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verify the persistent action signature below.
        $signature = isset( $_POST['signature'] ) ? sanitize_text_field( wp_unslash( $_POST['signature'] ) ) : '';
        if ( ! hash_equals( $this->blummy_signature(), $signature ) ) {
            wp_send_json( [ 'success' => false, 'message' => __( 'Open your recipe collection and choose Add to Blummy again.', 'cook-app' ) ], 403 );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Signature checked above. The importer handles the URL and raw page HTML.
        $result = $this->save_extension_capture( wp_unslash( $_POST['url'] ?? '' ), wp_unslash( $_POST['html'] ?? '' ) );
        if ( is_wp_error( $result ) ) {
            wp_send_json( [ 'success' => false, 'message' => $result->get_error_message() ], $result->get_error_data()['status'] ?? 400 );
        }
        // Blummy prefers edit_url when present. Its View recipe link should open the recipe.
        unset( $result['edit_url'] );
        wp_send_json( $result );
    }

    public function handle_extension_save( $response, \WP_REST_Request $request, \WP_User $current_user, $context ) {
        if ( null !== $response ) {
            return $response;
        }
        return $this->save_extension_capture( wp_unslash( $request->get_param( 'url' ) ), wp_unslash( $request->get_param( 'html' ) ) );
    }

    private function save_extension_capture( $url, $html ) {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return new \WP_Error(
                'cookbook_extension_not_allowed',
                __( 'You are not allowed to save recipes.', 'cook-app' ),
                [ 'status' => 403 ]
            );
        }

        $url = esc_url_raw( (string) $url );
        // Importer::from_html needs the original page markup to extract JSON-LD.
        $html = (string) $html;
        $existing = $url !== '' ? $this->services->recipes()->find_recipe_by_source_url( $url ) : null;
        if ( $existing ) {
            return [
                'success'    => true,
                'created'    => false,
                'message'    => __( 'This recipe is already saved.', 'cook-app' ),
                'url'        => home_url( '/' . $this->get_url_path() . '/recipe/' . $existing->ID ),
                'edit_url'   => home_url( '/' . $this->get_url_path() . '/recipe/' . $existing->ID . '/edit' ),
                'link_label' => __( 'View recipe', 'cook-app' ),
            ];
        }

        $post_id = $this->import_recipe( $url, '', '', $html );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        return [
            'success'    => true,
            'created'    => true,
            'message'    => __( 'Recipe saved.', 'cook-app' ),
            'url'        => home_url( '/' . $this->get_url_path() . '/recipe/' . $post_id ),
            'edit_url'   => home_url( '/' . $this->get_url_path() . '/recipe/' . $post_id . '/edit' ),
            'link_label' => __( 'View recipe', 'cook-app' ),
        ];
    }

    public function ajax_lookup_source_url(): void {
        if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( [ 'message' => __( 'Not allowed.', 'cook-app' ) ], 403 );
        }
        check_ajax_referer( 'cookbook_import' );
        $url = isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : '';
        if ( $url === '' ) {
            wp_send_json_success( [ 'exists' => false ] );
        }

        $recipe = $this->services->recipes()->find_recipe_by_source_url( $url );
        if ( ! $recipe ) {
            wp_send_json_success( [ 'exists' => false ] );
        }

        wp_send_json_success( [
            'exists' => true,
            'recipe' => [
                'id'       => (int) $recipe->ID,
                'title'    => get_the_title( $recipe ),
                'view_url' => home_url( '/' . $this->get_url_path() . '/recipe/' . $recipe->ID ),
            ],
        ] );
    }

    public function ajax_parse_url(): void {
        if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( [ 'message' => __( 'Not allowed.', 'cook-app' ) ], 403 );
        }
        check_ajax_referer( 'cookbook_import' );
        $url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
        if ( $url === '' ) {
            wp_send_json_error( [ 'message' => __( 'Missing URL.', 'cook-app' ) ] );
        }
        $parsed = $this->parse_recipe_input( $url );
        if ( is_wp_error( $parsed ) ) {
            wp_send_json_error( [ 'message' => __( 'Could not parse a recipe from that URL.', 'cook-app' ) ] );
        }
        wp_send_json_success( $parsed );
    }

    public function ajax_parse_text(): void {
        if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( [ 'message' => __( 'Not allowed.', 'cook-app' ) ], 403 );
        }
        check_ajax_referer( 'cookbook_import' );
        $paste = isset( $_POST['paste'] ) ? wp_kses_post( wp_unslash( $_POST['paste'] ) ) : '';
        if ( trim( $paste ) === '' ) {
            wp_send_json_error( [ 'message' => __( 'Paste recipe text to preview it.', 'cook-app' ) ] );
        }
        $parsed = $this->parse_recipe_input( '', $paste );
        if ( is_wp_error( $parsed ) ) {
            wp_send_json_error( [ 'message' => __( 'No ingredients or instructions detected yet.', 'cook-app' ) ] );
        }
        wp_send_json_success( $parsed );
    }

    private function redirect_import_parse_error( string $source_url = '' ): void {
        $args = [ 'error' => 'parse' ];
        if ( $source_url !== '' ) {
            $args['source_url'] = $source_url;
        }
        wp_safe_redirect( add_query_arg( $args, home_url( '/' . $this->get_url_path() . '/import' ) ) );
        exit;
    }
}
