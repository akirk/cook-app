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
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only date and edit selection.
try {
    $date = $tracking->date( isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : current_time( 'Y-m-d' ) );
} catch ( Exception $error ) {
    $date = current_time( 'Y-m-d' );
}
$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
$draft = [ 'food_id' => isset( $_GET['food_id'] ) ? absint( $_GET['food_id'] ) : 0, 'date' => $date, 'slot' => isset( $_GET['slot'] ) ? sanitize_key( wp_unslash( $_GET['slot'] ) ) : 'lunch', 'kind' => isset( $_GET['kind'] ) && $_GET['kind'] === 'planned' ? 'planned' : 'eaten', 'quantity' => 1 ];
// phpcs:enable WordPress.Security.NonceVerification.Recommended
if ( $edit_id ) {
    try {
        $tracking->owned( $edit_id, FoodTrackingService::ENTRY_TYPE );
        $data = $tracking->data( $edit_id );
        $draft = array_merge( $data['nutrition'], $data );
    } catch ( Exception $error ) {
        $edit_id = 0;
    }
}
$entries = $tracking->entries( $date );
$foods = $tracking->foods();
$slots = array_merge( ServiceContainer::default()->planner()->meal_slots(), [ 'snack' => __( 'Snack / drink', 'cook-app' ) ] );
$target = get_user_meta( get_current_user_id(), FoodTrackingService::TARGET, true );
$page_title = __( 'Food diary', 'cook-app' );
include __DIR__ . '/_header.php';
require_once __DIR__ . '/_food-helpers.php';
cook_app_page_head( $page_title, [ 'current_section' => 'diary', 'subtitle' => __( 'Plan your intake or record what you ate, including past dates.', 'cook-app' ) ] );
$flash = cook_app_food_flash();
$draft = array_merge( $draft, $flash['draft'] ?? [] );
$day = new DateTimeImmutable( $date, wp_timezone() );
?>
<nav class="planner-nav" aria-label="<?php esc_attr_e( 'Diary dates', 'cook-app' ); ?>">
    <a class="btn secondary" href="<?php echo esc_url( add_query_arg( 'date', $day->modify( '-1 day' )->format( 'Y-m-d' ), home_url( '/cook-app/diary' ) ) ); ?>"><?php esc_html_e( 'Previous day', 'cook-app' ); ?></a>
    <form method="get"><label><?php esc_html_e( 'Date', 'cook-app' ); ?><input type="date" name="date" value="<?php echo esc_attr( $date ); ?>" required></label><button class="btn secondary" type="submit"><?php esc_html_e( 'Go', 'cook-app' ); ?></button></form>
    <a class="btn secondary" href="<?php echo esc_url( add_query_arg( 'date', $day->modify( '+1 day' )->format( 'Y-m-d' ), home_url( '/cook-app/diary' ) ) ); ?>"><?php esc_html_e( 'Next day', 'cook-app' ); ?></a>
</nav>
<div class="food-layout">
<?php foreach ( [ 'planned' => __( 'Planned', 'cook-app' ), 'eaten' => __( 'Eaten', 'cook-app' ) ] as $kind => $label ) :
    $filtered = array_filter( $entries, function( $entry ) use ( $kind ) { return $entry['kind'] === $kind; } );
    $totals = $tracking->totals( $filtered );
    ?>
    <section class="food-card">
        <h2><?php echo esc_html( $label ); ?></h2>
        <?php cook_app_food_summary( $totals ); ?>
        <?php if ( $target !== '' && $target !== null ) : ?>
            <p><?php
                /* translators: 1: remaining calories, 2: daily calorie target. */
                echo esc_html( sprintf( __( '%1$s kcal remaining against your %2$s kcal target.', 'cook-app' ), number_format_i18n( (float) $target - $totals['values']['calories'], 0 ), number_format_i18n( (float) $target, 0 ) ) );
                if ( $totals['missing']['calories'] ) { echo ' '; esc_html_e( 'Some calories are unknown.', 'cook-app' ); }
            ?></p>
        <?php endif; ?>
        <?php foreach ( $slots as $slot => $slot_label ) :
            $meal_entries = array_filter( $filtered, function( $entry ) use ( $slot ) { return $entry['slot'] === $slot; } );
            if ( ! $meal_entries ) { continue; }
            ?>
            <h3><?php echo esc_html( $slot_label ); ?></h3>
            <ul class="food-entries">
            <?php foreach ( $meal_entries as $entry_id => $entry ) : ?>
                <li>
                    <strong><?php echo esc_html( $entry['name'] ); ?></strong>
                    <p><?php echo esc_html( number_format_i18n( $entry['quantity'], 2 ) . ' × ' . $entry['serving'] ); ?></p>
                    <?php cook_app_food_summary( $tracking->totals( [ $entry ] ) ); ?>
                    <div class="food-actions">
                        <a href="<?php echo esc_url( add_query_arg( [ 'date' => $date, 'edit' => $entry_id ], home_url( '/cook-app/diary' ) ) ); ?>#entry-editor"><?php esc_html_e( 'Edit', 'cook-app' ); ?></a>
                        <?php if ( $kind === 'planned' ) :
                            $logged = array_filter( $entries, function( $other ) use ( $entry_id ) { return (int) ( $other['source_entry_id'] ?? 0 ) === $entry_id; } );
                            if ( $logged ) : ?><span class="badge"><?php esc_html_e( 'Recorded as eaten', 'cook-app' ); ?></span>
                            <?php else : cook_app_food_form( 'eat', $entry_id, $date ); ?><button class="btn secondary" type="submit"><?php esc_html_e( 'Mark as eaten', 'cook-app' ); ?></button></form><?php endif;
                        endif; ?>
                        <?php cook_app_food_form( 'delete_entry', $entry_id, $date ); ?><button class="btn secondary" type="submit"><?php esc_html_e( 'Remove', 'cook-app' ); ?></button></form>
                    </div>
                </li>
            <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
        <?php if ( ! $filtered ) : ?><p class="help"><?php esc_html_e( 'No food entries for this day yet.', 'cook-app' ); ?></p><?php endif; ?>
    </section>
<?php endforeach; ?>
</div>
<p class="help"><?php esc_html_e( 'Totals cover food diary entries. Recipe slots in the week planner have no nutrition assigned and are not included. Planned and eaten totals are separate; marking a meal as eaten keeps its original plan.', 'cook-app' ); ?></p>
<section class="food-card" id="entry-editor">
    <h2><?php echo esc_html( $edit_id ? __( 'Edit entry', 'cook-app' ) : __( 'Add food', 'cook-app' ) ); ?></h2>
    <?php cook_app_food_form( 'save_entry', $edit_id ); ?>
        <div class="food-entry-fields">
            <label><?php esc_html_e( 'Date', 'cook-app' ); ?><input type="date" name="food[date]" required value="<?php echo esc_attr( $draft['date'] ); ?>"></label>
            <label><?php esc_html_e( 'Meal', 'cook-app' ); ?><select name="food[slot]">
                <?php foreach ( $slots as $slot => $label ) : ?><option value="<?php echo esc_attr( $slot ); ?>" <?php selected( $draft['slot'], $slot ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
            </select></label>
            <?php if ( $edit_id ) : ?><input type="hidden" name="food[kind]" value="<?php echo esc_attr( $draft['kind'] ); ?>"><?php endif; ?>
            <label><?php esc_html_e( 'Record as', 'cook-app' ); ?><select name="food[kind]" <?php disabled( (bool) $edit_id ); ?>>
                <option value="planned" <?php selected( $draft['kind'], 'planned' ); ?>><?php esc_html_e( 'Planned', 'cook-app' ); ?></option><option value="eaten" <?php selected( $draft['kind'], 'eaten' ); ?>><?php esc_html_e( 'Eaten', 'cook-app' ); ?></option>
            </select></label>
            <label><?php esc_html_e( 'Portions', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[quantity]" required value="<?php echo esc_attr( $draft['quantity'] ); ?>"></label>
        </div>
        <label><?php esc_html_e( 'Saved food', 'cook-app' ); ?><select name="food[food_id]">
            <option value="0"><?php esc_html_e( 'Quick entry (describe below)', 'cook-app' ); ?></option>
            <?php
            $food_ids = array_map( function( $food ) { return (int) $food->ID; }, $foods );
            if ( ! empty( $draft['food_id'] ) && ! in_array( (int) $draft['food_id'], $food_ids, true ) ) : ?>
                <option value="<?php echo (int) $draft['food_id']; ?>" selected><?php echo esc_html( $draft['name'] . ' — ' . $draft['serving'] ); ?></option>
            <?php endif; ?>
            <?php foreach ( $foods as $food ) : $data = $tracking->data( $food->ID ); ?>
                <option value="<?php echo (int) $food->ID; ?>" <?php selected( $draft['food_id'] ?? 0, $food->ID ); ?>><?php echo esc_html( $food->post_title . ' — ' . $data['serving'] ); ?></option>
            <?php endforeach; ?>
        </select></label>
        <p class="help"><?php esc_html_e( 'Saved foods supply their own name and nutrition. Portions multiply the saved values: use 0.5 for half a meal. If values are per 100 g, use 4 for 400 g.', 'cook-app' ); ?></p>
        <details <?php echo empty( $draft['food_id'] ) ? 'open' : ''; ?>>
            <summary><?php esc_html_e( 'Quick entry details and optional nutrition', 'cook-app' ); ?></summary>
            <label><?php esc_html_e( 'Description', 'cook-app' ); ?><input type="text" name="food[name]" value="<?php echo esc_attr( $draft['name'] ?? '' ); ?>"></label>
            <label><?php esc_html_e( 'One portion is', 'cook-app' ); ?><input type="text" name="food[serving]" value="<?php echo esc_attr( $draft['serving'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '1 sandwich', 'cook-app' ); ?>"></label>
            <?php cook_app_food_nutrition_fields( $draft ); ?>
        </details>
        <div class="food-actions"><button class="btn" type="submit"><?php esc_html_e( 'Save entry', 'cook-app' ); ?></button><a href="<?php echo esc_url( home_url( '/cook-app/foods' ) ); ?>"><?php esc_html_e( 'Manage saved foods', 'cook-app' ); ?></a>
            <?php if ( $edit_id ) : ?><a href="<?php echo esc_url( add_query_arg( 'date', $date, home_url( '/cook-app/diary' ) ) ); ?>"><?php esc_html_e( 'Cancel editing', 'cook-app' ); ?></a><?php endif; ?>
        </div>
    </form>
</section>
<section class="food-card">
    <h2><?php esc_html_e( 'Daily calorie target', 'cook-app' ); ?></h2>
    <?php cook_app_food_form( 'target', 0, $date ); ?>
        <label><?php esc_html_e( 'Your target (kcal, optional)', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[target]" value="<?php echo esc_attr( $target ); ?>"></label>
        <p class="help"><?php esc_html_e( 'Applies to each day. Leave blank to clear it.', 'cook-app' ); ?></p>
        <button class="btn secondary" type="submit"><?php esc_html_e( 'Save target', 'cook-app' ); ?></button>
    </form>
</section>
<?php include __DIR__ . '/_footer.php'; ?>
