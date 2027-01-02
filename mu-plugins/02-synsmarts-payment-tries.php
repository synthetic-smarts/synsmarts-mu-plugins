<?php
/**
 * Plugin Name: synsmarts payment tries (platform)
 * License: GPL-2.0-or-later
 * Description: Writes one line to the platform's log at the end of each request in
 *   which a buyer tried to pay in WooCommerce (ADR-0192, synsmarts#9050): the payment
 *   method and whether the payment was refused, went through or the shop crashed.
 *   Nothing about the buyer. WooCommerce fires these hooks after it has checked the
 *   address, the delivery, the coupons and the stock, so only the payment is left to
 *   fail.
 */

defined( 'ABSPATH' ) || exit;

( static function () {
	$tried = null; // The order somebody tried to pay in this request.
	$paid  = false;
	$given = ''; // The status that the payment step of the block checkout gave back.

	$outcome = static function () use ( &$tried, &$paid, &$given ) {
		$code  = (int) http_response_code();
		$last  = error_get_last();
		$fatal = $last && in_array( $last['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true );
		if ( ! $fatal && in_array( $given, array( 'failure', 'error' ), true ) ) {
			return 'refused'; // WooCommerce answers 400 or 500 to these.
		}
		if ( $fatal || $code >= 500 ) {
			return 'crashed'; // The shop's code failed, whatever the payment service said.
		}
		if ( $paid || ( defined( 'REST_REQUEST' ) && REST_REQUEST && $code < 300 ) ) {
			return 'through'; // Paid, or handed on to the payment service's page.
		}
		// A method may end the request itself after a good payment. The order, read once
		// more, then needs none.
		$now = wc_get_order( $tried->get_id() );
		return $now && ! $now->needs_payment() ? 'through' : 'refused';
	};

	$start = static function ( $order ) use ( &$tried, $outcome ) {
		if ( ! $order instanceof WC_Order || ! $order->needs_payment() ) {
			return;
		}
		if ( null === $tried ) {
			add_action(
				'shutdown', // Also after an exit or a crash, and before WordPress closes its cache.
				static function () use ( &$tried, $outcome ) {
					$line = array(
						'synsmarts_signal' => 'payment_try',
						'outcome'          => $outcome(),
						'method'           => substr( (string) $tried->get_payment_method(), 0, 64 ),
					);
					@file_put_contents( 'php://stderr', wp_json_encode( $line ) . "\n" );
				},
				PHP_INT_MIN
			);
		}
		$tried = $order;
	};

	add_action(
		'woocommerce_checkout_order_processed',
		static function ( $id, $posted, $order ) use ( $start ) {
			$start( $order );
		},
		PHP_INT_MAX,
		3
	);
	add_action( 'woocommerce_store_api_checkout_order_processed', $start, PHP_INT_MAX );
	add_action(
		'woocommerce_before_pay_action',
		static function ( $order ) use ( $start ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce asks the same right after this hook, and stops.
			if ( empty( $_POST['terms-field'] ) || ! empty( $_POST['terms'] ) ) {
				$start( $order );
			}
		},
		PHP_INT_MAX
	);
	add_action(
		'woocommerce_rest_checkout_process_payment_with_context',
		static function ( $context, $result ) use ( &$given ) {
			$given = $result instanceof \Automattic\WooCommerce\StoreApi\Payments\PaymentResult ? (string) $result->status : '';
		},
		PHP_INT_MAX,
		2
	);
	add_filter(
		'woocommerce_payment_successful_result',
		static function ( $result ) use ( &$paid ) {
			$paid = true;
			return $result;
		}
	);
} )();
