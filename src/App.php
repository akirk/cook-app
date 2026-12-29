<?php

namespace CookApp;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WpApp\WpApp;
use WpApp\BaseApp;

class App extends BaseApp {
    const POST_TYPE     = 'cb-recipes';
    const TAX_CATEGORY  = 'recipe_category';
    const TAX_CUISINE   = 'recipe_cuisine';
    const TAX_TAG       = 'recipe_tag';
    const TAX_INGREDIENT = 'recipe_ingredient';

    const META_SERVINGS    = '_recipe_servings';
    const META_PREP        = '_recipe_prep_time';
    const META_COOK        = '_recipe_cook_time';
    const META_INGREDIENTS = '_recipe_ingredients';
    const META_INSTRUCTIONS = '_recipe_instructions';
    const META_PARTS       = '_recipe_parts';
    const META_SOURCE_URL  = '_recipe_source_url';
    const META_NOTES       = '_recipe_notes';

    const SHOPPING_LIST_POST_TYPE = 'cb-shopping-list';
    const WEEK_PLAN_POST_TYPE     = 'cb-week-plan';
    const COOKED_ENTRY_POST_TYPE  = 'cb-cooked-entry';
    const SHOPPING_ITEM_STATUS_CHECKED = 'cb_checked';

    const META_SHOPPING_ITEMS = '_cookbook_shopping_items';
    const META_SHOPPING_ITEM_AMOUNT = '_cookbook_shopping_item_amount';
    const META_SHOPPING_ITEM_UNIT = '_cookbook_shopping_item_unit';
    const META_SHOPPING_ITEM_NOTES = '_cookbook_shopping_item_notes';
    const META_SHOPPING_ITEM_SOURCE_RECIPE_ID = '_cookbook_shopping_item_source_recipe_id';
    const META_SHOPPING_ITEM_SOURCE_RECIPE_TITLE = '_cookbook_shopping_item_source_recipe_title';
    const META_SHOPPING_ITEM_SOURCE_RECIPES = '_cookbook_shopping_item_source_recipes';
    const META_SHOPPING_HOUSEHOLD_REMINDERS = '_cookbook_shopping_household_reminders';
    const META_WEEK_START     = '_cookbook_week_start';
    const META_WEEK_MEALS     = '_cookbook_week_meals';
    const META_COOKED_RECIPE_ID = '_cookbook_cooked_recipe_id';
    const META_COOKED_DATE      = '_cookbook_cooked_date';
    const META_COOKED_NOTE      = '_cookbook_cooked_note';

    const USER_PREF_RECIPE_VIEW = 'cookbook_recipe_view';
    const USER_PREF_UNITS = 'cookbook_unit_preference';
    const USER_HOUSEHOLD_INGREDIENTS = 'cookbook_household_ingredient_ids';
    const HOME_INGREDIENT_STATS_TRANSIENT = 'cookbook_home_ingredient_stats_v1';

    const MEAL_SLOTS = [ 'breakfast', 'lunch', 'dinner' ];

    private ServiceContainer $services;

    public function __construct( ?ServiceContainer $services = null ) {
        $this->services = $services ?: ServiceContainer::default();
        $this->app = new WpApp( $this->get_template_dir(), $this->get_url_path(), [
            'require_login'       => true,
            'app_name'            => 'Cook App',
            'app_name_textdomain' => 'cook-app',
            'app_icon'            => 'dashicons-food',
            'app_icon_background' => 'linear-gradient(135deg, #f7971e, #ffd200)',
            'app_icon_color'      => '#fff',
            'app_icon_shadow'     => true,
            // Owned content: REST reads are gated with the app's capability and
            // OpenStation keeps these menus out of its dock.
            'post_types'          => [
                self::POST_TYPE,
                self::SHOPPING_LIST_POST_TYPE,
                self::WEEK_PLAN_POST_TYPE,
                self::COOKED_ENTRY_POST_TYPE,
            ],
            'taxonomies'          => [
                self::TAX_CATEGORY,
                self::TAX_CUISINE,
                self::TAX_TAG,
                self::TAX_INGREDIENT,
            ],
        ] );
        add_filter( 'wp_app_init_cook-app', [ $this, 'register_themes' ] );
        add_filter( 'cook_app_selected_theme', [ $this, 'get_selected_theme' ] );
        add_filter( 'my_apps_upcoming_cook-app', [ $this, 'upcoming_meals' ], 10, 2 );
        add_filter( 'my_apps_widgets', [ $this, 'register_launcher_widgets' ] );
    }

    public function upcoming_meals( array $events, \DateTimeImmutable $now ): array {
        if ( ! current_user_can( 'read' ) ) {
            return $events;
        }
        $planner = $this->services->planner();
        $slots = $planner->meal_slots();
        foreach ( [ $now, $now->modify( '+1 week' ) ] as $day ) {
            $week = $planner->normalize_week_start( $day->format( 'Y-m-d' ) );
            $plan_id = $planner->get_user_week_plan_id( $week, false );
            foreach ( $planner->get_week_meals( $plan_id ) as $date => $meals ) {
                if ( $date < $now->format( 'Y-m-d' ) ) {
                    continue;
                }
                foreach ( $slots as $slot => $label ) {
                    $id = absint( $meals[ $slot ] ?? 0 );
                    if ( ! $id || self::POST_TYPE !== get_post_type( $id ) || ! current_user_can( 'read_post', $id ) || post_password_required( $id ) ) {
                        continue;
                    }
                    $events[] = [
                        'when'  => $date,
                        'title' => $label . ' · ' . get_the_title( $id ),
                        'url'   => home_url( '/' . $this->get_url_path() . '/recipe/' . $id ),
                    ];
                }
            }
        }
        return $events;
    }

    public function register_launcher_widgets( array $widgets ): array {
        if ( current_user_can( 'read' ) ) {
            $categories = [ '' => __( 'All categories', 'cook-app' ) ];
            $terms = get_terms( [ 'taxonomy' => self::TAX_CATEGORY, 'hide_empty' => true ] );
            if ( ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) {
                    $categories[ $term->term_id ] = $term->name;
                }
            }
            $widgets['cook-food-diary'] = [
                'app' => 'cook-app', 'name' => __( 'Food diary', 'cook-app' ), 'layout' => 'feature',
                'callback' => [ $this->services->foodDiaryWidget(), 'render' ],
                'settings' => [ 'view' => [ 'label' => __( 'Show', 'cook-app' ), 'default' => 'eaten',
                    'options' => [ 'eaten' => __( 'Eaten today', 'cook-app' ), 'planned' => __( 'Planned today', 'cook-app' ) ],
                ] ],
                'actions' => [
                    'log' => [ 'label' => __( 'Log food', 'cook-app' ), 'icon' => 'dashicons-plus-alt2', 'url' => add_query_arg( [ 'view' => 'eaten', 'add' => 1 ], home_url( '/cook-app/diary' ) ) . '#entry-editor' ],
                    'reminders' => [ 'label' => __( 'Reminder settings', 'cook-app' ), 'icon' => 'dashicons-bell', 'url' => home_url( '/cook-app/settings#food-reminders' ) ],
                ],
            ];
            $widgets['cook-recipe'] = [
                'app'      => 'cook-app',
                'name'     => __( 'From your cookbook', 'cook-app' ),
                'layout'   => 'feature',
                'callback' => [ $this, 'recipe_widget' ],
                'actions'  => [
                    'shuffle' => [
                        'label'    => __( 'Another recipe', 'cook-app' ),
                        'icon'     => 'dashicons-randomize',
                        'callback' => [ $this, 'random_recipe_widget' ],
                    ],
                ],
                'settings' => [
                    'source' => [
                        'label'   => __( 'Show', 'cook-app' ),
                        'default' => 'latest',
                        'options' => [
                            'latest'  => __( 'Latest recipe', 'cook-app' ),
                            'random'  => __( 'Random recipe', 'cook-app' ),
                            'unused'  => __( 'Not cooked in 30 days', 'cook-app' ),
                            'planned' => __( 'Today’s planned meal', 'cook-app' ),
                        ],
                    ],
                    'category' => [
                        'label'   => __( 'Category', 'cook-app' ),
                        'default' => '',
                        'options' => $categories,
                    ],
                ],
            ];
        }
        return $widgets;
    }

    public function recipe_widget( array $settings = [] ): array {
        $source = $settings['source'] ?? 'latest';
        $category = absint( $settings['category'] ?? 0 );
        if ( 'planned' === $source ) {
            $planner = $this->services->planner();
            $week = $planner->normalize_week_start();
            $plan = $planner->get_user_week_plan_id( $week, false );
            $today = $planner->get_week_meals( $plan )[ current_time( 'Y-m-d' ) ] ?? [];
            foreach ( $planner->meal_slots() as $slot => $label ) {
                $id = absint( $today[ $slot ] ?? 0 );
                if ( $id && self::POST_TYPE === get_post_type( $id ) && current_user_can( 'read_post', $id ) && ! post_password_required( $id ) ) {
                    if ( $category && ! has_term( $category, self::TAX_CATEGORY, $id ) ) {
                        continue;
                    }
                    return $this->recipe_card( get_post( $id ), $label );
                }
            }
            return [
                'title' => __( 'No meals planned for today', 'cook-app' ),
                'text'  => __( 'Open the meal planner', 'cook-app' ),
                'url'   => home_url( '/' . $this->get_url_path() . '/planner' ),
            ];
        }

        $card = $this->pick_recipe_card( $source, 0, $category );
        if ( $card ) {
            return $card;
        }
        return [
            'title' => $category || 'unused' === $source ? __( 'No recipes match this filter', 'cook-app' ) : __( 'No recipes yet', 'cook-app' ),
            'text'  => __( 'Open your cookbook', 'cook-app' ),
            'url'   => home_url( '/' . $this->get_url_path() . '/' ),
        ];
    }

    public function random_recipe_widget( array $settings, string $current ) {
        $source = 'unused' === ( $settings['source'] ?? '' ) ? 'unused' : 'random';
        $card = $this->pick_recipe_card( $source, absint( $current ), absint( $settings['category'] ?? 0 ) );
        if ( ! $card ) {
            return new \WP_Error( 'no_other_recipe', __( 'No other recipes are available for this selection.', 'cook-app' ) );
        }
        return $card;
    }

    private function pick_recipe_card( string $source, int $current = 0, int $category = 0 ): array {
        $exclude = $current ? [ $current ] : [];
        if ( 'unused' === $source ) {
            $cutoff = current_datetime()->modify( '-29 days' )->format( 'Y-m-d' );
            foreach ( self::get_user_cooked_entries( [ 'since' => $cutoff ] ) as $entry ) {
                $exclude[] = (int) get_post_meta( $entry->ID, self::META_COOKED_RECIPE_ID, true );
            }
        }
        $query = [
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => 1,
            'orderby'        => 'latest' === $source ? 'date ID' : 'rand',
            'order'          => 'DESC',
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Exclude the current and recently cooked recipes before selecting one; filtering a fixed batch can miss eligible recipes.
            'exclude'        => array_values( array_unique( array_filter( $exclude ) ) ),
        ];
        if ( $category ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The widget category setting requires a taxonomy filter.
            $query['tax_query'] = [
                [
                    'taxonomy'         => self::TAX_CATEGORY,
                    'field'            => 'term_id',
                    'terms'            => [ $category ],
                    'include_children' => false,
                ],
            ];
        }
        $recipes = get_posts( $query );
        if ( ! $recipes || ! current_user_can( 'read_post', $recipes[0]->ID ) ) {
            return [];
        }
        return $this->recipe_card( $recipes[0] );
    }

    private function recipe_card( \WP_Post $post, string $slot = '' ): array {
        $recipe = $this->services->recipes()->recipe_payload( $post, false );
        $details = $slot ? [ $slot ] : [];
        if ( ! empty( $recipe['categories'][0]['name'] ) ) {
            $details[] = $recipe['categories'][0]['name'];
        }
        return [
            'current' => $post->ID,
            'title' => $recipe['title'],
            'url'   => $recipe['url'],
            'image' => $recipe['thumbnail_url'],
            'text'  => implode( ' · ', $details ),
        ];
    }

    public function register_themes( WpApp $app ): WpApp {
        $app->register_theme( 'default', __( 'Cookbook', 'cook-app' ), $this->get_template_dir() );
        $app->register_theme( 'classic', __( 'Classic', 'cook-app' ) );
        return $app;
    }

    public function get_selected_theme(): string {
        return $this->app->get_selected_theme();
    }

    protected function get_url_path(): string {
        return 'cook-app';
    }

    protected function get_template_dir(): string {
        return dirname( __DIR__ ) . '/templates';
    }

    public function init() {
        $abilities        = $this->services->abilities();
        $cooked_history   = $this->services->cookedHistory();
        $imports          = $this->services->imports();
        $ingredient_admin = $this->services->ingredientAdmin();
        $planner          = $this->services->planner();
        $recipes          = $this->services->recipes();
        $registry         = $this->services->registry();
        $shopping_list    = $this->services->shoppingList();
        $static_archive   = $this->services->staticArchive();

        // cook-app.php hooks this method on init priority 10. We're already in init,
        // so register the CPT and taxonomies directly rather than via nested
        // add_action('init', …) — those don't fire reliably when added during the
        // priority-10 iteration.
        $registry->register_post_type();
        $this->services->foodTracking()->register();
        $registry->register_taxonomies();
        add_action( 'admin_post_cookbook_save', [ $recipes, 'handle_save' ] );
        add_action( 'admin_post_cookbook_delete', [ $recipes, 'handle_delete' ] );
        add_action( 'admin_post_cookbook_settings', [ $recipes, 'handle_settings' ] );
        add_action( 'admin_post_cookbook_export_backup', [ $this->services->backups(), 'handle_export' ] );
        add_action( 'admin_post_cookbook_export_recipes', [ $this->services->backups(), 'handle_recipe_export' ] );
        add_action( 'admin_post_cookbook_restore_backup', [ $this->services->backups(), 'handle_restore' ] );
        add_action( 'admin_post_cookbook_import', [ $imports, 'handle_import' ] );
        add_action( 'admin_post_cookbook_refetch', [ $imports, 'handle_refetch' ] );
        add_action( 'admin_post_cookbook_replace_ingredient', [ $recipes, 'handle_replace_ingredient' ] );
        add_action( 'admin_post_cookbook_add_to_shopping_list', [ $shopping_list, 'handle_add_to_shopping_list' ] );
        add_action( 'admin_post_cookbook_update_shopping_list', [ $shopping_list, 'handle_update_shopping_list' ] );
        add_action( FoodReminderService::HOOK, [ $this->services->foodReminders(), 'run' ] );
        add_action( 'admin_post_cookbook_food_reminders', [ $this->services->foodReminders(), 'handle_settings' ] );
        add_action( 'deleted_user', [ $this->services->foodReminders(), 'delete_user_schedule' ] );
        add_action( 'admin_post_cookbook_food_tracking', [ $this->services->foodTracking(), 'handle' ] );
        add_action( 'admin_post_cookbook_save_planner', [ $planner, 'handle_save_planner' ] );
        add_action( 'admin_post_cookbook_add_planner_to_shopping_list', [ $shopping_list, 'handle_add_planner_to_shopping_list' ] );
        add_action( 'admin_post_cookbook_log_cooked', [ $cooked_history, 'handle_log_cooked' ] );
        add_action( 'admin_post_cookbook_update_cooked', [ $cooked_history, 'handle_update_cooked' ] );
        add_action( 'admin_post_cookbook_merge_ingredients', [ $ingredient_admin, 'handle_merge_ingredients' ] );
        add_action( 'admin_post_cookbook_group_ingredients', [ $ingredient_admin, 'handle_group_ingredients' ] );
        add_action( 'admin_post_cookbook_rename_ingredient', [ $ingredient_admin, 'handle_rename_ingredient' ] );
        add_action( 'wp_ajax_cook_app_blummy_save', [ $imports, 'ajax_blummy_save' ] );
        add_action( 'wp_ajax_nopriv_cook_app_blummy_save', [ $imports, 'ajax_blummy_save' ] );
        add_action( 'wp_ajax_cookbook_lookup_source_url', [ $imports, 'ajax_lookup_source_url' ] );
        add_action( 'wp_ajax_cookbook_parse_url', [ $imports, 'ajax_parse_url' ] );
        add_action( 'wp_ajax_cookbook_parse_text', [ $imports, 'ajax_parse_text' ] );
        add_action( 'rest_api_init', [ $registry, 'register_rest_routes' ] );

        add_filter( 'friends_browser_extension_actions', [ $imports, 'register_browser_extension_action' ], 10, 3 );
        add_filter( 'friends_browser_extension_action_cook_app_save_recipe', [ $imports, 'handle_extension_save' ], 10, 4 );
        add_filter( 'static_archive_post_types', [ $static_archive, 'add_static_archive_post_type' ] );
        add_filter( 'static_archive_post_html', [ $static_archive, 'static_archive_recipe_html' ], 10, 3 );
        add_filter( 'static_archive_post_markdown', [ $static_archive, 'static_archive_recipe_markdown' ], 10, 3 );
        add_action( 'wp_app_admin_bar_menu', [ $registry, 'add_recipe_admin_bar_edit_link' ] );
        add_action( 'wp_abilities_api_categories_init', [ $abilities, 'register_ability_categories' ] );
        add_action( 'wp_abilities_api_init', [ $abilities, 'register_abilities' ] );
        add_filter( 'ai_assistant_ability_domains', [ $abilities, 'register_ability_domains' ] );
        add_filter( 'ai_assistant_ability_instructions', [ $abilities, 'ability_result_instructions' ], 10, 4 );
        add_filter( 'ai_assistant_welcome_tips', [ $abilities, 'register_welcome_tips' ], 10, 2 );
        add_action( 'set_object_terms', [ $registry, 'maybe_flush_home_ingredient_stats_cache_for_terms' ], 10, 6 );
        add_action( 'created_' . self::TAX_INGREDIENT, [ $registry, 'flush_home_ingredient_stats_cache' ] );
        add_action( 'edited_' . self::TAX_INGREDIENT, [ $registry, 'flush_home_ingredient_stats_cache' ] );
        add_action( 'delete_' . self::TAX_INGREDIENT, [ $registry, 'flush_home_ingredient_stats_cache' ] );
        add_action( 'transition_post_status', [ $registry, 'maybe_flush_home_ingredient_stats_cache_for_status' ], 10, 3 );

        parent::init();

        // WpApp schedules its init filter at the priority we are already inside.
        // Run the full filter now so themes, menus, and app metadata all initialize.
        remove_action( 'init', [ $this->app, 'apply_init_filter' ] );
        $this->app->apply_init_filter();
    }

    protected function setup_database(): void {
        // Native WP storage: CPT + taxonomies + post meta.
    }

    protected function setup_routes(): void {
        $this->app->route( 'recipe/{id}' );
        $this->app->route( 'recipe/{id}/edit', 'recipe-edit.php' );
        $this->app->route( 'new' );
        $this->app->route( 'import' );
        $this->app->route( 'shopping-list' );
        $this->app->route( 'planner' );
        $this->app->route( 'foods' );
        $this->app->route( 'foods/new', 'food-edit.php' );
        $this->app->route( 'foods/{id}/edit', 'food-edit.php' );
        $this->app->route( 'diary' );
        $this->app->route( 'cooked' );
        $this->app->route( 'by-ingredients' );
        $this->app->route( 'manage-ingredients' );
        $this->app->route( 'settings' );
        $this->app->route( 'category/{slug}' );
        $this->app->route( 'tag/{slug}' );
        $this->app->route( 'ingredient/{slug}' );
    }

    protected function setup_menu(): void {
        $home = home_url( '/' . $this->get_url_path() . '/' );
        $this->app->add_menu_item( 'recipes', __( 'Recipes', 'cook-app' ), $home );
        $this->app->add_menu_item( 'all', __( 'All recipes', 'cook-app' ), $home, [ 'parent' => 'recipes' ] );
        $this->app->add_menu_item( 'by-ingredients', __( 'By ingredients', 'cook-app' ), $home . 'by-ingredients', [ 'parent' => 'recipes' ] );
        $this->app->add_menu_item( 'new', __( 'New recipe', 'cook-app' ), $home . 'new', [ 'parent' => 'recipes' ] );
        $this->app->add_menu_item( 'import', __( 'Import from web', 'cook-app' ), $home . 'import', [ 'parent' => 'recipes' ] );
        $this->app->add_menu_item( 'planner', __( 'Week planner', 'cook-app' ), $home . 'planner' );
        $this->app->add_menu_item( 'shopping-list', __( 'Shopping list', 'cook-app' ), $home . 'shopping-list' );
        $this->app->add_menu_item( 'diary', __( 'Food diary', 'cook-app' ), $home . 'diary' );
        $this->app->add_menu_item( 'foods', __( 'Saved foods', 'cook-app' ), $home . 'foods' );
        $this->app->add_menu_item( 'cooked', __( 'Cooking history', 'cook-app' ), $home . 'cooked' );
        $this->app->add_menu_item( 'manage-ingredients', __( 'Manage ingredients', 'cook-app' ), $home . 'manage-ingredients' );
        $this->app->add_menu_item( 'settings', __( 'Settings', 'cook-app' ), $home . 'settings', [ 'separator_before' => true ] );
    }

    public function activate(): void {
        $this->services->registry()->activate();
        $this->services->foodReminders()->activate();
    }

    public function register_post_type(): void {
        $this->services->registry()->register_post_type();
    }

    public function register_taxonomies(): void {
        $this->services->registry()->register_taxonomies();
    }

    public static function add_static_archive_post_type( array $post_types ): array {
        return ServiceContainer::default()->staticArchive()->add_static_archive_post_type( $post_types );
    }

    public static function get_home_ingredient_stats(): array {
        return ServiceContainer::default()->registry()->get_home_ingredient_stats();
    }

    public static function flush_home_ingredient_stats_cache( ...$args ): void {
        ServiceContainer::default()->registry()->flush_home_ingredient_stats_cache( ...$args );
    }

    public static function maybe_flush_home_ingredient_stats_cache_for_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
        ServiceContainer::default()->registry()->maybe_flush_home_ingredient_stats_cache_for_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids );
    }

    public static function maybe_flush_home_ingredient_stats_cache_for_status( string $new_status, string $old_status, \WP_Post $post ): void {
        ServiceContainer::default()->registry()->maybe_flush_home_ingredient_stats_cache_for_status( $new_status, $old_status, $post );
    }

    public static function find_recipe_by_source_url( string $url ) {
        return ServiceContainer::default()->recipes()->find_recipe_by_source_url( $url );
    }

    public static function get_recipe_parts( int $post_id ): array {
        return ServiceContainer::default()->recipes()->get_recipe_parts( $post_id );
    }

    public static function get_recipe_variation_parent( int $recipe_id ): ?\WP_Post {
        return ServiceContainer::default()->recipes()->get_recipe_variation_parent( $recipe_id );
    }

    public static function get_recipe_variation_root_id( int $recipe_id ): int {
        return ServiceContainer::default()->recipes()->get_recipe_variation_root_id( $recipe_id );
    }

    public static function get_recipe_variation_family( int $recipe_id ): array {
        return ServiceContainer::default()->recipes()->get_recipe_variation_family( $recipe_id );
    }

    public static function recipe_is_descendant_of( int $recipe_id, int $ancestor_id ): bool {
        return ServiceContainer::default()->recipes()->recipe_is_descendant_of( $recipe_id, $ancestor_id );
    }

    public static function get_user_unit_preference( int $user_id = 0 ): string {
        return ServiceContainer::default()->preferences()->get_user_unit_preference( $user_id );
    }

    public static function get_user_household_ingredient_ids( int $user_id = 0 ): array {
        return ServiceContainer::default()->preferences()->get_user_household_ingredient_ids( $user_id );
    }

    public static function is_household_ingredient_term( int $term_id, int $user_id = 0 ): bool {
        return ServiceContainer::default()->preferences()->is_household_ingredient_term( $term_id, $user_id );
    }

    public static function meal_slots(): array {
        return ServiceContainer::default()->planner()->meal_slots();
    }

    public static function normalize_week_start( string $date = '' ): string {
        return ServiceContainer::default()->planner()->normalize_week_start( $date );
    }

    public static function week_days( string $week_start ): array {
        return ServiceContainer::default()->planner()->week_days( $week_start );
    }

    public static function get_user_week_plan_id( string $week_start, bool $create = true ): int {
        return ServiceContainer::default()->planner()->get_user_week_plan_id( $week_start, $create );
    }

    public static function get_week_meals( int $plan_id ): array {
        return ServiceContainer::default()->planner()->get_week_meals( $plan_id );
    }

    public static function sanitize_cooked_date( string $date = '' ): string {
        return ServiceContainer::default()->cookedHistory()->sanitize_cooked_date( $date );
    }

    public static function format_cooked_date( string $date, string $format = '' ): string {
        return ServiceContainer::default()->cookedHistory()->format_cooked_date( $date, $format );
    }

    public static function get_user_cooked_entries( array $args = [] ): array {
        return ServiceContainer::default()->cookedHistory()->get_user_cooked_entries( $args );
    }

    public static function get_recipe_cooked_entries( int $recipe_id, int $number = 5, int $user_id = 0 ): array {
        return ServiceContainer::default()->cookedHistory()->get_recipe_cooked_entries( $recipe_id, $number, $user_id );
    }

    public static function get_recipe_last_cooked_date( int $recipe_id, int $user_id = 0 ): string {
        return ServiceContainer::default()->cookedHistory()->get_recipe_last_cooked_date( $recipe_id, $user_id );
    }

    public static function get_current_user_shopping_list_id( bool $create = true ): int {
        return ServiceContainer::default()->shoppingList()->get_current_user_shopping_list_id( $create );
    }

    public static function get_shopping_items( int $list_id ): array {
        return ServiceContainer::default()->shoppingList()->get_shopping_items( $list_id );
    }

    public static function get_shopping_household_reminders( int $list_id ): array {
        return ServiceContainer::default()->shoppingList()->get_shopping_household_reminders( $list_id );
    }

}
