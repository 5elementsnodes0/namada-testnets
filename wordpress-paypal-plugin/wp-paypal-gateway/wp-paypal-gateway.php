<?php
/**
 * Plugin Name:       WP PayPal Gateway
 * Plugin URI:        https://github.com/5elementsnodes0/namada-testnets
 * Description:       Integra PayPal Checkout nel tuo sito WordPress tramite le API REST di PayPal. Supporta pagamenti singoli, donazioni e modalità sandbox per i test.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            5elementsnodes0
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-paypal-gateway
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WPP_VERSION', '1.0.0' );
define( 'WPP_PLUGIN_FILE', __FILE__ );
define( 'WPP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Attivazione del plugin: crea la tabella degli ordini.
 */
function wpp_activate() {
    global $wpdb;

    $table    = $wpdb->prefix . 'wpp_orders';
    $charset  = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS {$table} (
        id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id      VARCHAR(64)         NOT NULL DEFAULT '',
        paypal_id     VARCHAR(64)         NOT NULL DEFAULT '',
        status        VARCHAR(32)         NOT NULL DEFAULT 'pending',
        amount        DECIMAL(10,2)       NOT NULL DEFAULT 0.00,
        currency      VARCHAR(8)          NOT NULL DEFAULT 'EUR',
        payer_email   VARCHAR(191)        NOT NULL DEFAULT '',
        description   VARCHAR(255)        NOT NULL DEFAULT '',
        created_at    DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at    DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY   (id),
        UNIQUE KEY    order_id  (order_id),
        KEY           status    (status)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );

    add_option( 'wpp_db_version', WPP_VERSION );
}
register_activation_hook( __FILE__, 'wpp_activate' );

/**
 * Disattivazione: nessuna azione distruttiva (la tabella rimane).
 */
function wpp_deactivate() {
    // intenzionalmente vuoto
}
register_deactivation_hook( __FILE__, 'wpp_deactivate' );

/**
 * Carica le classi del plugin.
 */
function wpp_load() {
    require_once WPP_PLUGIN_DIR . 'includes/class-wpp-settings.php';
    require_once WPP_PLUGIN_DIR . 'includes/class-wpp-paypal-api.php';
    require_once WPP_PLUGIN_DIR . 'includes/class-wpp-order.php';
    require_once WPP_PLUGIN_DIR . 'includes/class-wpp-shortcode.php';
    require_once WPP_PLUGIN_DIR . 'includes/class-wpp-ajax.php';

    WPP_Settings::init();
    WPP_Shortcode::init();
    WPP_Ajax::init();
}
add_action( 'plugins_loaded', 'wpp_load' );
