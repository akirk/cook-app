<?php
/**
 * PHPUnit bootstrap — stubs the small slice of WordPress that Importer + Units rely on,
 * defines ABSPATH so the plugin's direct-access guards don't exit, and loads the
 * classes under test that do not depend on App's autoloaded services.
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    function wp_strip_all_tags( $text ) {
        $text = preg_replace( '#<(script|style)[^>]*>.*?</\\1>#si', '', (string) $text );
        return trim( strip_tags( $text ) );
    }
}
if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $thing ) { return false; }
}
if ( ! function_exists( 'absint' ) ) {
    function absint( $value ) { return abs( (int) $value ); }
}
if ( ! function_exists( 'admin_url' ) ) {
    function admin_url( $path = '' ) { return 'https://example.com/wp-admin/' . $path; }
}
if ( ! function_exists( 'get_current_blog_id' ) ) {
    function get_current_blog_id() { return 1; }
}
if ( ! function_exists( 'get_current_user_id' ) ) {
    function get_current_user_id() { return 7; }
}
if ( ! function_exists( 'wp_hash' ) ) {
    function wp_hash( $data, $scheme = 'auth' ) { return hash_hmac( 'sha256', $data, $scheme ); }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data ) { return json_encode( $data ); }
}
if ( ! function_exists( 'wp_unslash' ) ) {
    function wp_unslash( $data ) { return stripslashes( $data ); }
}
if ( ! function_exists( 'wp_send_json' ) ) {
    function wp_send_json( $data, $status = null ) { throw new RuntimeException( $data['message'], (int) $status ); }
}
if ( ! function_exists( 'is_user_logged_in' ) ) {
    function is_user_logged_in() { return ! empty( $GLOBALS['cook_app_test_user_logged_in'] ); }
}
if ( ! function_exists( 'current_user_can' ) ) {
    function current_user_can( $capability, ...$args ) {
        $key = $capability;
        if ( $args ) {
            $key .= ':' . implode( ':', array_map( 'strval', $args ) );
        }
        return ! empty( $GLOBALS['cook_app_test_user_caps'][ $key ] )
            || ! empty( $GLOBALS['cook_app_test_user_caps'][ $capability ] );
    }
}
if ( ! function_exists( 'get_post' ) ) {
    function get_post( $post_id ) { return $GLOBALS['cook_app_test_posts'][ (int) $post_id ] ?? null; }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $text ) {
        return trim( wp_strip_all_tags( (string) $text ) );
    }
}
if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
}
if ( ! function_exists( 'do_action' ) ) {
    $GLOBALS['cook_app_test_actions'] = [];
    function add_action( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
        $GLOBALS['cook_app_test_actions'][ $hook_name ][ $priority ][] = [
            'callback'      => $callback,
            'accepted_args' => $accepted_args,
        ];
        return true;
    }
    function do_action( $hook_name, ...$args ) {
        $callbacks = $GLOBALS['cook_app_test_actions'][ $hook_name ] ?? [];
        ksort( $callbacks );
        foreach ( $callbacks as $priority_callbacks ) {
            foreach ( $priority_callbacks as $registered ) {
                call_user_func_array( $registered['callback'], array_slice( $args, 0, $registered['accepted_args'] ) );
            }
        }
    }
}
if ( ! function_exists( 'plugin_dir_path' ) ) {
    function plugin_dir_path( $file ) { return trailingslashit( dirname( $file ) ); }
}
if ( ! function_exists( 'plugin_dir_url' ) ) {
    function plugin_dir_url( $file ) { return 'https://example.com/wp-content/plugins/cook-app/'; }
}
if ( ! function_exists( 'trailingslashit' ) ) {
    function trailingslashit( $value ) { return rtrim( $value, '/\\' ) . '/'; }
}
if ( ! function_exists( 'register_activation_hook' ) ) {
    function register_activation_hook( $file, $callback ) {}
}
if ( ! function_exists( 'register_deactivation_hook' ) ) {
    function register_deactivation_hook( $file, $callback ) {}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
    function wp_kses_post( $text ) { return (string) $text; }
}
if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = 'default' ) { return $text; }
}
if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
}
if ( ! function_exists( '_n' ) ) {
    function _n( $single, $plural, $number, $domain = 'default' ) { return (int) $number === 1 ? $single : $plural; }
}
if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( $url ) { return (string) $url; }
}
if ( ! function_exists( 'esc_url_raw' ) ) {
    function esc_url_raw( $url ) { return (string) $url; }
}
if ( ! function_exists( 'wp_parse_url' ) ) {
    function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
}
if ( ! function_exists( 'wp_remote_get' ) ) {
    function wp_remote_get( $url, $args = [] ) {
        $GLOBALS['wp_remote_get_calls'][] = [ $url, $args ];
        if ( isset( $GLOBALS['wp_remote_get_mock'] ) && is_callable( $GLOBALS['wp_remote_get_mock'] ) ) {
            return $GLOBALS['wp_remote_get_mock']( $url, $args );
        }
        return [ 'body' => '' ];
    }
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
    function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
    function wp_remote_retrieve_response_code( $r ) {
        if ( ! is_array( $r ) ) return 0;
        if ( isset( $r['response']['code'] ) ) return (int) $r['response']['code'];
        if ( isset( $r['code'] ) ) return (int) $r['code'];
        return 200;
    }
}
if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
    function wp_remote_retrieve_header( $r, $name ) {
        if ( ! is_array( $r ) || empty( $r['headers'] ) || ! is_array( $r['headers'] ) ) {
            return '';
        }
        $name = strtolower( (string) $name );
        foreach ( $r['headers'] as $header => $value ) {
            if ( strtolower( (string) $header ) === $name ) {
                return $value;
            }
        }
        return '';
    }
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once dirname( __DIR__ ) . '/src/App.php';
require_once dirname( __DIR__ ) . '/src/Markdown.php';
require_once dirname( __DIR__ ) . '/src/Units.php';
require_once dirname( __DIR__ ) . '/src/Importer.php';
require_once dirname( __DIR__ ) . '/src/AbstractService.php';
require_once dirname( __DIR__ ) . '/src/RecipeService.php';
require_once dirname( __DIR__ ) . '/src/StaticArchiveService.php';
require_once dirname( __DIR__ ) . '/cook-app.php';
