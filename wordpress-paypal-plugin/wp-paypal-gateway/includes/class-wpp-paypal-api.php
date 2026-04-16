<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Wrapper per le API REST di PayPal v2.
 * Documentazione: https://developer.paypal.com/api/orders/v2/
 */
class WPP_PayPal_API {

    const SANDBOX_BASE = 'https://api-m.sandbox.paypal.com';
    const LIVE_BASE    = 'https://api-m.paypal.com';

    /** @var string|null Token OAuth2 in cache per la richiesta corrente. */
    private static $access_token = null;

    /* ---------------------------------------------------------- */
    /* Metodi pubblici                                             */
    /* ---------------------------------------------------------- */

    /**
     * Restituisce la base URL in base alla modalità corrente.
     */
    public static function base_url() {
        return WPP_Settings::is_sandbox() ? self::SANDBOX_BASE : self::LIVE_BASE;
    }

    /**
     * Ottiene un token OAuth2 dalle credenziali client_id / client_secret.
     *
     * @return string|WP_Error
     */
    public static function get_access_token() {
        if ( self::$access_token ) {
            return self::$access_token;
        }

        $client_id     = WPP_Settings::client_id();
        $client_secret = WPP_Settings::client_secret();

        if ( empty( $client_id ) || empty( $client_secret ) ) {
            return new WP_Error( 'wpp_missing_credentials', __( 'Client ID o Client Secret non configurati.', 'wp-paypal-gateway' ) );
        }

        $response = wp_remote_post(
            self::base_url() . '/v1/oauth2/token',
            [
                'headers' => [
                    'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $client_secret ),
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ],
                'body'    => 'grant_type=client_credentials',
                'timeout' => 20,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( empty( $body['access_token'] ) ) {
            $msg = $body['error_description'] ?? __( 'Impossibile ottenere il token di accesso PayPal.', 'wp-paypal-gateway' );
            return new WP_Error( 'wpp_token_error', $msg );
        }

        self::$access_token = $body['access_token'];
        return self::$access_token;
    }

    /**
     * Crea un ordine PayPal v2.
     *
     * @param float  $amount      Importo con due decimali.
     * @param string $currency    Codice valuta ISO 4217 (es. 'EUR').
     * @param string $description Descrizione dell'acquisto.
     * @param string $order_id    ID interno del tuo sito.
     *
     * @return array|WP_Error   Risposta decodificata da PayPal.
     */
    public static function create_order( $amount, $currency, $description, $order_id ) {
        $token = self::get_access_token();
        if ( is_wp_error( $token ) ) {
            return $token;
        }

        $payload = [
            'intent'         => 'CAPTURE',
            'purchase_units' => [
                [
                    'reference_id' => $order_id,
                    'description'  => $description,
                    'amount'       => [
                        'currency_code' => strtoupper( $currency ),
                        'value'         => number_format( (float) $amount, 2, '.', '' ),
                    ],
                ],
            ],
            'application_context' => [
                'return_url'          => WPP_Settings::get( 'success_url' ),
                'cancel_url'          => WPP_Settings::get( 'cancel_url' ),
                'brand_name'          => get_bloginfo( 'name' ),
                'landing_page'        => 'NO_PREFERENCE',
                'user_action'         => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ],
        ];

        return self::post( '/v2/checkout/orders', $payload, $token );
    }

    /**
     * Cattura (finalizza) un ordine PayPal già approvato dal pagatore.
     *
     * @param string $paypal_order_id ID ordine restituito da PayPal.
     *
     * @return array|WP_Error
     */
    public static function capture_order( $paypal_order_id ) {
        $token = self::get_access_token();
        if ( is_wp_error( $token ) ) {
            return $token;
        }

        return self::post(
            '/v2/checkout/orders/' . rawurlencode( $paypal_order_id ) . '/capture',
            [],
            $token
        );
    }

    /**
     * Recupera i dettagli di un ordine esistente.
     *
     * @param string $paypal_order_id
     *
     * @return array|WP_Error
     */
    public static function get_order( $paypal_order_id ) {
        $token = self::get_access_token();
        if ( is_wp_error( $token ) ) {
            return $token;
        }

        return self::get( '/v2/checkout/orders/' . rawurlencode( $paypal_order_id ), $token );
    }

    /* ---------------------------------------------------------- */
    /* Helper HTTP privati                                         */
    /* ---------------------------------------------------------- */

    private static function post( $endpoint, $payload, $token ) {
        $response = wp_remote_post(
            self::base_url() . $endpoint,
            [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                    'Prefer'        => 'return=representation',
                ],
                'body'    => wp_json_encode( $payload ),
                'timeout' => 30,
            ]
        );

        return self::parse( $response );
    }

    private static function get( $endpoint, $token ) {
        $response = wp_remote_get(
            self::base_url() . $endpoint,
            [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                ],
                'timeout' => 20,
            ]
        );

        return self::parse( $response );
    }

    private static function parse( $response ) {
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code >= 400 ) {
            $msg = $body['message'] ?? sprintf( __( 'Errore PayPal HTTP %d', 'wp-paypal-gateway' ), $code );
            return new WP_Error( 'wpp_paypal_api_error', $msg, [ 'status' => $code, 'body' => $body ] );
        }

        return $body;
    }
}
