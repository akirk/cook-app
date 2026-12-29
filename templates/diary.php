<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local state.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
if ( ! is_user_logged_in() ) {
    wp_die( esc_html__( 'Not allowed.', 'cook-app' ), 403 );
}
use CookApp\ServiceContainer;
use CookApp\FoodTrackingService;
$tracking = ServiceContainer::default()->foodTracking();
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only date, view and edit selection.
try {
    $date = $tracking->date( isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : current_time( 'Y-m-d' ) );
} catch ( Exception $error ) {
    $date = current_time( 'Y-m-d' );
}
$today = current_time( 'Y-m-d' );
$requested_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ( isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '' );
$view = in_array( $requested_view, [ 'planned', 'eaten' ], true ) ? $requested_view : ( $date > $today ? 'planned' : 'eaten' );
$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
$open_editor = $edit_id || isset( $_GET['kind'] ) || isset( $_GET['slot'] ) || isset( $_GET['food_id'] ) || isset( $_GET['add'] );
$draft = [ 'food_id' => isset( $_GET['food_id'] ) ? absint( $_GET['food_id'] ) : 0, 'date' => $date, 'slot' => isset( $_GET['slot'] ) ? sanitize_key( wp_unslash( $_GET['slot'] ) ) : 'lunch', 'kind' => $view, 'quantity' => 1 ];
// phpcs:enable WordPress.Security.NonceVerification.Recommended
if ( $edit_id ) {
    try {
        $tracking->owned( $edit_id, FoodTrackingService::ENTRY_TYPE );
        $data = $tracking->data( $edit_id );
        $draft = array_merge( $data['nutrition'], $data );
        $date = $data['date'];
        $view = $data['kind'];
    } catch ( Exception $error ) {
        $edit_id = 0;
    }
}
$entries = $tracking->entries( $date );
$foods = $tracking->foods();
$food_ids = array_map( function( $food ) { return (int) $food->ID; }, $foods );
if ( ! $edit_id && ! in_array( $draft['food_id'], $food_ids, true ) ) {
    $draft['food_id'] = $food_ids[0] ?? 0;
}
$slots = array_merge( ServiceContainer::default()->planner()->meal_slots(), [ 'snack' => __( 'Snack / drink', 'cook-app' ) ] );
$target = get_user_meta( get_current_user_id(), FoodTrackingService::TARGET, true );
$has_target = $target !== '' && $target !== null;
$page_title = __( 'Food diary', 'cook-app' );
include __DIR__ . '/_header.php';
require_once __DIR__ . '/_food-helpers.php';
cook_app_page_head( $page_title, [ 'current_section' => 'diary' ] );
$flash = cook_app_food_flash();
$draft = array_merge( $draft, $flash['draft'] ?? [] );
if ( isset( $flash['error'] ) && isset( $flash['draft']['quantity'] ) ) {
    $open_editor = true;
}
$day = new DateTimeImmutable( $date, wp_timezone() );
$filtered = array_filter( $entries, function( $entry ) use ( $view ) { return $entry['kind'] === $view; } );
$totals = $tracking->totals( $filtered );
$complete_calories = ! $totals['missing']['calories'];
$base_url = home_url( '/cook-app/diary' );
?>
<div class="diary-page">
    <div class="diary-toolbar">
        <nav class="diary-dates" aria-label="<?php esc_attr_e( 'Diary dates', 'cook-app' ); ?>">
            <a class="btn secondary diary-day-step" aria-label="<?php esc_attr_e( 'Previous day', 'cook-app' ); ?>" href="<?php echo esc_url( add_query_arg( [ 'date' => $day->modify( '-1 day' )->format( 'Y-m-d' ), 'view' => $view ], $base_url ) ); ?>">‹</a>
            <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="diary-date-picker">
                <label class="screen-reader-text" for="diary-date"><?php esc_html_e( 'Date', 'cook-app' ); ?></label>
                <input id="diary-date" type="date" name="date" value="<?php echo esc_attr( $date ); ?>" required>
                <input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
                <button class="btn secondary" type="submit"><?php esc_html_e( 'Go', 'cook-app' ); ?></button>
            </form>
            <a class="btn secondary diary-day-step" aria-label="<?php esc_attr_e( 'Next day', 'cook-app' ); ?>" href="<?php echo esc_url( add_query_arg( [ 'date' => $day->modify( '+1 day' )->format( 'Y-m-d' ), 'view' => $view ], $base_url ) ); ?>">›</a>
        </nav>
        <a class="diary-today" href="<?php echo esc_url( $base_url ); ?>"><?php esc_html_e( 'Today', 'cook-app' ); ?></a>
    </div>
    <div class="diary-view-bar">
        <nav class="diary-views" aria-label="<?php esc_attr_e( 'Entry type', 'cook-app' ); ?>">
            <?php foreach ( [ 'eaten' => __( 'Eaten', 'cook-app' ), 'planned' => __( 'Planned', 'cook-app' ) ] as $kind => $label ) : ?>
                <a href="<?php echo esc_url( add_query_arg( [ 'date' => $date, 'view' => $kind ], $base_url ) ); ?>" <?php echo $kind === $view ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
        </nav>
        <a class="btn" data-diary-add href="<?php echo esc_url( add_query_arg( [ 'date' => $date, 'view' => $view, 'add' => 1 ], $base_url ) ); ?>#entry-editor"><?php esc_html_e( 'Add food', 'cook-app' ); ?></a>
    </div>
    <section class="diary-day-summary" aria-label="<?php esc_attr_e( 'Daily nutrition', 'cook-app' ); ?>">
        <div class="diary-energy">
            <div class="diary-energy-value"><?php echo esc_html( ! $complete_calories && ! $totals['values']['calories'] ? '—' : number_format_i18n( $totals['values']['calories'], 0 ) . ( $complete_calories ? '' : '+' ) ); ?><span> kcal</span></div>
            <p class="help"><?php
                if ( ! $complete_calories ) {
                    esc_html_e( 'Some calories are unknown', 'cook-app' );
                } elseif ( $has_target ) {
                    $remaining = (float) $target - $totals['values']['calories'];
                    /* translators: %s: calories left or over the target. */
                    echo esc_html( sprintf( $remaining >= 0 ? __( '%s kcal left', 'cook-app' ) : __( '%s kcal over target', 'cook-app' ), number_format_i18n( abs( $remaining ), 0 ) ) );
                } else {
                    echo esc_html( $view === 'planned' ? __( 'Planned for this day', 'cook-app' ) : __( 'Recorded for this day', 'cook-app' ) );
                }
            ?></p>
            <?php if ( $has_target ) : ?><a class="diary-target-link" href="#diary-target"><?php
                /* translators: %s: daily calorie target. */
                echo esc_html( sprintf( __( 'Target: %s kcal', 'cook-app' ), number_format_i18n( (float) $target, 0 ) ) );
            ?></a><?php endif; ?>
        </div>
        <dl class="diary-macros">
            <?php foreach ( [ 'protein' => __( 'Protein', 'cook-app' ), 'carbs' => __( 'Carbs', 'cook-app' ), 'fat' => __( 'Fat', 'cook-app' ) ] as $key => $label ) : ?>
                <div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $totals['missing'][ $key ] && ! $totals['values'][ $key ] ? '—' : number_format_i18n( $totals['values'][ $key ], 1 ) . ( $totals['missing'][ $key ] ? '+' : '' ) ); ?><span> g</span></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php if ( $has_target && (float) $target > 0 ) : ?><progress class="diary-progress" value="<?php echo esc_attr( min( (float) $target, $totals['values']['calories'] ) ); ?>" max="<?php echo esc_attr( $target ); ?>" aria-label="<?php esc_attr_e( 'Calories against daily target', 'cook-app' ); ?>"></progress><?php endif; ?>
        <details class="diary-nutrition"><summary><?php esc_html_e( 'All nutrients', 'cook-app' ); ?></summary><?php cook_app_food_summary( $totals ); ?></details>
    </section>
    <div class="diary-meals">
    <?php foreach ( $slots as $slot => $slot_label ) :
        $meal_entries = array_filter( $filtered, function( $entry ) use ( $slot ) { return $entry['slot'] === $slot; } );
        ?>
        <section class="diary-meal">
            <div class="diary-meal-heading"><h2><?php echo esc_html( $slot_label ); ?></h2><a data-diary-add data-meal-slot="<?php echo esc_attr( $slot ); ?>" href="<?php echo esc_url( add_query_arg( [ 'date' => $date, 'view' => $view, 'slot' => $slot ], $base_url ) ); ?>#entry-editor"><?php esc_html_e( 'Add', 'cook-app' ); ?></a></div>
            <?php if ( ! $meal_entries ) : ?><p class="diary-empty"><?php echo esc_html( $view === 'planned' ? __( 'Nothing planned', 'cook-app' ) : __( 'Nothing recorded', 'cook-app' ) ); ?></p><?php endif; ?>
            <ul class="diary-entry-list">
            <?php foreach ( $meal_entries as $entry_id => $entry ) :
                $entry_totals = $tracking->totals( [ $entry ] );
                ?>
                <li class="diary-entry">
                    <div class="diary-entry-heading">
                        <div class="diary-entry-name"><strong><?php echo esc_html( $entry['name'] ); ?></strong><span><?php echo esc_html( rtrim( rtrim( number_format_i18n( $entry['quantity'], 2 ), '0' ), '.,' ) . ' × ' . $entry['serving'] ); ?></span></div>
                        <span class="diary-entry-calories"><?php echo esc_html( $entry_totals['missing']['calories'] ? '—' : number_format_i18n( $entry_totals['values']['calories'], 0 ) ); ?><small> kcal</small></span>
                    </div>
                    <div class="diary-entry-actions">
                        <details class="diary-nutrition"><summary><?php esc_html_e( 'Nutrition', 'cook-app' ); ?></summary><?php cook_app_food_summary( $entry_totals ); ?></details>
                        <div class="diary-entry-controls">
                            <a href="<?php echo esc_url( add_query_arg( [ 'date' => $date, 'edit' => $entry_id ], $base_url ) ); ?>#entry-editor"><?php esc_html_e( 'Edit', 'cook-app' ); ?></a>
                            <?php if ( $view === 'planned' ) :
                                $logged = array_filter( $entries, function( $other ) use ( $entry_id ) { return (int) ( $other['source_entry_id'] ?? 0 ) === $entry_id; } );
                                if ( $logged ) : ?><span class="diary-recorded"><?php esc_html_e( 'Eaten', 'cook-app' ); ?></span><?php else : cook_app_food_form( 'eat', $entry_id, $date ); ?><button class="diary-text-button" type="submit"><?php esc_html_e( 'Mark as eaten', 'cook-app' ); ?></button></form><?php endif;
                            endif; ?>
                            <?php cook_app_food_form( 'delete_entry', $entry_id, $date ); ?><input type="hidden" name="food[return_view]" value="<?php echo esc_attr( $view ); ?>"><button class="food-archive" type="submit"><?php esc_html_e( 'Remove', 'cook-app' ); ?></button></form>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
    </div>
    <?php include __DIR__ . '/_diary-entry-form.php'; ?>
    <details class="diary-settings" id="diary-target">
        <summary><?php esc_html_e( 'Daily calorie target', 'cook-app' ); ?></summary>
        <?php cook_app_food_form( 'target', 0, $date ); ?>
            <input type="hidden" name="food[return_view]" value="<?php echo esc_attr( $view ); ?>">
            <label><?php esc_html_e( 'Target (kcal)', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[target]" value="<?php echo esc_attr( $target ); ?>"></label>
            <button class="btn secondary" type="submit"><?php esc_html_e( 'Save target', 'cook-app' ); ?></button>
            <p class="help"><?php esc_html_e( 'Applies to each day. Leave blank to clear it.', 'cook-app' ); ?></p>
        </form>
    </details>
    <p class="help"><a href="<?php echo esc_url( home_url( '/cook-app/settings#food-reminders' ) ); ?>"><?php esc_html_e( 'Email reminders', 'cook-app' ); ?></a></p>
    <details class="diary-settings"><summary><?php esc_html_e( 'About these totals', 'cook-app' ); ?></summary><p class="help"><?php esc_html_e( 'Totals cover this view’s food entries. Recipe slots are not included. Planned and eaten records remain separate. A plus sign marks a known subtotal with missing nutrition; a dash means the value is unknown.', 'cook-app' ); ?></p></details>
</div>
<?php
wp_app_enqueue_script( 'cook-app-diary', COOK_APP_PLUGIN_URL . 'assets/cook-app-diary.js', [], COOK_APP_VERSION, true, 'cook-app' );
include __DIR__ . '/_footer.php';
?>
