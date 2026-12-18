<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are render-local state.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

wp_app_enqueue_script(
    'cook-app',
    COOK_APP_PLUGIN_URL . 'assets/cook-app.js',
    array(),
    COOK_APP_VERSION,
    true,
    'cook-app'
);
?>
    </main>

    <?php wp_app_body_close(); ?>
</body>
</html>
