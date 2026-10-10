<?php
/**
 * Uninstall cleanup for SuperBot AI.
 *
 * @package SuperBot_AI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Tell SuperBot the plugin was removed (only when it was connected with a Site
// ID; see "External services" in readme.txt). The plugin's functions are not
// loaded during uninstall, so this is self-contained.
$superbot_ai_settings = get_option( 'superbot_ai_settings', array() );
if ( is_array( $superbot_ai_settings ) && ! empty( $superbot_ai_settings['site_id'] ) ) {
	$superbot_ai_api_base = ! empty( $superbot_ai_settings['api_base'] ) ? esc_url_raw( untrailingslashit( (string) $superbot_ai_settings['api_base'] ) ) : '';
	wp_safe_remote_post(
		( '' !== $superbot_ai_api_base ? $superbot_ai_api_base : 'https://superbotapp.ai' ) . '/api/plugin/status',
		array(
			'timeout'  => 3,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'event'          => 'uninstalled',
					'site_id'        => trim( (string) $superbot_ai_settings['site_id'] ),
					'site_url'       => home_url( '/' ),
					'plugin_version' => '1.3.3',
					'wp_version'     => get_bloginfo( 'version' ),
				)
			),
		)
	);
}

delete_option( 'superbot_ai_settings' );
delete_option( 'superbot_ai_feed_token' );
delete_option( 'superbot_ai_status_version' );
delete_option( 'superbot_ai_connected_at' );
delete_transient( 'superbot_ai_activation_notice' );
delete_metadata( 'user', 0, 'superbot_ai_review_notice_dismissed', '', true );

// Failed-order-lookup counters (one options row per caller per window).
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( 'superbot_ai_ol_' ) . '%'
	)
);
