<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Gestione della pagina di impostazioni in wp-admin.
 */
class WPP_Settings {

    const OPTION_GROUP = 'wpp_settings_group';
    const OPTION_NAME  = 'wpp_options';
    const PAGE_SLUG    = 'wp-paypal-gateway';

    public static function init() {
        add_action( 'admin_menu',            [ __CLASS__, 'add_menu' ] );
        add_action( 'admin_init',            [ __CLASS__, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_admin_assets' ] );
    }

    public static function add_menu() {
        add_options_page(
            __( 'WP PayPal Gateway', 'wp-paypal-gateway' ),
            __( 'PayPal Gateway', 'wp-paypal-gateway' ),
            'manage_options',
            self::PAGE_SLUG,
            [ __CLASS__, 'render_page' ]
        );
    }

    public static function register_settings() {
        register_setting(
            self::OPTION_GROUP,
            self::OPTION_NAME,
            [ 'sanitize_callback' => [ __CLASS__, 'sanitize' ] ]
        );

        /* ----- Sezione: Modalità ----- */
        add_settings_section(
            'wpp_section_mode',
            __( 'Modalità operativa', 'wp-paypal-gateway' ),
            '__return_false',
            self::PAGE_SLUG
        );

        add_settings_field(
            'sandbox',
            __( 'Ambiente', 'wp-paypal-gateway' ),
            [ __CLASS__, 'field_sandbox' ],
            self::PAGE_SLUG,
            'wpp_section_mode'
        );

        /* ----- Sezione: Credenziali Sandbox ----- */
        add_settings_section(
            'wpp_section_sandbox',
            __( 'Credenziali Sandbox (test)', 'wp-paypal-gateway' ),
            '__return_false',
            self::PAGE_SLUG
        );

        add_settings_field( 'sandbox_client_id',     __( 'Client ID Sandbox', 'wp-paypal-gateway' ),     [ __CLASS__, 'field_sandbox_client_id' ],     self::PAGE_SLUG, 'wpp_section_sandbox' );
        add_settings_field( 'sandbox_client_secret', __( 'Client Secret Sandbox', 'wp-paypal-gateway' ), [ __CLASS__, 'field_sandbox_client_secret' ], self::PAGE_SLUG, 'wpp_section_sandbox' );

        /* ----- Sezione: Credenziali Live ----- */
        add_settings_section(
            'wpp_section_live',
            __( 'Credenziali Live (produzione)', 'wp-paypal-gateway' ),
            '__return_false',
            self::PAGE_SLUG
        );

        add_settings_field( 'live_client_id',     __( 'Client ID Live', 'wp-paypal-gateway' ),     [ __CLASS__, 'field_live_client_id' ],     self::PAGE_SLUG, 'wpp_section_live' );
        add_settings_field( 'live_client_secret', __( 'Client Secret Live', 'wp-paypal-gateway' ), [ __CLASS__, 'field_live_client_secret' ], self::PAGE_SLUG, 'wpp_section_live' );

        /* ----- Sezione: Impostazioni pagamento ----- */
        add_settings_section(
            'wpp_section_payment',
            __( 'Impostazioni pagamento', 'wp-paypal-gateway' ),
            '__return_false',
            self::PAGE_SLUG
        );

        add_settings_field( 'currency',         __( 'Valuta', 'wp-paypal-gateway' ),                   [ __CLASS__, 'field_currency' ],         self::PAGE_SLUG, 'wpp_section_payment' );
        add_settings_field( 'default_amount',   __( 'Importo predefinito (€)', 'wp-paypal-gateway' ),   [ __CLASS__, 'field_default_amount' ],   self::PAGE_SLUG, 'wpp_section_payment' );
        add_settings_field( 'success_url',      __( 'URL di successo', 'wp-paypal-gateway' ),            [ __CLASS__, 'field_success_url' ],      self::PAGE_SLUG, 'wpp_section_payment' );
        add_settings_field( 'cancel_url',       __( 'URL di annullamento', 'wp-paypal-gateway' ),        [ __CLASS__, 'field_cancel_url' ],       self::PAGE_SLUG, 'wpp_section_payment' );
        add_settings_field( 'notification_email', __( 'Email notifiche', 'wp-paypal-gateway' ),          [ __CLASS__, 'field_notification_email' ], self::PAGE_SLUG, 'wpp_section_payment' );
    }

    /* ---------- Sanitizzazione ---------- */

    public static function sanitize( $input ) {
        $clean = [];

        $clean['sandbox']            = ! empty( $input['sandbox'] ) ? 1 : 0;
        $clean['sandbox_client_id']  = sanitize_text_field( $input['sandbox_client_id'] ?? '' );
        $clean['live_client_id']     = sanitize_text_field( $input['live_client_id'] ?? '' );
        $clean['currency']           = sanitize_text_field( $input['currency'] ?? 'EUR' );
        $clean['default_amount']     = abs( floatval( $input['default_amount'] ?? 0 ) );
        $clean['success_url']        = esc_url_raw( $input['success_url'] ?? '' );
        $clean['cancel_url']         = esc_url_raw( $input['cancel_url'] ?? '' );
        $clean['notification_email'] = sanitize_email( $input['notification_email'] ?? '' );

        /* I secret vengono salvati solo se non sono vuoti (evita di sovrascrivere con stringa vuota). */
        $existing = self::get();
        $clean['sandbox_client_secret'] = ! empty( $input['sandbox_client_secret'] )
            ? sanitize_text_field( $input['sandbox_client_secret'] )
            : ( $existing['sandbox_client_secret'] ?? '' );

        $clean['live_client_secret'] = ! empty( $input['live_client_secret'] )
            ? sanitize_text_field( $input['live_client_secret'] )
            : ( $existing['live_client_secret'] ?? '' );

        return $clean;
    }

    /* ---------- Getter ---------- */

    public static function get( $key = null ) {
        $defaults = [
            'sandbox'               => 1,
            'sandbox_client_id'     => '',
            'sandbox_client_secret' => '',
            'live_client_id'        => '',
            'live_client_secret'    => '',
            'currency'              => 'EUR',
            'default_amount'        => 10.00,
            'success_url'           => home_url( '/pagamento-completato/' ),
            'cancel_url'            => home_url( '/pagamento-annullato/' ),
            'notification_email'    => get_option( 'admin_email' ),
        ];

        $opts = wp_parse_args( (array) get_option( self::OPTION_NAME, [] ), $defaults );

        if ( $key !== null ) {
            return $opts[ $key ] ?? null;
        }

        return $opts;
    }

    public static function is_sandbox() {
        return (bool) self::get( 'sandbox' );
    }

    public static function client_id() {
        return self::is_sandbox()
            ? self::get( 'sandbox_client_id' )
            : self::get( 'live_client_id' );
    }

    public static function client_secret() {
        return self::is_sandbox()
            ? self::get( 'sandbox_client_secret' )
            : self::get( 'live_client_secret' );
    }

    /* ---------- Render fields ---------- */

    public static function field_sandbox() {
        $val = self::get( 'sandbox' );
        ?>
        <label>
            <input type="checkbox" name="wpp_options[sandbox]" value="1" <?php checked( $val, 1 ); ?>>
            <?php esc_html_e( 'Attiva modalità Sandbox (consigliato durante i test)', 'wp-paypal-gateway' ); ?>
        </label>
        <?php
    }

    public static function field_sandbox_client_id() {
        $val = self::get( 'sandbox_client_id' );
        echo '<input type="text" class="regular-text" name="wpp_options[sandbox_client_id]" value="' . esc_attr( $val ) . '">';
    }

    public static function field_sandbox_client_secret() {
        echo '<input type="password" class="regular-text" name="wpp_options[sandbox_client_secret]" value="" placeholder="' . esc_attr__( 'Lascia vuoto per mantenere il valore attuale', 'wp-paypal-gateway' ) . '">';
    }

    public static function field_live_client_id() {
        $val = self::get( 'live_client_id' );
        echo '<input type="text" class="regular-text" name="wpp_options[live_client_id]" value="' . esc_attr( $val ) . '">';
    }

    public static function field_live_client_secret() {
        echo '<input type="password" class="regular-text" name="wpp_options[live_client_secret]" value="" placeholder="' . esc_attr__( 'Lascia vuoto per mantenere il valore attuale', 'wp-paypal-gateway' ) . '">';
    }

    public static function field_currency() {
        $val  = self::get( 'currency' );
        $list = [ 'EUR' => 'EUR – Euro', 'USD' => 'USD – Dollaro USA', 'GBP' => 'GBP – Sterlina', 'CHF' => 'CHF – Franco svizzero' ];
        echo '<select name="wpp_options[currency]">';
        foreach ( $list as $code => $label ) {
            echo '<option value="' . esc_attr( $code ) . '" ' . selected( $val, $code, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select>';
    }

    public static function field_default_amount() {
        $val = self::get( 'default_amount' );
        echo '<input type="number" step="0.01" min="0.01" class="small-text" name="wpp_options[default_amount]" value="' . esc_attr( $val ) . '">';
    }

    public static function field_success_url() {
        $val = self::get( 'success_url' );
        echo '<input type="url" class="regular-text" name="wpp_options[success_url]" value="' . esc_attr( $val ) . '">';
        echo '<p class="description">' . esc_html__( 'Pagina a cui reindirizzare dopo un pagamento riuscito.', 'wp-paypal-gateway' ) . '</p>';
    }

    public static function field_cancel_url() {
        $val = self::get( 'cancel_url' );
        echo '<input type="url" class="regular-text" name="wpp_options[cancel_url]" value="' . esc_attr( $val ) . '">';
        echo '<p class="description">' . esc_html__( 'Pagina a cui reindirizzare se il pagatore annulla.', 'wp-paypal-gateway' ) . '</p>';
    }

    public static function field_notification_email() {
        $val = self::get( 'notification_email' );
        echo '<input type="email" class="regular-text" name="wpp_options[notification_email]" value="' . esc_attr( $val ) . '">';
        echo '<p class="description">' . esc_html__( 'Indirizzo che riceve l\'email di notifica ad ogni pagamento completato.', 'wp-paypal-gateway' ) . '</p>';
    }

    /* ---------- Render pagina ---------- */

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $sandbox = self::is_sandbox();
        ?>
        <div class="wrap wpp-admin-wrap">
            <h1><?php esc_html_e( 'WP PayPal Gateway — Impostazioni', 'wp-paypal-gateway' ); ?></h1>

            <?php if ( $sandbox ) : ?>
                <div class="notice notice-warning inline">
                    <p><?php esc_html_e( 'Stai operando in modalità SANDBOX. I pagamenti non sono reali.', 'wp-paypal-gateway' ); ?></p>
                </div>
            <?php else : ?>
                <div class="notice notice-success inline">
                    <p><?php esc_html_e( 'Modalità LIVE attiva. I pagamenti sono reali.', 'wp-paypal-gateway' ); ?></p>
                </div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php
                settings_fields( self::OPTION_GROUP );
                do_settings_sections( self::PAGE_SLUG );
                submit_button( __( 'Salva impostazioni', 'wp-paypal-gateway' ) );
                ?>
            </form>

            <hr>
            <h2><?php esc_html_e( 'Come usare il plugin', 'wp-paypal-gateway' ); ?></h2>
            <p><?php esc_html_e( 'Inserisci il seguente shortcode in qualsiasi pagina o post:', 'wp-paypal-gateway' ); ?></p>
            <pre style="background:#f0f0f0;padding:12px;border-radius:4px;">[paypal_checkout]
[paypal_checkout amount="25.00" description="Donazione"]
[paypal_checkout amount="49.90" description="Abbonamento mensile" button_label="Paga ora"]</pre>
        </div>
        <?php
    }

    public static function enqueue_admin_assets( $hook ) {
        if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
            return;
        }
        wp_enqueue_style( 'wpp-admin', WPP_PLUGIN_URL . 'assets/css/admin.css', [], WPP_VERSION );
    }
}
