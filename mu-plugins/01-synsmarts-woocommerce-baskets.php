<?php
/**
 * Plugin Name: synsmarts WooCommerce baskets (platform)
 * License: GPL-2.0-or-later
 * Description: Has WooCommerce read its baskets from the database (ADR-0022,
 *   synsmarts#8564). WooCommerce saves a basket to the database and then to the
 *   object cache, and reads the cache first. When the cache server misses that
 *   second write, the next page shows the older basket, and an ordered basket can
 *   be ordered again.
 */

defined( 'ABSPATH' ) || exit;

wp_cache_add_non_persistent_groups( array( 'wc_session_id' ) );

// WooCommerce keeps a second copy of a signed-in shopper's basket in the user meta, and
// beside it the mark of a sign-in whose basket still has to join that copy. It reads the
// mark on each page that loads the basket, and the copy before it merges it. WordPress
// reads the copy before it writes it, and skips the write when nothing seems to change.
// All of these reads come through here, and the database answers them, because a cache
// server that missed a write still holds the older copy.
add_filter(
	'get_user_metadata',
	static function ( $value, $user, $key ) {
		if ( '_woocommerce_load_saved_cart_after_login' === $key || 0 === strpos( (string) $key, '_woocommerce_persistent_cart_' ) ) {
			wp_cache_delete( $user, 'user_meta' );
		}
		return $value;
	},
	10,
	3
);

// WordPress keeps sign-ins in the user meta as well. After a sign-in the cache server
// missed, the next page takes the shopper for signed out, and WooCommerce then deletes the
// basket it has just moved to his account. So when WordPress finds a sign-in cookie in
// order, its signature and its time included, and only does not know the sign-in, this
// asks once more with the database's answer. It asks for a browser that has a basket.
$synsmarts_unknown_sign_in = null;
add_action(
	'auth_cookie_bad_session_token',
	static function ( $cookie ) use ( &$synsmarts_unknown_sign_in ) {
		$synsmarts_unknown_sign_in = $cookie;
	}
);
add_filter(
	'determine_current_user',
	static function ( $user ) use ( &$synsmarts_unknown_sign_in ) {
		$basket = apply_filters( 'woocommerce_cookie', 'wp_woocommerce_session_' . COOKIEHASH );
		if ( $user || ! $synsmarts_unknown_sign_in || empty( $_COOKIE[ $basket ] ) ) {
			return $user;
		}
		wp_cache_delete( get_user_by( 'login', $synsmarts_unknown_sign_in['username'] )->ID, 'user_meta' );
		return wp_validate_auth_cookie( '', $synsmarts_unknown_sign_in['scheme'] );
	},
	21
);
