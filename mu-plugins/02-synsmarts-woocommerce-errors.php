<?php
/**
 * Plugin Name: synsmarts WooCommerce errors (platform)
 * License: GPL-2.0-or-later
 * Description: Passes each error WooCommerce or one of its plugins writes into
 *   WooCommerce's own log on to PHP's error log as well, so that the App's log
 *   search in Diagnostics finds it (ADR-0184, synsmarts#8781). It passes on the
 *   level error and above, one line for each error, with the source name and
 *   without the context, which can hold a buyer's data.
 */

defined( 'ABSPATH' ) || exit;

// WooCommerce runs this filter once for each of its log handlers, and older versions
// leave the handler out. It runs last, after a shop's own filter that blanks something.
// The platform stores the words "woocommerce ERROR: " as an error and leaves the line out
// of its alerts, because a card the bank declined is no fault of the shop.
add_filter(
	'woocommerce_logger_log_message',
	static function ( $message, $level = '', $context = array(), $handler = null ) {
		static $owner = array(), $passed = 0;
		try {
			// Null is another plugin's "don't log this".
			if ( null === $message || $passed > 20 || ! is_string( $level )
				|| ! in_array( strtolower( $level ), array( 'error', 'critical', 'alert', 'emergency' ), true ) ) {
				return $message;
			}
			$source = is_array( $context ) && is_scalar( $context['source'] ?? null ) ? (string) $context['source'] : 'log';
			// PHP's error log holds the crashes already.
			if ( 'fatal-errors' === $source ) {
				return $message;
			}
			$source = substr( (string) preg_replace( '/[^A-Za-z0-9_.-]+/', '-', $source ), 0, 60 );
			$text   = is_scalar( $message ) ? trim( (string) preg_replace( '/[\s\x00]+/', ' ', (string) $message ) ) : 'message is not text';
			$id     = is_object( $handler ) ? spl_object_id( $handler ) : 0;
			$key    = md5( $source . ' ' . $text );
			$owner += array( $key => $id );
			if ( $owner[ $key ] !== $id ) {
				return $message;
			}
			// PHP-FPM cuts a line of more than 1,024 bytes into pieces, and only the first
			// would read as an error. The cut takes a character it would split with it.
			if ( strlen( $text ) > 800 ) {
				$text = (string) preg_replace( '/[\xC0-\xFF][\x80-\xBF]*$/', '', substr( $text, 0, 800 ) );
			}
			++$passed;
			error_log( 'woocommerce ERROR: ' . ( $passed > 20 ? 'more errors, see WooCommerce > Status > Logs' : $source . ': ' . $text ) );
		} catch ( \Throwable $e ) {
			// Nothing here may break the place where a plugin logs its failure.
			unset( $e );
		}
		return $message;
	},
	PHP_INT_MAX,
	4
);
