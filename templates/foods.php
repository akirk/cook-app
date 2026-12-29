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
$foods = $tracking->foods();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserve old edit bookmarks.
$legacy_edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
if ( $legacy_edit_id ) {
    wp_safe_redirect( home_url( '/cook-app/foods/' . $legacy_edit_id . '/edit' ) );
    exit;
}
$tomorrow = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->format( 'Y-m-d' );
$page_title = __( 'Saved foods', 'cook-app' );
include __DIR__ . '/_header.php';
require_once __DIR__ . '/_food-helpers.php';
cook_app_page_head( $page_title, [ 'current_section' => 'foods', 'subtitle' => __( 'Ready-made meals and everyday favourites. Save label values once and reuse any portion.', 'cook-app' ) ] );
cook_app_food_flash();
?>
<div class="toolbar">
    <a class="btn" href="<?php echo esc_url( home_url( '/cook-app/foods/new' ) ); ?>"><?php esc_html_e( 'Add food', 'cook-app' ); ?></a>
</div>
<?php if ( ! $foods ) : ?><p class="notice"><?php esc_html_e( 'Add your first food, then reuse it in your plans and diary.', 'cook-app' ); ?></p><?php endif; ?>
<div class="food-library">
<?php foreach ( $foods as $food ) :
    $data = $tracking->data( $food->ID );
    ?>
    <article class="food-card">
        <?php $photo_url = get_the_post_thumbnail_url( $food->ID, 'medium' ) ?: ( $data['image_url'] ?? '' ) ?: (string) get_post_meta( $food->ID, '_cookbook_backup_image_url', true ); ?>
        <?php if ( $photo_url ) : ?><img class="food-photo" src="<?php echo esc_url( $photo_url ); ?>" alt="<?php echo esc_attr( $food->post_title ); ?>" loading="lazy"><?php endif; ?>
        <h3><?php echo esc_html( $food->post_title ); ?></h3>
        <?php $grade = ( new \CookApp\NutriScore() )->calculate( $data['nutrition'], $data['score'] ?? [] ); ?>
        <?php if ( $grade['grade'] ) : ?><p><span class="food-grade food-grade-<?php echo esc_attr( strtolower( $grade['grade'] ) ); ?>"><?php
            /* translators: %s: calculated A–E grade. */
            echo esc_html( sprintf( __( 'Calculated grade %s', 'cook-app' ), $grade['grade'] ) );
        ?></span></p><?php else : ?><p class="help"><?php echo esc_html( ( $data['score']['category'] ?? '' ) === 'excluded' ? __( 'Nutrition grade: not applicable', 'cook-app' ) : __( 'Nutrition grade: not enough data', 'cook-app' ) ); ?></p><?php endif; ?>
        <p><?php echo esc_html( $data['serving'] ); ?></p>
        <?php cook_app_food_summary( $tracking->totals( [ [ 'quantity' => 1, 'nutrition' => $data['nutrition'] ] ] ) ); ?>
        <?php if ( ! has_post_thumbnail( $food->ID ) && ! empty( $data['image_credit'] ) ) : ?><p class="help"><?php echo esc_html( $data['image_credit'] ); ?></p><?php endif; ?>
        <?php if ( ! empty( $data['data_source_url'] ) ) : ?><p class="help"><a href="<?php echo esc_url( $data['data_source_url'] ); ?>"><?php esc_html_e( 'Product data: Open Food Facts (ODbL)', 'cook-app' ); ?></a></p><?php endif; ?>
        <?php if ( $data['source_url'] ) : ?><p><a href="<?php echo esc_url( $data['source_url'] ); ?>" rel="noreferrer"><?php esc_html_e( 'Nutrition source', 'cook-app' ); ?></a></p><?php endif; ?>
        <a class="btn" data-food-add data-food-id="<?php echo (int) $food->ID; ?>" data-food-name="<?php echo esc_attr( $food->post_title ); ?>" data-food-serving="<?php echo esc_attr( $data['serving'] ); ?>" href="<?php echo esc_url( add_query_arg( [ 'date' => $tomorrow, 'food_id' => $food->ID, 'kind' => 'planned' ], home_url( '/cook-app/diary' ) ) ); ?>#entry-editor"><?php esc_html_e( 'Add to day', 'cook-app' ); ?></a>

        <div class="food-actions">
            <a class="btn secondary" href="<?php echo esc_url( home_url( '/cook-app/foods/' . $food->ID . '/edit' ) ); ?>"><?php esc_html_e( 'Edit', 'cook-app' ); ?></a>
            <?php cook_app_food_form( 'delete_food', $food->ID ); ?><button class="food-archive" type="submit"><?php esc_html_e( 'Archive food', 'cook-app' ); ?></button></form>
        </div>
    </article>
<?php endforeach; ?>
</div>
<dialog class="food-day-dialog" data-food-dialog aria-labelledby="food-day-title" data-today="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" data-tomorrow="<?php echo esc_attr( $tomorrow ); ?>">
    <div class="food-actions"><h2 id="food-day-title"><?php esc_html_e( 'Add to day', 'cook-app' ); ?></h2><button class="food-archive" type="button" data-food-close><?php esc_html_e( 'Close', 'cook-app' ); ?></button></div>
    <p data-food-selection></p>
    <?php cook_app_food_form( 'save_entry' ); ?>
        <input type="hidden" name="food[food_id]" value="0">
        <label><?php esc_html_e( 'Record as', 'cook-app' ); ?><select name="food[kind]"><option value="planned"><?php esc_html_e( 'Planned', 'cook-app' ); ?></option><option value="eaten"><?php esc_html_e( 'Eaten', 'cook-app' ); ?></option></select></label>
        <div class="food-entry-fields">
            <label><?php esc_html_e( 'Date', 'cook-app' ); ?><input type="date" name="food[date]" value="<?php echo esc_attr( $tomorrow ); ?>" required></label>
            <label><?php esc_html_e( 'Meal', 'cook-app' ); ?><select name="food[slot]">
                <?php foreach ( array_merge( ServiceContainer::default()->planner()->meal_slots(), [ 'snack' => __( 'Snack / drink', 'cook-app' ) ] ) as $slot => $label ) : ?><option value="<?php echo esc_attr( $slot ); ?>" <?php selected( $slot, 'lunch' ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
            </select></label>
            <label><?php esc_html_e( 'Portions', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[quantity]" value="1" required autofocus></label>
        </div>
        <button class="btn" type="submit"><?php esc_html_e( 'Add to day', 'cook-app' ); ?></button>
    </form>
</dialog>
<?php
wp_app_enqueue_script( 'cook-app-foods', COOK_APP_PLUGIN_URL . 'assets/cook-app-foods.js', [], COOK_APP_VERSION, true, 'cook-app' );
include __DIR__ . '/_footer.php';
?>
