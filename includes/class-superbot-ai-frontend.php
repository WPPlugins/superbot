<?php
/**
 * Public-site widget injection.
 *
 * @package SuperBot_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects the SuperBot widget loader into the public site.
 */
class Superbot_AI_Frontend {

	/** Script handle. Also the element id the widget loader looks for. */
	const HANDLE = 'superbot-web-script';

	/**
	 * Register the public-site hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'add_widget_attributes' ), 10, 2 );
	}

	/**
	 * Whether the widget should be shown on the current request.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( is_admin() ) {
			return false;
		}

		$settings = superbot_ai_get_settings();

		if ( empty( $settings['enabled'] ) || '' === trim( (string) $settings['site_id'] ) ) {
			return false;
		}

		// Hide on specific pages (comma-separated slugs or IDs).
		$hide_on = trim( (string) $settings['hide_on'] );
		if ( '' !== $hide_on && is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$tokens = array_filter( array_map( 'trim', explode( ',', $hide_on ) ) );
				foreach ( $tokens as $token ) {
					if ( ctype_digit( $token ) && (int) $token === (int) $post->ID ) {
						return false;
					}
					if ( ! ctype_digit( $token ) && sanitize_title( $token ) === $post->post_name ) {
						return false;
					}
				}
			}
		}

		/**
		 * Filter whether the SuperBot widget should render on this request.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $show Whether to show the widget.
		 */
		return (bool) apply_filters( 'superbot_ai_show_widget', true );
	}

	/**
	 * The API origin to talk to, falling back to the default.
	 *
	 * @return string Origin with no trailing slash.
	 */
	private static function api_base() {
		$settings = superbot_ai_get_settings();
		$api_base = untrailingslashit( (string) $settings['api_base'] );
		return '' === $api_base ? SUPERBOT_AI_DEFAULT_API_BASE : $api_base;
	}

	/**
	 * Enqueue the widget loader.
	 *
	 * Enqueued rather than printed into wp_footer directly so the script goes
	 * through the normal dependency, defer, and filter pipeline -- which is
	 * also what lets a caching or optimisation plugin recognise it and leave it
	 * alone, instead of concatenating away a tag it never saw registered.
	 */
	public static function enqueue() {
		if ( ! self::should_show() ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			self::api_base() . '/widget/web/superbot-web.js',
			array(),
			SUPERBOT_AI_VERSION,
			true
		);
	}

	/**
	 * Add the id and data attributes the widget loader reads.
	 *
	 * The loader identifies itself by element id and takes its configuration
	 * from data attributes on its own tag, so they have to live on the script
	 * element rather than in an inline snippet beside it.
	 *
	 * WordPress stamps its own `id="<handle>-js"` on the tag, so that one is
	 * stripped first -- two id attributes on one element is invalid markup and
	 * which one wins is not worth relying on.
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function add_widget_attributes( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		$settings = superbot_ai_get_settings();
		$site_id  = trim( (string) $settings['site_id'] );

		$tag = preg_replace( '/\sid=([\'"]).*?\1/', '', $tag, 1 );

		$attributes = sprintf(
			' id="%1$s" data-site-id="%2$s" data-api-base="%3$s" async',
			esc_attr( self::HANDLE ),
			esc_attr( $site_id ),
			esc_attr( self::api_base() )
		);

		// Plain string surgery, not preg_replace: the replacement carries a URL
		// and a site id, and `$` in a preg replacement is a backreference.
		$position = strpos( $tag, '<script' );
		if ( false === $position ) {
			return $tag;
		}

		return substr_replace( $tag, '<script' . $attributes, $position, strlen( '<script' ) );
	}
}
