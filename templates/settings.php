<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- variables here are template-local, not actually global.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
use CookApp\App;

if ( ! is_user_logged_in() ) {
    wp_die( esc_html__( 'Not allowed.', 'cook-app' ), 403 );
}

$pref = App::get_user_unit_preference();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- redirect-back flag, harmless to read.
$saved = isset( $_GET['saved'] );

$page_title = __( 'Settings', 'cook-app' );
include __DIR__ . '/_header.php';
?>
<h1><?php esc_html_e( 'Settings', 'cook-app' ); ?></h1>

<?php if ( $saved ) : ?>
    <div class="notice success"><?php esc_html_e( 'Settings saved.', 'cook-app' ); ?></div>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'cookbook_settings' ); ?>
    <input type="hidden" name="action" value="cookbook_settings">

    <label><?php esc_html_e( 'Preferred unit system', 'cook-app' ); ?></label>
    <p class="help"><?php esc_html_e( 'Recipes are stored in their original units. We convert on display when the system differs from your preference.', 'cook-app' ); ?></p>
    <p>
        <label style="display:inline-block;font-weight:normal;margin-right:1rem">
            <input type="radio" name="unit_preference" value="metric" <?php checked( $pref, 'metric' ); ?>>
            <?php esc_html_e( 'Metric (g, kg, ml, l)', 'cook-app' ); ?>
        </label>
        <label style="display:inline-block;font-weight:normal">
            <input type="radio" name="unit_preference" value="imperial" <?php checked( $pref, 'imperial' ); ?>>
            <?php esc_html_e( 'Imperial (oz, lb, tsp, tbsp, cup)', 'cook-app' ); ?>
        </label>
    </p>

    <div class="toolbar">
        <button class="btn" type="submit"><?php esc_html_e( 'Save settings', 'cook-app' ); ?></button>
    </div>
</form>

<?php
$reminders = \CookApp\ServiceContainer::default()->foodReminders();
$reminder_settings = $reminders->settings();
$reminder_status = $reminders->status();
require_once __DIR__ . '/_food-helpers.php';
?>
<section class="food-card" id="food-reminders">
    <h2><?php esc_html_e( 'Food diary reminders', 'cook-app' ); ?></h2>
    <?php cook_app_food_flash(); ?>
    <p><?php esc_html_e( 'A daily email to help you keep your food diary up to date. Reminders are off until you enable them.', 'cook-app' ); ?></p>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="food-form">
        <?php wp_nonce_field( 'cookbook_food_reminders' ); ?>
        <input type="hidden" name="action" value="cookbook_food_reminders">
        <div class="food-entry-fields">
            <label><?php esc_html_e( 'Email reminder', 'cook-app' ); ?><select name="reminder[mode]">
                <option value="off" <?php selected( $reminder_settings['mode'], 'off' ); ?>><?php esc_html_e( 'Off', 'cook-app' ); ?></option>
                <option value="missing" <?php selected( $reminder_settings['mode'], 'missing' ); ?>><?php esc_html_e( 'Only if I have not logged food today', 'cook-app' ); ?></option>
                <option value="daily" <?php selected( $reminder_settings['mode'], 'daily' ); ?>><?php esc_html_e( 'Every day', 'cook-app' ); ?></option>
            </select></label>
            <label><?php esc_html_e( 'Time', 'cook-app' ); ?><input type="time" name="reminder[time]" value="<?php echo esc_attr( $reminder_settings['time'] ); ?>"></label>
        </div>
        <p class="help"><?php
            /* translators: 1: account email, 2: site timezone. */
            echo esc_html( sprintf( __( 'Send to %1$s · Timezone: %2$s', 'cook-app' ), wp_get_current_user()->user_email, wp_timezone_string() ) );
        ?></p>
        <p class="help"><?php esc_html_e( 'Planned meals do not count as logged food. Reminders use this site’s mail service and may arrive late when the site has little traffic.', 'cook-app' ); ?></p>
        <?php if ( $reminder_settings['mode'] !== 'off' && $reminder_status['next'] ) : ?><p class="help"><?php
            /* translators: %s: next scheduled reminder date and time. */
            echo esc_html( sprintf( __( 'Next reminder check: %s', 'cook-app' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $reminder_status['next'] ) ) );
        ?></p><?php endif; ?>
        <?php if ( $reminder_settings['mode'] !== 'off' && $reminder_status['attempt'] !== '' && $reminder_status['attempt'] !== $reminder_status['sent'] ) : ?><p class="notice error"><?php esc_html_e( 'The last reminder could not be handed to the site’s mail service. Please check the site’s email configuration.', 'cook-app' ); ?></p><?php endif; ?>
        <button class="btn" type="submit"><?php esc_html_e( 'Save reminders', 'cook-app' ); ?></button>
    </form>
</section>

<?php if ( current_user_can( 'edit_posts' ) && current_user_can( 'publish_posts' ) ) : ?>
<h2><?php esc_html_e( 'Cookbook backup and restore', 'cook-app' ); ?></h2>
<p><?php esc_html_e( 'Export recipes as standard schema.org JSON-LD for use in other recipe apps. Photos are included as URLs. Use a full backup to also preserve shopping lists, meal plans, history, and preferences.', 'cook-app' ); ?></p>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'cookbook_export_recipes' ); ?>
    <input type="hidden" name="action" value="cookbook_export_recipes">
    <button class="btn" type="submit"><?php esc_html_e( 'Export recipes (JSON-LD)', 'cook-app' ); ?></button>
</form>
<p><?php esc_html_e( 'Download a JSON-LD backup of your recipes, shopping lists, meal plans, cooking history, saved foods, food diary, and preferences. Recipe photos are saved as URLs; image files are not included.', 'cook-app' ); ?></p>
<?php
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- informational redirect count only.
$restored = isset( $_GET['restored'] ) ? absint( $_GET['restored'] ) : null;
if ( $restored !== null ) : ?>
    <div class="notice success"><?php
        /* translators: %d: number of restored entries */
        echo esc_html( sprintf( __( 'Restored %d entries.', 'cook-app' ), $restored ) );
    ?></div>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'cookbook_export_backup' ); ?>
    <input type="hidden" name="action" value="cookbook_export_backup">
    <button class="btn" type="submit"><?php esc_html_e( 'Download backup', 'cook-app' ); ?></button>
</form>
<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'cookbook_restore_backup' ); ?>
    <input type="hidden" name="action" value="cookbook_restore_backup">
    <label for="cookbook-backup"><?php esc_html_e( 'Import recipes or restore a Cook App backup', 'cook-app' ); ?></label>
    <p class="help"><?php esc_html_e( 'Accepts schema.org Recipe JSON-LD files, Cook App backups, and Mealie recipe-export ZIPs. Maximum 10 MB. Restore adds new copies without replacing existing recipes, lists, plans, or history. Repeated restores create duplicates. Your unit preference is restored and household ingredients are merged. Mealie ZIP photos are imported into the media library. JSON-LD photo URLs are retained for reference; upload those photos again after restoring.', 'cook-app' ); ?></p>
    <input id="cookbook-backup" type="file" name="backup" accept=".json,.jsonld,.zip,application/json,application/ld+json,application/zip" required>
    <div class="toolbar"><button class="btn" type="submit"><?php esc_html_e( 'Import file', 'cook-app' ); ?></button></div>
</form>
<?php endif; ?>

<?php include __DIR__ . '/_footer.php'; ?>
