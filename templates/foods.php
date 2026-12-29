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
$draft = [];
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only edit selection.
$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
if ( $edit_id ) {
    try {
        $food = $tracking->owned( $edit_id, FoodTrackingService::FOOD_TYPE );
        $data = $tracking->data( $edit_id );
        $draft = array_merge( $data['nutrition'], $data, [ 'name' => $food->post_title ] );
    } catch ( Exception $error ) {
        $edit_id = 0;
    }
}
$tomorrow = ( new DateTimeImmutable( 'tomorrow', wp_timezone() ) )->format( 'Y-m-d' );
$page_title = __( 'Saved foods', 'cook-app' );
include __DIR__ . '/_header.php';
require_once __DIR__ . '/_food-helpers.php';
cook_app_page_head( $page_title, [ 'current_section' => 'foods', 'subtitle' => __( 'Ready-made meals and everyday favourites. Save label values once and reuse any portion.', 'cook-app' ) ] );
$flash = cook_app_food_flash();
$draft = array_merge( $draft, $flash['draft'] ?? [] );
?>
<div class="food-layout">
<section class="food-card">
    <h2><?php esc_html_e( 'Import a food page', 'cook-app' ); ?></h2>
    <p class="help"><?php esc_html_e( 'Supports Austrian FatSecret pages and pages with schema.org nutrition data. Import previews the values; check the portion size before saving.', 'cook-app' ); ?></p>
    <?php cook_app_food_form( 'import' ); ?>
        <label><?php esc_html_e( 'Food page URL', 'cook-app' ); ?><input type="url" name="food[source_url]" required value="<?php echo esc_attr( $draft['source_url'] ?? '' ); ?>" placeholder="https://www.fatsecret.at/…"></label>
        <button class="btn secondary" type="submit"><?php esc_html_e( 'Preview import', 'cook-app' ); ?></button>
    </form>
</section>
<section class="food-card" id="food-editor">
    <h2><?php echo esc_html( $edit_id ? __( 'Edit food', 'cook-app' ) : __( 'Save a food or simple meal', 'cook-app' ) ); ?></h2>
    <?php cook_app_food_form( 'save_food', $edit_id ); ?>
        <label><?php esc_html_e( 'Name', 'cook-app' ); ?><input type="text" name="food[name]" required value="<?php echo esc_attr( $draft['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Bread, butter and jam', 'cook-app' ); ?>"></label>
        <label><?php esc_html_e( 'One portion is', 'cook-app' ); ?><input type="text" name="food[serving]" required value="<?php echo esc_attr( $draft['serving'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '1 package (400 g), 1 sandwich, or 100 g', 'cook-app' ); ?>"></label>
        <p class="help"><?php esc_html_e( 'All values below are for that one portion. Leave unknown values blank; zero means a known zero.', 'cook-app' ); ?></p>
        <?php cook_app_food_nutrition_fields( $draft ); ?>
        <label><?php esc_html_e( 'Source URL (optional)', 'cook-app' ); ?><input type="url" name="food[source_url]" value="<?php echo esc_attr( $draft['source_url'] ?? '' ); ?>"></label>
        <div class="food-actions"><button class="btn" type="submit"><?php esc_html_e( 'Save food', 'cook-app' ); ?></button>
            <?php if ( $edit_id ) : ?><a href="<?php echo esc_url( home_url( '/cook-app/foods' ) ); ?>"><?php esc_html_e( 'Cancel editing', 'cook-app' ); ?></a><?php endif; ?>
        </div>
    </form>
</section>
</div>
<h2><?php esc_html_e( 'Your foods', 'cook-app' ); ?></h2>
<?php if ( ! $foods ) : ?><p class="notice"><?php esc_html_e( 'Save your first food above, then add it to tomorrow’s lunch without entering its nutrition again.', 'cook-app' ); ?></p><?php endif; ?>
<div class="food-library">
<?php foreach ( $foods as $food ) :
    $data = $tracking->data( $food->ID );
    ?>
    <article class="food-card">
        <h3><?php echo esc_html( $food->post_title ); ?></h3>
        <p><?php echo esc_html( $data['serving'] ); ?></p>
        <?php cook_app_food_summary( $tracking->totals( [ [ 'quantity' => 1, 'nutrition' => $data['nutrition'] ] ] ) ); ?>
        <?php if ( $data['source_url'] ) : ?><p><a href="<?php echo esc_url( $data['source_url'] ); ?>" rel="noreferrer"><?php esc_html_e( 'Nutrition source', 'cook-app' ); ?></a></p><?php endif; ?>
        <?php cook_app_food_form( 'save_entry' ); ?>
            <input type="hidden" name="food[food_id]" value="<?php echo (int) $food->ID; ?>">
            <div class="food-entry-fields">
                <label><?php esc_html_e( 'Date', 'cook-app' ); ?><input type="date" name="food[date]" required value="<?php echo esc_attr( $tomorrow ); ?>"></label>
                <label><?php esc_html_e( 'Meal', 'cook-app' ); ?><select name="food[slot]">
                    <?php foreach ( array_merge( ServiceContainer::default()->planner()->meal_slots(), [ 'snack' => __( 'Snack / drink', 'cook-app' ) ] ) as $slot => $label ) : ?>
                        <option value="<?php echo esc_attr( $slot ); ?>" <?php selected( $slot, 'lunch' ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label><?php esc_html_e( 'Portions', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[quantity]" value="1" required></label>
                <label><?php esc_html_e( 'Record as', 'cook-app' ); ?><select name="food[kind]"><option value="planned"><?php esc_html_e( 'Planned', 'cook-app' ); ?></option><option value="eaten"><?php esc_html_e( 'Eaten', 'cook-app' ); ?></option></select></label>
            </div>
            <button class="btn" type="submit"><?php esc_html_e( 'Add to day', 'cook-app' ); ?></button>
        </form>
        <div class="food-actions">
            <a href="<?php echo esc_url( add_query_arg( 'edit', $food->ID, home_url( '/cook-app/foods' ) ) ); ?>#food-editor"><?php esc_html_e( 'Edit', 'cook-app' ); ?></a>
            <?php cook_app_food_form( 'delete_food', $food->ID ); ?><button class="btn secondary" type="submit"><?php esc_html_e( 'Archive food', 'cook-app' ); ?></button></form>
        </div>
    </article>
<?php endforeach; ?>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
