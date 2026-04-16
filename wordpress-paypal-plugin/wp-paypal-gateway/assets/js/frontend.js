/* global paypal, wppData, jQuery */
/**
 * WP PayPal Gateway – Frontend JS
 *
 * Inizializza i PayPal Smart Payment Buttons per ogni .wpp-checkout-wrap
 * presente nella pagina e gestisce le chiamate AJAX al backend WordPress.
 */
(function ($) {
    'use strict';

    /**
     * Legge l'importo corrente dal wrapper (supporta campo editabile).
     */
    function getAmount(wrap) {
        var custom = wrap.find('.wpp-custom-amount');
        if (custom.length) {
            var val = parseFloat(custom.val());
            return isNaN(val) || val <= 0 ? parseFloat(wrap.data('amount')) : val;
        }
        return parseFloat(wrap.data('amount'));
    }

    function setMessage(wrap, type, text) {
        var $msg = wrap.find('.wpp-messages').removeClass('is-processing is-success is-error');
        if (type) {
            $msg.addClass('is-' + type);
        }
        $msg.html(text);
    }

    function initButtons(wrap) {
        var $wrap = $(wrap);

        if (typeof paypal === 'undefined') {
            if (wppData.isSandbox) {
                setMessage($wrap, 'error', 'PayPal SDK non caricato. Controlla il Client ID nelle impostazioni.');
            }
            return;
        }

        paypal.Buttons({
            style: {
                layout: 'vertical',
                color:  'blue',
                shape:  'rect',
                label:  'pay',
                height: 45,
            },

            /* ---- Step 1: crea ordine su PayPal tramite backend ---- */
            createOrder: function (data, actions) {
                setMessage($wrap, 'processing',
                    '<span class="wpp-spinner"></span>' + wppData.i18n.processing);

                return $.ajax({
                    url:    wppData.ajaxUrl,
                    method: 'POST',
                    data: {
                        action:      'wpp_create_order',
                        nonce:       wppData.nonce,
                        amount:      getAmount($wrap).toFixed(2),
                        currency:    $wrap.data('currency'),
                        description: $wrap.data('description'),
                    },
                }).then(function (res) {
                    if (!res.success) {
                        setMessage($wrap, 'error', res.data.message || wppData.i18n.error);
                        return actions.reject();
                    }
                    $wrap.data('local-order-id', res.data.local_order_id);
                    return res.data.paypal_order_id;
                }).catch(function () {
                    setMessage($wrap, 'error', wppData.i18n.error);
                    return actions.reject();
                });
            },

            /* ---- Step 2: cattura il pagamento ---- */
            onApprove: function (data, actions) {
                setMessage($wrap, 'processing',
                    '<span class="wpp-spinner"></span>' + wppData.i18n.processing);

                return $.ajax({
                    url:    wppData.ajaxUrl,
                    method: 'POST',
                    data: {
                        action:          'wpp_capture_order',
                        nonce:           wppData.nonce,
                        paypal_order_id: data.orderID,
                        local_order_id:  $wrap.data('local-order-id'),
                    },
                }).then(function (res) {
                    if (!res.success) {
                        setMessage($wrap, 'error', res.data.message || wppData.i18n.error);
                        return;
                    }
                    setMessage($wrap, 'success', wppData.i18n.success);
                    if (res.data.redirect) {
                        setTimeout(function () {
                            window.location.href = res.data.redirect;
                        }, 1500);
                    }
                }).catch(function () {
                    setMessage($wrap, 'error', wppData.i18n.error);
                });
            },

            onError: function (err) {
                console.error('PayPal error:', err);
                setMessage($wrap, 'error', wppData.i18n.error);
            },

            onCancel: function () {
                setMessage($wrap, '', '');
            },
        }).render(wrap.querySelector('.wpp-paypal-button-container'));
    }

    $(document).ready(function () {
        document.querySelectorAll('.wpp-checkout-wrap').forEach(initButtons);
    });

}(jQuery));
