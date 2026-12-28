<?php
/**
 * Plugin Name: synsmarts WooCommerce baskets (platform)
 * License: GPL-2.0-or-later
 * Description: Reads WooCommerce baskets from the database (ADR-0022,
 *   synsmarts#8564). WooCommerce saves a basket to the database and then to the
 *   object cache, and reads the cache first. When the cache server misses that
 *   second write, the next page shows the older basket, and an ordered basket can
 *   be ordered again. The first line keeps the session out of the cache. The second
 *   switches off the copy WooCommerce keeps with a signed-in buyer's account, which
 *   is read through the same cache and brings the ordered basket back. A copy saved
 *   before this file loaded is deleted when its buyer next changes or orders a
 *   basket, so it cannot return once the copy is read again. A site that wants the
 *   copy answers the filter with a later priority.
 */

defined( 'ABSPATH' ) || exit;

wp_cache_add_non_persistent_groups( array( 'wc_session_id' ) );
add_filter( 'woocommerce_persistent_cart_enabled', '__return_false' );

// WooCommerce updates or deletes the account's copy at these events only while the
// copy is enabled. The order's own event, one for the classic and one for the block
// checkout, is here too: the classic checkout empties the basket of an order with
// nothing to pay with false, and so does a payment plugin that calls wc_empty_cart().
$synsmarts_delete_saved_basket = static function () {
	$user = get_current_user_id();
	if ( $user && ! apply_filters( 'woocommerce_persistent_cart_enabled', true ) ) {
		delete_user_meta( $user, '_woocommerce_persistent_cart_' . get_current_blog_id() );
	}
};
add_action( 'woocommerce_add_to_cart', $synsmarts_delete_saved_basket, 10, 0 );
add_action( 'woocommerce_cart_item_removed', $synsmarts_delete_saved_basket, 10, 0 );
add_action( 'woocommerce_cart_item_restored', $synsmarts_delete_saved_basket, 10, 0 );
add_action( 'woocommerce_cart_item_set_quantity', $synsmarts_delete_saved_basket, 10, 0 );
add_action( 'woocommerce_checkout_order_processed', $synsmarts_delete_saved_basket, 10, 0 );
add_action( 'woocommerce_store_api_checkout_order_processed', $synsmarts_delete_saved_basket, 10, 0 );
add_action(
	'woocommerce_cart_emptied',
	// An expired session and signing out empty the basket with false and leave the
	// account's copy.
	static function ( $clear_saved = true ) use ( $synsmarts_delete_saved_basket ) {
		if ( $clear_saved ) {
			$synsmarts_delete_saved_basket();
		}
	}
);
