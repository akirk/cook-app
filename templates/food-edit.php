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
$edit_id = absint( get_query_var( 'id' ) );
$draft = [];
if ( $edit_id ) {
    try {
        $food = $tracking->owned( $edit_id, FoodTrackingService::FOOD_TYPE );
        $data = $tracking->data( $edit_id );
        $draft = array_merge( $data['nutrition'], $data, [ 'name' => $food->post_title ] );
    } catch ( Exception $error ) {
        status_header( 404 );
        $page_title = __( 'Food not found', 'cook-app' );
        include __DIR__ . '/_header.php';
        echo '<h1>' . esc_html( $page_title ) . '</h1>';
        include __DIR__ . '/_footer.php';
        return;
    }
}
$page_title = $edit_id ? __( 'Edit food', 'cook-app' ) : __( 'Add food', 'cook-app' );
include __DIR__ . '/_header.php';
require_once __DIR__ . '/_food-helpers.php';
cook_app_page_head( $page_title, [ 'current_section' => 'foods' ] );
$flash = cook_app_food_flash();
$draft = array_merge( $draft, $flash['draft'] ?? [] );
?>
<div class="food-editor-layout">
<details class="food-card" <?php echo $edit_id ? '' : 'open'; ?>>
    <summary><?php esc_html_e( 'Import a food page', 'cook-app' ); ?></summary>
    <p class="help"><?php esc_html_e( 'Import previews the nutrition values. Check the portion size before saving.', 'cook-app' ); ?></p>
    <?php cook_app_food_form( 'import', $edit_id ); ?>
        <label><?php esc_html_e( 'Food page URL', 'cook-app' ); ?><input type="url" name="food[source_url]" required value="<?php echo esc_attr( $draft['source_url'] ?? '' ); ?>" placeholder="https://example.com/food"></label>
        <button class="btn secondary" type="submit"><?php esc_html_e( 'Preview import', 'cook-app' ); ?></button>
    </form>
</details>
<section class="food-card" id="food-editor">
    <h2><?php echo esc_html( $edit_id ? __( 'Edit food', 'cook-app' ) : __( 'Save a food or simple meal', 'cook-app' ) ); ?></h2>
    <?php cook_app_food_form( 'save_food', $edit_id ); ?>
        <label><?php esc_html_e( 'Name', 'cook-app' ); ?><input type="text" name="food[name]" required value="<?php echo esc_attr( $draft['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Bread, butter and jam', 'cook-app' ); ?>"></label>
        <label><?php esc_html_e( 'One portion is', 'cook-app' ); ?><input type="text" name="food[serving]" required value="<?php echo esc_attr( $draft['serving'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '1 package (400 g), 1 sandwich, or 100 g', 'cook-app' ); ?>"></label>
        <p class="help"><?php esc_html_e( 'All values below are for that one portion. Leave unknown values blank; zero means a known zero.', 'cook-app' ); ?></p>
        <?php cook_app_food_nutrition_fields( $draft ); ?>
        <?php $score_inputs = $draft['score'] ?? []; ?>
        <fieldset class="food-score-inputs">
            <legend><?php esc_html_e( 'A–E nutrition grade', 'cook-app' ); ?></legend>
            <p class="help"><?php esc_html_e( 'Calculated using the updated Nutri-Score method. Values above remain per portion; the portion weight converts them to 100 g or 100 ml. Unknown inputs stay blank.', 'cook-app' ); ?></p>
            <label><?php esc_html_e( 'Food category', 'cook-app' ); ?><select name="food[score][category]">
                <option value=""><?php esc_html_e( 'Choose a category', 'cook-app' ); ?></option>
                <?php foreach ( ( new \CookApp\NutriScore() )->categories() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $score_inputs['category'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
            </select></label>
            <div class="food-entry-fields">
                <label><?php esc_html_e( 'One portion weighs (g) / contains (ml)', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[score][portion_amount]" value="<?php echo esc_attr( $score_inputs['portion_amount'] ?? '' ); ?>" placeholder="400"></label>
                <label><?php esc_html_e( 'Energy per 100 g/ml (kJ, optional)', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[score][energy_kj_100]" value="<?php echo esc_attr( $score_inputs['energy_kj_100'] ?? '' ); ?>"></label>
                <label><?php esc_html_e( 'Fruit, vegetables and legumes (%)', 'cook-app' ); ?><input type="text" inputmode="decimal" name="food[score][plants_percent]" value="<?php echo esc_attr( $score_inputs['plants_percent'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Unknown', 'cook-app' ); ?>"></label>
            </div>
            <label><?php esc_html_e( 'Beverages: non-nutritive sweeteners?', 'cook-app' ); ?><select name="food[score][sweeteners]">
                <option value=""><?php esc_html_e( 'Unknown / not a beverage', 'cook-app' ); ?></option>
                <option value="no" <?php selected( $score_inputs['sweeteners'] ?? '', 'no' ); ?>><?php esc_html_e( 'No', 'cook-app' ); ?></option>
                <option value="yes" <?php selected( $score_inputs['sweeteners'] ?? '', 'yes' ); ?>><?php esc_html_e( 'Yes', 'cook-app' ); ?></option>
            </select></label>
            <p class="help"><?php esc_html_e( 'If kJ is blank, energy is converted from kcal. Use the qualifying ingredient percentage from the recipe or manufacturer, not a guess. For fats and oils this can include eligible whole-fruit oils. Plain water has grade A; alcohol and infant foods are not graded.', 'cook-app' ); ?> <a href="https://www.santepubliquefrance.fr/sites/default/files/rdd/document/FAQ-updatedAlgo-V11.pdf"><?php esc_html_e( 'Calculation reference', 'cook-app' ); ?></a></p>
        </fieldset>
        <fieldset>
            <legend><?php esc_html_e( 'Food photo', 'cook-app' ); ?></legend>
            <?php $photo_url = $edit_id ? get_the_post_thumbnail_url( $edit_id, 'medium' ) : ''; $photo_url = $photo_url ?: ( $draft['image_url'] ?? '' ) ?: ( $edit_id ? (string) get_post_meta( $edit_id, '_cookbook_backup_image_url', true ) : '' ); ?>
            <?php if ( $photo_url ) : ?><img class="food-photo" src="<?php echo esc_url( $photo_url ); ?>" alt="<?php echo esc_attr( $draft['name'] ?? '' ); ?>"><?php endif; ?>
            <?php if ( current_user_can( 'upload_files' ) ) : ?><label><?php esc_html_e( 'Upload photo', 'cook-app' ); ?><input type="file" name="food_photo" accept="image/jpeg,image/png,image/gif,image/webp,image/avif"></label><?php endif; ?>
            <?php if ( $edit_id && ( has_post_thumbnail( $edit_id ) || get_post_meta( $edit_id, '_cookbook_backup_image_url', true ) ) ) : ?><label><input type="checkbox" name="remove_photo" value="1"><?php esc_html_e( 'Remove uploaded photo', 'cook-app' ); ?></label><?php endif; ?>
            <label><?php esc_html_e( 'Photo URL (optional)', 'cook-app' ); ?><input type="url" name="food[image_url]" value="<?php echo esc_attr( $draft['image_url'] ?? '' ); ?>"></label>
            <label><?php esc_html_e( 'Photo URL credit (optional)', 'cook-app' ); ?><input type="text" name="food[image_credit]" value="<?php echo esc_attr( $draft['image_credit'] ?? '' ); ?>"></label>
            <input type="hidden" name="food[data_source_url]" value="<?php echo esc_attr( $draft['data_source_url'] ?? '' ); ?>">
        </fieldset>
        <label><?php esc_html_e( 'Source URL (optional)', 'cook-app' ); ?><input type="url" name="food[source_url]" value="<?php echo esc_attr( $draft['source_url'] ?? '' ); ?>"></label>
        <div class="food-actions"><button class="btn" type="submit"><?php esc_html_e( 'Save food', 'cook-app' ); ?></button>
            <a href="<?php echo esc_url( home_url( '/cook-app/foods' ) ); ?>"><?php esc_html_e( 'Back to saved foods', 'cook-app' ); ?></a>
        </div>
    </form>
</section>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
