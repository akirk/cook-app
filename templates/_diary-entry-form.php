<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<details class="diary-editor" id="entry-editor" data-editing="<?php echo $edit_id ? 'true' : 'false'; ?>" <?php echo $open_editor ? 'open' : ''; ?>>
    <summary><?php echo esc_html( $edit_id ? __( 'Edit entry', 'cook-app' ) : __( 'Add food', 'cook-app' ) ); ?></summary>
    <?php cook_app_food_form( 'save_entry', $edit_id ); ?>
        <input type="hidden" name="food[return_view]" value="<?php echo esc_attr( $view ); ?>">
        <label><?php esc_html_e( 'Saved food', 'cook-app' ); ?><select name="food[food_id]">
            <?php
            $food_ids = array_map( function( $food ) { return (int) $food->ID; }, $foods );
            if ( $edit_id && ! empty( $draft['food_id'] ) && ! in_array( (int) $draft['food_id'], $food_ids, true ) ) : ?>
                <option value="<?php echo (int) $draft['food_id']; ?>" selected><?php echo esc_html( $draft['name'] . ' — ' . $draft['serving'] ); ?></option>
            <?php endif; ?>
            <?php foreach ( $foods as $food ) : $data = $tracking->data( $food->ID ); ?>
                <option value="<?php echo (int) $food->ID; ?>" <?php selected( $draft['food_id'] ?? 0, $food->ID ); ?>><?php echo esc_html( $food->post_title . ' — ' . $data['serving'] ); ?></option>
            <?php endforeach; ?>
            <option value="0" <?php selected( $draft['food_id'] ?? 0, 0 ); ?>><?php esc_html_e( 'Something else…', 'cook-app' ); ?></option>
        </select></label>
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
        <p class="help" data-saved-food-help><?php esc_html_e( 'Portions use the saved serving size. Use 0.5 for half.', 'cook-app' ); ?></p>
        <details class="diary-quick-entry" data-quick-entry <?php echo empty( $draft['food_id'] ) ? 'open' : ''; ?>>
            <summary><?php esc_html_e( 'Describe your meal', 'cook-app' ); ?></summary>
            <label><?php esc_html_e( 'Description', 'cook-app' ); ?><input type="text" name="food[name]" value="<?php echo esc_attr( $draft['name'] ?? '' ); ?>"></label>
            <label><?php esc_html_e( 'One portion is', 'cook-app' ); ?><input type="text" name="food[serving]" value="<?php echo esc_attr( $draft['serving'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '1 sandwich', 'cook-app' ); ?>"></label>
            <details class="diary-optional-nutrition"><summary><?php esc_html_e( 'Nutrition (optional)', 'cook-app' ); ?></summary><?php cook_app_food_nutrition_fields( $draft ); ?></details>
        </details>
        <div class="food-actions"><button class="btn" type="submit"><?php esc_html_e( 'Save entry', 'cook-app' ); ?></button><a href="<?php echo esc_url( home_url( '/cook-app/foods' ) ); ?>"><?php esc_html_e( 'Manage saved foods', 'cook-app' ); ?></a>
            <?php if ( $edit_id ) : ?><a href="<?php echo esc_url( add_query_arg( 'date', $date, home_url( '/cook-app/diary' ) ) ); ?>"><?php esc_html_e( 'Cancel editing', 'cook-app' ); ?></a><?php endif; ?>
        </div>
    </form>
</details>
