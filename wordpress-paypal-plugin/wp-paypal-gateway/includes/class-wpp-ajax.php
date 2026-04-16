<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Gestione delle chiamate AJAX dal frontend PayPal JS SDK.
 *
 * Flusso:
 *   1. Browser chiama wpp_create_order  → il server crea l'ordine su PayPal e restituisce il paypal_order_id.
 *   2. PayPal JS mostra il popup di conferma al pagatore.
 *   3. Browser chiama wpp_capture_order → il server cattura il pagamento e aggiorna il DB.
 */
class WPP_Ajax {

    public static function init() {
        add_action( 'wp_ajax_wpp_create_order',  [ __CLASS__, 'create_order' ] );
        add_action( 'wp_ajax_nopriv_wpp_create_order', [ __CLASS__, 'create_order' ] );

        add_action( 'wp_ajax_wpp_capture_order',  [ __CLASS__, 'capture_order' ] );
        add_action( 'wp_ajax_nopriv_wpp_capture_order', [ __CLASS__, 'capture_order' ] );
    }

    /* ---- Step 1: Crea ordine ---- */

    public static function create_order() {
        self::verify_nonce();

        $amount      = abs( floatval( $_POST['amount'] ?? 0 ) );
        $currency    = strtoupper( sanitize_text_field( $_POST['currency'] ?? 'EUR' ) );
        $description = sanitize_text_field( $_POST['description'] ?? '' );

        if ( $amount <= 0 ) {
            wp_send_json_error( [ 'message' => __( 'Importo non valido.', 'wp-paypal-gateway' ) ] );
        }

        /* Crea ordine nel DB locale */
        $order_id = WPP_Order::create( compact( 'amount', 'currency', 'description' ) );
        if ( ! $order_id ) {
            wp_send_json_error( [ 'message' => __( 'Errore nella creazione dell\'ordine.', 'wp-paypal-gateway' ) ] );
        }

        /* Crea ordine su PayPal */
        $paypal_response = WPP_PayPal_API::create_order( $amount, $currency, $description, $order_id );
        if ( is_wp_error( $paypal_response ) ) {
            wp_send_json_error( [ 'message' => $paypal_response->get_error_message() ] );
        }

        wp_send_json_success( [
            'paypal_order_id' => $paypal_response['id'],
            'local_order_id'  => $order_id,
        ] );
    }

    /* ---- Step 2: Cattura ordine ---- */

    public static function capture_order() {
        self::verify_nonce();

        $paypal_order_id = sanitize_text_field( $_POST['paypal_order_id'] ?? '' );
        $local_order_id  = sanitize_text_field( $_POST['local_order_id'] ?? '' );

        if ( empty( $paypal_order_id ) || empty( $local_order_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Dati ordine mancanti.', 'wp-paypal-gateway' ) ] );
        }

        $capture = WPP_PayPal_API::capture_order( $paypal_order_id );
        if ( is_wp_error( $capture ) ) {
            wp_send_json_error( [ 'message' => $capture->get_error_message() ] );
        }

        $status      = strtolower( $capture['status'] ?? 'unknown' );
        $payer_email = $capture['payer']['email_address'] ?? '';

        /* Aggiorna DB locale */
        WPP_Order::update_after_capture( $local_order_id, $paypal_order_id, $status, $payer_email );

        /* Notifica email admin */
        if ( $status === 'completed' ) {
            self::send_notification( $local_order_id, $paypal_order_id, $payer_email, $capture );
        }

        wp_send_json_success( [
            'status'      => $status,
            'redirect'    => WPP_Settings::get( 'success_url' ),
            'transaction' => $capture['purchase_units'][0]['payments']['captures'][0]['id'] ?? '',
        ] );
    }

    /* ---- Helper ---- */

    private static function verify_nonce() {
        if ( ! check_ajax_referer( 'wpp_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Richiesta non autorizzata.', 'wp-paypal-gateway' ) ] );
        }
    }

    private static function send_notification( $order_id, $paypal_id, $payer_email, $capture ) {
        $to      = WPP_Settings::get( 'notification_email' );
        $subject = sprintf( __( '[%s] Pagamento ricevuto – %s', 'wp-paypal-gateway' ), get_bloginfo( 'name' ), $order_id );

        $unit   = $capture['purchase_units'][0] ?? [];
        $cap    = $unit['payments']['captures'][0] ?? [];
        $amount = ( $cap['amount']['value'] ?? '?' ) . ' ' . ( $cap['amount']['currency_code'] ?? '' );

        $body  = sprintf( __( "Hai ricevuto un pagamento!\n\nOrdine: %s\nPayPal ID: %s\nImporto: %s\nPagante: %s\n", 'wp-paypal-gateway' ), $order_id, $paypal_id, $amount, $payer_email );

        wp_mail( $to, $subject, $body );
    }
}
