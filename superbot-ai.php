<?php
/**
 * Plugin Name:       SuperBot AI Chatbot & Live Chat
 * Plugin URI:        https://superbotapp.ai/ai-chatbot-for/wordpress
 * Description:       Add the SuperBot AI support chat widget to your WordPress or WooCommerce store, with optional store-aware answers about products and orders.
 * Version:           1.3.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * WC tested up to:   11.1
 * Author:            SuperBot
 * Author URI:        https://superbotapp.ai
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       superbot
 * Domain Path:       /languages
 *
 * @package SuperBot_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SUPERBOT_AI_VERSION', '1.3.5' );
define( 'SUPERBOT_AI_OPTION_STATUS_VERSION', 'superbot_ai_status_version' );
define( 'SUPERBOT_AI_PLUGIN_FILE', __FILE__ );
define( 'SUPERBOT_AI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SUPERBOT_AI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SUPERBOT_AI_DEFAULT_API_BASE', 'https://superbotapp.ai' );
define( 'SUPERBOT_AI_OPTION_SETTINGS', 'superbot_ai_settings' );
define( 'SUPERBOT_AI_OPTION_TOKEN', 'superbot_ai_feed_token' );
// Unix time a Site ID was first saved; drives the one-week review notice.
define( 'SUPERBOT_AI_OPTION_CONNECTED_AT', 'superbot_ai_connected_at' );

// Which store distributed this copy. The WooCommerce.com Marketplace build adds
// includes/distribution.php, defining 'woocommerce.com', so plan upgrades go
// through WooCommerce.com billing as the Marketplace requires.
if ( file_exists( SUPERBOT_AI_PLUGIN_DIR . 'includes/distribution.php' ) ) {
	require_once SUPERBOT_AI_PLUGIN_DIR . 'includes/distribution.php';
}
if ( ! defined( 'SUPERBOT_AI_DISTRIBUTION' ) ) {
	define( 'SUPERBOT_AI_DISTRIBUTION', 'wordpress.org' );
}

require_once SUPERBOT_AI_PLUGIN_DIR . 'includes/class-superbot-ai-settings.php';
require_once SUPERBOT_AI_PLUGIN_DIR . 'includes/class-superbot-ai-frontend.php';
require_once SUPERBOT_AI_PLUGIN_DIR . 'includes/class-superbot-ai-rest.php';

/**
 * Return plugin settings merged with defaults.
 *
 * @return array
 */
function superbot_ai_get_settings() {
	$defaults = array(
		'site_id'  => '',
		'enabled'  => 1,
		'hide_on'  => '',
		'api_base' => SUPERBOT_AI_DEFAULT_API_BASE,
	);
	$settings = get_option( SUPERBOT_AI_OPTION_SETTINGS, array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	return wp_parse_args( $settings, $defaults );
}

/**
 * Read the stored feed token without creating one.
 *
 * The REST permission callback runs on unauthenticated requests, so it must not
 * be able to write. Using superbot_ai_get_token() there would let anyone with
 * the endpoint URL trigger an option write on every request with a bad token.
 *
 * @return string Token, or '' when none has been generated yet.
 */
function superbot_ai_peek_token() {
	$token = get_option( SUPERBOT_AI_OPTION_TOKEN, '' );
	return ( is_string( $token ) && preg_match( '/^[a-f0-9]{32}$/', $token ) ) ? $token : '';
}

/**
 * Get the shared feed token, generating one if missing.
 *
 * Only call this from an authenticated admin context -- it can write. Use
 * superbot_ai_peek_token() anywhere a request might be anonymous.
 *
 * @return string
 */
function superbot_ai_get_token() {
	$token = superbot_ai_peek_token();
	if ( '' === $token ) {
		$token = superbot_ai_generate_token();
		update_option( SUPERBOT_AI_OPTION_TOKEN, $token, false );
	}
	return $token;
}

/**
 * Generate a random 32-character hex token.
 *
 * @return string
 */
function superbot_ai_generate_token() {
	try {
		return bin2hex( random_bytes( 16 ) );
	} catch ( Exception $e ) {
		return md5( wp_generate_password( 64, true, true ) . microtime( true ) );
	}
}

/**
 * Rotate the token used by the read-only AI Connect feeds.
 *
 * @return string New token.
 */
function superbot_ai_rotate_token() {
	$token = superbot_ai_generate_token();
	update_option( SUPERBOT_AI_OPTION_TOKEN, $token, false );
	return $token;
}

/**
 * Activation: seed the feed token and default settings.
 */
function superbot_ai_activate() {
	if ( ! get_option( SUPERBOT_AI_OPTION_TOKEN ) ) {
		add_option( SUPERBOT_AI_OPTION_TOKEN, superbot_ai_generate_token(), '', false );
	}
	if ( ! get_option( SUPERBOT_AI_OPTION_SETTINGS ) ) {
		add_option(
			SUPERBOT_AI_OPTION_SETTINGS,
			array(
				'site_id'  => '',
				'enabled'  => 1,
				'hide_on'  => '',
				'api_base' => SUPERBOT_AI_DEFAULT_API_BASE,
			)
		);
	}
	// One-time "finish setup" notice on the next admin page load
	// (Superbot_AI_Settings::render_activation_notice()).
	set_transient( 'superbot_ai_activation_notice', 1, HOUR_IN_SECONDS );
}
register_activation_hook( __FILE__, 'superbot_ai_activate' );

/**
 * Tell SuperBot about a change to this site's connection: connected (a Site ID
 * was saved), deactivated or uninstalled. Sent only when a Site ID is set, so
 * nothing leaves the site before the owner connects it. The notice contains
 * the event, Site ID, site address and plugin/WordPress/WooCommerce versions,
 * and is described under "External services" in readme.txt.
 *
 * @param string     $event    connected | deactivated | uninstalled.
 * @param array|null $settings Settings to use instead of the stored ones.
 */
function superbot_ai_send_status( $event, $settings = null ) {
	$settings = is_array( $settings ) ? wp_parse_args( $settings, superbot_ai_get_settings() ) : superbot_ai_get_settings();
	$site_id  = trim( (string) $settings['site_id'] );
	if ( '' === $site_id ) {
		return;
	}
	$api_base = esc_url_raw( untrailingslashit( (string) $settings['api_base'] ) );
	if ( '' === $api_base ) {
		$api_base = SUPERBOT_AI_DEFAULT_API_BASE;
	}
	wp_safe_remote_post(
		$api_base . '/api/plugin/status',
		array(
			'timeout'  => 3,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'event'          => $event,
					'site_id'        => $site_id,
					'site_url'       => home_url( '/' ),
					'plugin_version' => SUPERBOT_AI_VERSION,
					'wp_version'     => get_bloginfo( 'version' ),
					'woocommerce'    => superbot_ai_woocommerce_active(),
					'distribution'   => SUPERBOT_AI_DISTRIBUTION,
				)
			),
		)
	);
}

/**
 * A Site ID was saved or changed: report the connection.
 *
 * @param mixed $old_value Previous settings.
 * @param mixed $value     New settings.
 */
function superbot_ai_on_settings_updated( $old_value, $value ) {
	$old_id = is_array( $old_value ) && isset( $old_value['site_id'] ) ? trim( (string) $old_value['site_id'] ) : '';
	$new_id = is_array( $value ) && isset( $value['site_id'] ) ? trim( (string) $value['site_id'] ) : '';
	if ( '' !== $new_id ) {
		superbot_ai_mark_connected();
	}
	if ( '' !== $new_id && $new_id !== $old_id ) {
		superbot_ai_send_status( 'connected', $value );
		update_option( SUPERBOT_AI_OPTION_STATUS_VERSION, SUPERBOT_AI_VERSION, false );
	}
}
add_action( 'update_option_' . SUPERBOT_AI_OPTION_SETTINGS, 'superbot_ai_on_settings_updated', 10, 2 );

/**
 * The settings option can also be created (rather than updated) with a Site ID,
 * e.g. when it was deleted after activation. Start the connected clock then too.
 *
 * @param string $option Option name.
 * @param mixed  $value  New settings.
 */
function superbot_ai_on_settings_added( $option, $value ) {
	if ( is_array( $value ) && isset( $value['site_id'] ) && '' !== trim( (string) $value['site_id'] ) ) {
		superbot_ai_mark_connected();
	}
}
add_action( 'add_option_' . SUPERBOT_AI_OPTION_SETTINGS, 'superbot_ai_on_settings_added', 10, 2 );

/**
 * Record when this site was first connected (a Site ID saved). Written once;
 * later Site ID changes keep the original time. Local only, never sent.
 */
function superbot_ai_mark_connected() {
	if ( (int) get_option( SUPERBOT_AI_OPTION_CONNECTED_AT, 0 ) > 0 ) {
		return;
	}
	update_option( SUPERBOT_AI_OPTION_CONNECTED_AT, time(), false );
}

/**
 * Sites connected before 1.3.0 never reported their connection; report it once
 * after each update, from an admin page load.
 */
function superbot_ai_report_existing_connection() {
	// admin_init also fires for admin-ajax/admin-post requests from anyone;
	// only an administrator's page load should trigger the outbound report.
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( get_option( SUPERBOT_AI_OPTION_STATUS_VERSION ) === SUPERBOT_AI_VERSION ) {
		return;
	}
	update_option( SUPERBOT_AI_OPTION_STATUS_VERSION, SUPERBOT_AI_VERSION, false );
	superbot_ai_send_status( 'connected' );
}
add_action( 'admin_init', 'superbot_ai_report_existing_connection' );

/**
 * Deactivation: report it, so the owner's SuperBot dashboard stops counting
 * this site as installed.
 */
function superbot_ai_deactivate() {
	superbot_ai_send_status( 'deactivated' );
	delete_option( SUPERBOT_AI_OPTION_STATUS_VERSION );
}
register_deactivation_hook( __FILE__, 'superbot_ai_deactivate' );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS)
 * and the block-based Cart and Checkout. The plugin never touches cart or
 * checkout, but WooCommerce flags any extension that has not declared it as
 * incompatible with the default block checkout.
 */
function superbot_ai_declare_hpos_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'superbot_ai_declare_hpos_compatibility' );

/**
 * Whether WooCommerce is active.
 *
 * @return bool
 */
function superbot_ai_woocommerce_active() {
	return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' );
}

Superbot_AI_Settings::init();
Superbot_AI_Frontend::init();
Superbot_AI_REST::init();
