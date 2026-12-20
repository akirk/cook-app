<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables here are template-local, not actually global.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
use CookApp\App;

$slug = (string) get_query_var( 'slug' );
$term = $slug ? get_term_by( 'slug', $slug, App::TAX_CATEGORY ) : null;
if ( ! $term ) {
    status_header( 404 );
    $page_title = __( 'Category not found', 'cook-app' );
    include __DIR__ . '/_header.php';
    cook_app_page_head( $page_title, [ 'current_section' => 'recipes' ] );
    include __DIR__ . '/_footer.php';
    return;
}

$recipe_category = $term;
include __DIR__ . '/index.php';
