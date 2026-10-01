<?php
/**
 * Plugin Name:       SuperBot AI Chatbot & Live Chat
 * Plugin URI:        https://superbotapp.ai/ai-chatbot-for/wordpress
 * Description:       Add the SuperBot AI support chat widget to your WordPress or WooCommerce store, with optional store-aware answers about products and orders.
 * Version:           1.2.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * WC tested up to:   11.1
 * Author:            SuperBot
 * Author URI:        https://superbotapp.ai
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       superbot
 *
 * @package SuperBot_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SUPERBOT_AI_VERSION', '1.2.2' );
define( 'SUPERBOT_AI_PLUGIN_FILE', __FILE__ );
define( 'SUPERBOT_AI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SUPERBOT_AI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SUPERBOT_AI_DEFAULT_API_BASE', 'https://superbotapp.ai' );
define( 'SUPERBOT_AI_OPTION_SETTINGS', 'superbot_ai_settings' );
define( 'SUPERBOT_AI_OPTION_TOKEN', 'superbot_ai_feed_token' );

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
}
register_activation_hook( __FILE__, 'superbot_ai_activate' );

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
