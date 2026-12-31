<?php
/**
 * Plugin Name: synsmarts background request redirects (platform)
 * License: GPL-2.0-or-later
 * Description: Names in PHP's error log the plugin or theme that answers a request to
 *   admin-ajax.php with a redirect before the asked action has begun (ADR-0192,
 *   synsmarts#8803). The page that asked then gets no answer: a payment check can miss
 *   that the buyer has paid. The redirect itself stays as it is.
 */

defined( 'ABSPATH' ) || exit;

// A form that redirects on purpose does so inside its own action, so only a redirect
// before that action is named. The detection rule wordpress_ajax_redirected reads the line.
add_filter(
	'wp_redirect',
	static function ( $location ) {
		$action = isset( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';
		if ( ! $location || ! is_admin() || ! wp_doing_ajax() || ! is_string( $action )
			|| did_action( "wp_ajax_$action" ) || did_action( "wp_ajax_nopriv_$action" ) ) {
			return $location;
		}
		$by     = 'unknown';
		$themes = wp_normalize_path( WP_CONTENT_DIR ) . '/themes/';
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $call ) {
			$file = wp_normalize_path( isset( $call['file'] ) ? $call['file'] : '' );
			$name = plugin_basename( $file ); // Knows moved and linked plugin folders.
			if ( trim( $file, '/' ) === $name ) {
				$name = 0 === strpos( $file, $themes ) ? substr( $file, strlen( $themes ) ) : '';
			}
			if ( '' !== $name ) {
				$by = explode( '/', $name )[0];
				break;
			}
		}
		// One line per plugin and minute on each server, without a database write. The lock
		// keeps requests that arrive together from writing one each.
		$last = @fopen( sys_get_temp_dir() . '/synsmarts-ajax-redirect-' . md5( $by ), 'c+' );
		if ( $last && flock( $last, LOCK_EX | LOCK_NB ) && time() - (int) stream_get_contents( $last ) >= 60 ) {
			rewind( $last );
			fwrite( $last, (string) time() );
			error_log( "wordpress ERROR: ajax-redirect: $by answered a background request with a redirect" );
		}
		return $location;
	},
	PHP_INT_MAX
);
