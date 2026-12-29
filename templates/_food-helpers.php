<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Small shared form/render helpers for the personal food module. */
function cook_app_food_form( string $operation, int $id = 0, string $date = '' ): void {
    ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="food-form"<?php echo $operation === 'save_food' ? ' enctype="multipart/form-data"' : ''; ?>>
        <?php wp_nonce_field( 'cookbook_food_tracking' ); ?>
        <input type="hidden" name="action" value="cookbook_food_tracking">
        <input type="hidden" name="operation" value="<?php echo esc_attr( $operation ); ?>">
        <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
        <?php if ( $date !== '' ) : ?>
            <input type="hidden" name="food[date]" value="<?php echo esc_attr( $date ); ?>">
        <?php endif;
}

function cook_app_food_nutrition_fields( array $values ): void {
    $service = \CookApp\ServiceContainer::default()->foodTracking();
    ?>
    <div class="food-nutrition-fields">
        <?php foreach ( $service->fields() as $key => $label ) : ?>
            <label<?php echo in_array( $key, [ 'saturated_fat', 'sugar' ], true ) ? ' class="food-subnutrient"' : ''; ?>><?php echo esc_html( $label ); ?>
                <input type="text" inputmode="decimal" name="food[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $values[ $key ] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Unknown', 'cook-app' ); ?>">
            </label>
        <?php endforeach; ?>
    </div>
    <?php
}

function cook_app_food_summary( array $totals ): void {
    $fields = \CookApp\ServiceContainer::default()->foodTracking()->fields();
    ?>
    <dl class="food-totals">
        <?php foreach ( [ 'calories', 'fat', 'saturated_fat', 'carbs', 'sugar', 'protein', 'fiber', 'salt' ] as $key ) :
            $missing = $totals['missing'][ $key ];
            $value = $totals['values'][ $key ];
            ?>
            <div class="<?php echo in_array( $key, [ 'saturated_fat', 'sugar' ], true ) ? 'food-nutrient-subrow' : ''; ?>">
                <dt><?php echo esc_html( $fields[ $key ] ); ?></dt>
                <dd><?php echo esc_html( $missing && ! $value ? '—' : number_format_i18n( $value, $key === 'calories' ? 0 : 1 ) ); ?><?php if ( $missing && $value ) : ?><span title="<?php esc_attr_e( 'Known subtotal; some nutrition is missing', 'cook-app' ); ?>">+</span><?php endif; ?><?php if ( $missing ) : ?><span class="screen-reader-text"> <?php esc_html_e( 'Incomplete', 'cook-app' ); ?></span><?php endif; ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
    <?php
}

function cook_app_food_flash(): array {
    $key = 'cookbook_food_flash_' . get_current_user_id();
    $flash = get_transient( $key );
    delete_transient( $key );
    $flash = is_array( $flash ) ? $flash : [];
    if ( isset( $flash['error'] ) ) {
        echo '<div class="notice error" role="alert">' . esc_html( $flash['error'] ) . '</div>';
    } elseif ( isset( $flash['message'] ) ) {
        echo '<div class="notice success" role="status">' . esc_html( $flash['message'] ) . '</div>';
    }
    return $flash;
}
