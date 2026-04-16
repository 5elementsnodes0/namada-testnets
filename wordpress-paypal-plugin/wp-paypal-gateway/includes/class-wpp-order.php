<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * CRUD per la tabella wp_wpp_orders.
 */
class WPP_Order {

    /** @var string */
    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'wpp_orders';
    }

    /**
     * Genera un ID ordine univoco.
     */
    public static function generate_order_id() {
        return 'WPP-' . strtoupper( wp_generate_password( 10, false ) );
    }

    /**
     * Crea un nuovo record ordine con stato "pending".
     *
     * @param array $data { amount, currency, description }
     * @return string|false  order_id oppure false in caso di errore DB.
     */
    public static function create( array $data ) {
        global $wpdb;

        $order_id = self::generate_order_id();

        $inserted = $wpdb->insert(
            self::table(),
            [
                'order_id'    => $order_id,
                'status'      => 'pending',
                'amount'      => (float) ( $data['amount'] ?? 0 ),
                'currency'    => sanitize_text_field( $data['currency'] ?? 'EUR' ),
                'description' => sanitize_text_field( $data['description'] ?? '' ),
            ],
            [ '%s', '%s', '%f', '%s', '%s' ]
        );

        return $inserted ? $order_id : false;
    }

    /**
     * Aggiorna un ordine dopo la capture PayPal.
     */
    public static function update_after_capture( $order_id, $paypal_order_id, $status, $payer_email = '' ) {
        global $wpdb;

        return $wpdb->update(
            self::table(),
            [
                'paypal_id'   => sanitize_text_field( $paypal_order_id ),
                'status'      => sanitize_text_field( $status ),
                'payer_email' => sanitize_email( $payer_email ),
            ],
            [ 'order_id' => $order_id ],
            [ '%s', '%s', '%s' ],
            [ '%s' ]
        );
    }

    /**
     * Recupera un ordine per order_id interno.
     *
     * @return object|null
     */
    public static function get_by_order_id( $order_id ) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM ' . self::table() . ' WHERE order_id = %s LIMIT 1',
                $order_id
            )
        );
    }

    /**
     * Recupera un ordine per paypal_id.
     *
     * @return object|null
     */
    public static function get_by_paypal_id( $paypal_id ) {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM ' . self::table() . ' WHERE paypal_id = %s LIMIT 1',
                $paypal_id
            )
        );
    }

    /**
     * Elenca gli ultimi ordini (usato nel futuro pannello admin).
     *
     * @param int $limit
     * @return array
     */
    public static function get_recent( $limit = 20 ) {
        global $wpdb;

        $limit = (int) $limit;
        return $wpdb->get_results(
            'SELECT * FROM ' . self::table() . " ORDER BY created_at DESC LIMIT {$limit}"
        );
    }
}
