<?php
/**
 * Uninstall cleanup for SuperBot AI.
 *
 * @package SuperBot_AI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'superbot_ai_settings' );
delete_option( 'superbot_ai_feed_token' );

// Failed-order-lookup counters (one options row per caller per window).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'superbot_ai_ol_' ) . '%'
	)
);
