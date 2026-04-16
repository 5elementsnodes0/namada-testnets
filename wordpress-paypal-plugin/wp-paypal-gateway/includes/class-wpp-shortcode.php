<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Shortcode [paypal_checkout] e relativi assets frontend.
 *
 * Attributi disponibili:
 *   amount       (float)  – importo; default = opzione admin
 *   currency     (string) – codice valuta ISO; default = opzione admin
 *   description  (string) – descrizione visibile al pagatore
 *   button_label (string) – testo del pulsante PayPal
 *   allow_custom (bool)   – mostra campo importo modificabile dall'utente
 */
class WPP_Shortcode {

    public static function init() {
        add_shortcode( 'paypal_checkout', [ __CLASS__, 'render' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'maybe_enqueue' ] );
    }

    /**
     * Accoda CSS/JS solo quando il post contiene lo shortcode.
     */
    public static function maybe_enqueue() {
        global $post;
        if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'paypal_checkout' ) ) {
            self::enqueue_assets();
        }
    }

    public static function enqueue_assets() {
        $client_id = WPP_Settings::client_id();
        $currency  = WPP_Settings::get( 'currency' );

        /* SDK PayPal — caricato direttamente da CDN PayPal */
        if ( $client_id ) {
            wp_enqueue_script(
                'paypal-sdk',
                add_query_arg(
                    [
                        'client-id' => $client_id,
                        'currency'  => $currency,
                        'intent'    => 'capture',
                        'locale'    => 'it_IT',
                    ],
                    'https://www.paypal.com/sdk/js'
                ),
                [],
                null,
                true
            );
        }

        wp_enqueue_style( 'wpp-frontend', WPP_PLUGIN_URL . 'assets/css/frontend.css', [], WPP_VERSION );
        wp_enqueue_script( 'wpp-frontend', WPP_PLUGIN_URL . 'assets/js/frontend.js', [ 'jquery' ], WPP_VERSION, true );

        wp_localize_script( 'wpp-frontend', 'wppData', [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( 'wpp_nonce' ),
            'isSandbox' => WPP_Settings::is_sandbox(),
            'i18n'      => [
                'processing' => __( 'Elaborazione in corso…', 'wp-paypal-gateway' ),
                'success'    => __( 'Pagamento completato!', 'wp-paypal-gateway' ),
                'error'      => __( 'Si è verificato un errore. Riprova.', 'wp-paypal-gateway' ),
            ],
        ] );
    }

    /**
     * Render dello shortcode.
     */
    public static function render( $atts ) {
        $opts = WPP_Settings::get();

        $atts = shortcode_atts(
            [
                'amount'       => $opts['default_amount'],
                'currency'     => $opts['currency'],
                'description'  => __( 'Pagamento', 'wp-paypal-gateway' ),
                'button_label' => __( 'Paga con PayPal', 'wp-paypal-gateway' ),
                'allow_custom' => 'false',
            ],
            $atts,
            'paypal_checkout'
        );

        $amount       = abs( floatval( $atts['amount'] ) );
        $currency     = strtoupper( sanitize_text_field( $atts['currency'] ) );
        $description  = sanitize_text_field( $atts['description'] );
        $allow_custom = filter_var( $atts['allow_custom'], FILTER_VALIDATE_BOOLEAN );

        if ( ! WPP_Settings::client_id() ) {
            if ( current_user_can( 'manage_options' ) ) {
                return '<div class="wpp-notice wpp-notice--warning">' .
                    esc_html__( 'WP PayPal Gateway: configura le credenziali nelle Impostazioni.', 'wp-paypal-gateway' ) .
                    '</div>';
            }
            return '';
        }

        self::enqueue_assets(); // assicura assets anche con page builders

        /* ID univoco per permettere più shortcode nella stessa pagina */
        $uid = 'wpp-' . wp_generate_password( 6, false );

        ob_start();
        ?>
        <div class="wpp-checkout-wrap" id="<?php echo esc_attr( $uid ); ?>"
             data-amount="<?php echo esc_attr( $amount ); ?>"
             data-currency="<?php echo esc_attr( $currency ); ?>"
             data-description="<?php echo esc_attr( $description ); ?>">

            <?php if ( WPP_Settings::is_sandbox() ) : ?>
                <div class="wpp-sandbox-badge"><?php esc_html_e( 'MODALITÀ TEST', 'wp-paypal-gateway' ); ?></div>
            <?php endif; ?>

            <div class="wpp-summary">
                <span class="wpp-description"><?php echo esc_html( $description ); ?></span>
                <span class="wpp-amount">
                    <?php if ( $allow_custom ) : ?>
                        <input type="number" class="wpp-custom-amount"
                               step="0.01" min="0.01"
                               value="<?php echo esc_attr( number_format( $amount, 2, '.', '' ) ); ?>"
                               aria-label="<?php esc_attr_e( 'Importo', 'wp-paypal-gateway' ); ?>">
                        <span class="wpp-currency"><?php echo esc_html( $currency ); ?></span>
                    <?php else : ?>
                        <?php echo esc_html( number_format( $amount, 2, ',', '.' ) . ' ' . $currency ); ?>
                    <?php endif; ?>
                </span>
            </div>

            <div class="wpp-paypal-button-container"></div>
            <div class="wpp-messages" role="alert" aria-live="polite"></div>
        </div>
        <?php
        return ob_get_clean();
    }
}
