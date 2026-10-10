<?php
/**
 * Admin settings page.
 *
 * @package SuperBot_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The SuperBot AI admin screen: widget settings and the store feed URLs.
 */
class Superbot_AI_Settings {

	const PAGE_SLUG = 'superbot';

	/** User meta set once an admin answers the review notice (either button). */
	const REVIEW_DISMISSED_META = 'superbot_ai_review_notice_dismissed';

	/** Nonce action and admin-ajax / admin-post action for the review notice. */
	const REVIEW_ACTION = 'superbot_ai_dismiss_review';

	/** Days connected before the review notice may appear. */
	const REVIEW_AFTER_DAYS = 7;

	const WORDPRESS_ORG_REVIEW_URL = 'https://wordpress.org/support/plugin/superbot/reviews/#new-post';

	/**
	 * Where a new owner gets a Site ID. Signed-in visitors are sent straight on
	 * to the setup guide (which shows the Site ID); everyone else can create a
	 * free account or switch to Log in, and lands there afterwards.
	 */
	const GET_SITE_ID_URL = 'https://superbotapp.ai/signup?next=/dashboard/setup-guide';

	/** Transient set on activation; shows the one-time "finish setup" notice. */
	const ACTIVATION_NOTICE_TRANSIENT = 'superbot_ai_activation_notice';

	/**
	 * Set by add_menu(); used to load assets on this screen only.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Register the admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_superbot_ai_rotate_feed_token', array( __CLASS__, 'handle_rotate_feed_token' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_review_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_activation_notice' ) );
		add_action( 'wp_ajax_' . self::REVIEW_ACTION, array( __CLASS__, 'ajax_dismiss_review' ) );
		add_action( 'admin_post_' . self::REVIEW_ACTION, array( __CLASS__, 'handle_dismiss_review' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( SUPERBOT_AI_PLUGIN_FILE ),
			array( __CLASS__, 'action_links' )
		);
	}

	/**
	 * Add the SuperBot AI admin page.
	 *
	 * The WooCommerce.com Marketplace forbids branded top-level menus, so that
	 * build files the page under WooCommerce (or Settings without WooCommerce).
	 * The admin.php?page= URL is the same either way.
	 */
	public static function add_menu() {
		if ( 'woocommerce.com' === SUPERBOT_AI_DISTRIBUTION ) {
			self::$hook_suffix = (string) add_submenu_page(
				class_exists( 'WooCommerce' ) ? 'woocommerce' : 'options-general.php',
				__( 'SuperBot AI', 'superbot' ),
				__( 'SuperBot AI', 'superbot' ),
				'manage_options',
				self::PAGE_SLUG,
				array( __CLASS__, 'render_page' )
			);
			return;
		}
		self::$hook_suffix = add_menu_page(
			__( 'SuperBot AI', 'superbot' ),
			__( 'SuperBot AI', 'superbot' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-format-chat',
			58
		);
	}

	/**
	 * Load the settings-page CSS and JS, on that page only.
	 *
	 * These used to be printed inline inside render_page(). Enqueueing keeps
	 * them out of every other admin screen, lets them be cached and versioned,
	 * and is what the plugin guidelines ask for.
	 *
	 * @param string $hook_suffix Current admin screen.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( '' === self::$hook_suffix || $hook_suffix !== self::$hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'superbot-ai-admin',
			SUPERBOT_AI_PLUGIN_URL . 'assets/admin.css',
			array(),
			SUPERBOT_AI_VERSION
		);

		wp_enqueue_script(
			'superbot-ai-admin',
			SUPERBOT_AI_PLUGIN_URL . 'assets/admin.js',
			array(),
			SUPERBOT_AI_VERSION,
			true
		);
	}

	/**
	 * Put a Settings link on the plugins list row.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Settings', 'superbot' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Register the settings group and its sanitizer.
	 */
	public static function register_settings() {
		register_setting(
			'superbot_ai_settings_group',
			SUPERBOT_AI_OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize all settings fields.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$clean            = array();
		$raw_site_id      = isset( $input['site_id'] ) ? sanitize_text_field( wp_unslash( $input['site_id'] ) ) : '';
		$clean['site_id'] = self::normalize_site_id( $raw_site_id );
		if ( '' !== trim( $raw_site_id ) && '' === $clean['site_id'] ) {
			// Keep the working ID rather than saving a typo that would show a
			// chat bubble no workspace answers.
			$previous         = get_option( SUPERBOT_AI_OPTION_SETTINGS, array() );
			$clean['site_id'] = is_array( $previous ) && isset( $previous['site_id'] ) ? (string) $previous['site_id'] : '';
			self::add_settings_error_once(
				'superbot_ai_invalid_site_id',
				__( "That doesn't look like a SuperBot Site ID, so it was not saved. A Site ID is 32 letters and numbers (sometimes with dashes). Copy it from the setup guide in your SuperBot dashboard and try again.", 'superbot' )
			);
		}
		$clean['enabled'] = empty( $input['enabled'] ) ? 0 : 1;

		$hide_on          = isset( $input['hide_on'] ) ? sanitize_text_field( wp_unslash( $input['hide_on'] ) ) : '';
		$tokens           = array_filter( array_map( 'trim', explode( ',', $hide_on ) ) );
		$clean['hide_on'] = implode( ', ', $tokens );

		$api_base = isset( $input['api_base'] ) ? esc_url_raw( trim( wp_unslash( $input['api_base'] ) ) ) : '';
		if ( '' === $api_base || 0 !== strpos( $api_base, 'https://' ) ) {
			$api_base = SUPERBOT_AI_DEFAULT_API_BASE;
		}
		$clean['api_base'] = untrailingslashit( $api_base );

		return $clean;
	}

	/**
	 * Turn what an owner pasted into a Site ID, or '' when it is not one.
	 * Accepts the bare ID (32 hex characters, or the dashed UUID form) and, as a
	 * convenience, the whole install snippet, from which data-site-id is read.
	 *
	 * @param string $value Raw input.
	 * @return string Lower-case Site ID, or ''.
	 */
	public static function normalize_site_id( $value ) {
		$value = trim( (string) $value, " \t\n\r\0\x0B\"'" );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/data-site-id\s*=\s*["\']?([0-9a-fA-F-]{32,36})/', $value, $match ) ) {
			$value = $match[1];
		}
		if ( preg_match( '/^(?:[0-9a-f]{32}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i', $value ) ) {
			return strtolower( $value );
		}
		return '';
	}

	/**
	 * Add a settings error unless it was already added in this request. The
	 * sanitize callback can run twice on one save (WordPress calls it again
	 * when the option has to be created), which would show the message twice.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message shown to the admin.
	 */
	private static function add_settings_error_once( $code, $message ) {
		foreach ( get_settings_errors( SUPERBOT_AI_OPTION_SETTINGS ) as $error ) {
			if ( isset( $error['code'] ) && $code === $error['code'] ) {
				return;
			}
		}
		add_settings_error( SUPERBOT_AI_OPTION_SETTINGS, $code, $message, 'error' );
	}

	/**
	 * One-time notice after activation, on any admin screen except this
	 * plugin's own, pointing at the one thing left to do. Shown once (the
	 * transient is deleted when it renders) and only while no Site ID is set.
	 */
	public static function render_activation_notice() {
		if ( ! get_transient( self::ACTIVATION_NOTICE_TRANSIENT ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && '' !== self::$hook_suffix && $screen->id === self::$hook_suffix ) {
			delete_transient( self::ACTIVATION_NOTICE_TRANSIENT );
			return;
		}
		delete_transient( self::ACTIVATION_NOTICE_TRANSIENT );
		$settings = superbot_ai_get_settings();
		if ( '' !== trim( (string) $settings['site_id'] ) ) {
			return;
		}
		?>
		<div class="notice notice-info is-dismissible">
			<p>
				<strong><?php esc_html_e( 'SuperBot AI is active.', 'superbot' ); ?></strong>
				<?php esc_html_e( 'One step left: add your Site ID so the chat widget appears on your site.', 'superbot' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ); ?>"><?php esc_html_e( 'Finish setup', 'superbot' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Rotate a token only after a WordPress admin has submitted a nonce-protected
	 * request. A compromised feed URL can therefore be invalidated immediately.
	 */
	public static function handle_rotate_feed_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'superbot' ) );
		}
		check_admin_referer( 'superbot_ai_rotate_feed_token' );

		superbot_ai_rotate_token();

		// A one-shot transient rather than a query flag. The old ?flag=1 had to
		// be read out of $_GET on a page load with no nonce to verify it
		// against, and anyone could put it in a URL; this is set by the handler
		// that actually did the work and consumed once by the reader.
		set_transient( 'superbot_ai_rotated_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );

		wp_safe_redirect( add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Where to send a reviewer, or '' when this build has nowhere to send one.
	 * The WooCommerce.com build only links out if it defines its own product
	 * review URL (SUPERBOT_AI_WOO_REVIEW_URL); otherwise the notice is hidden.
	 *
	 * @return string
	 */
	private static function review_url() {
		if ( 'woocommerce.com' === SUPERBOT_AI_DISTRIBUTION ) {
			if ( defined( 'SUPERBOT_AI_WOO_REVIEW_URL' ) && is_string( SUPERBOT_AI_WOO_REVIEW_URL ) && 0 === strpos( SUPERBOT_AI_WOO_REVIEW_URL, 'https://' ) ) {
				return SUPERBOT_AI_WOO_REVIEW_URL;
			}
			return '';
		}
		return self::WORDPRESS_ORG_REVIEW_URL;
	}

	/**
	 * Whether the current admin should see the review notice: on this plugin's
	 * own screen only, connected for at least a week, never answered before.
	 *
	 * @return bool
	 */
	private static function should_show_review_notice() {
		if ( '' === self::$hook_suffix || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->id !== self::$hook_suffix ) {
			return false;
		}
		if ( '' === self::review_url() ) {
			return false;
		}
		if ( get_user_meta( get_current_user_id(), self::REVIEW_DISMISSED_META, true ) ) {
			return false;
		}

		$settings = superbot_ai_get_settings();
		if ( '' === trim( (string) $settings['site_id'] ) ) {
			return false;
		}
		$connected_at = (int) get_option( SUPERBOT_AI_OPTION_CONNECTED_AT, 0 );
		if ( $connected_at <= 0 ) {
			// Connected before this version recorded the time: start the
			// week now rather than asking straight away.
			superbot_ai_mark_connected();
			return false;
		}
		return ( time() - $connected_at ) >= self::REVIEW_AFTER_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * One-time review notice on the SuperBot AI screen. Both buttons dismiss it
	 * for good; nothing is unlocked or withheld either way.
	 */
	public static function render_review_notice() {
		if ( ! self::should_show_review_notice() ) {
			return;
		}
		$dismiss_url = wp_nonce_url(
			add_query_arg( 'action', self::REVIEW_ACTION, admin_url( 'admin-post.php' ) ),
			self::REVIEW_ACTION
		);
		?>
		<div class="notice notice-info superbot-ai-review-notice" data-superbot-review-notice data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-action="<?php echo esc_attr( self::REVIEW_ACTION ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::REVIEW_ACTION ) ); ?>">
			<?php if ( 'woocommerce.com' === SUPERBOT_AI_DISTRIBUTION ) : ?>
				<p><?php esc_html_e( "SuperBot has been answering your visitors for a week. If it's helping, a short review on WooCommerce.com helps other store owners find it.", 'superbot' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( "SuperBot has been answering your visitors for a week. If it's helping, a short review on WordPress.org helps other site owners find it.", 'superbot' ); ?></p>
			<?php endif; ?>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::review_url() ); ?>" target="_blank" rel="noopener noreferrer" data-superbot-review-dismiss><?php esc_html_e( 'Leave a review', 'superbot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'superbot' ); ?></span></a>
				<a class="button" href="<?php echo esc_url( $dismiss_url ); ?>" data-superbot-review-dismiss data-superbot-review-close><?php esc_html_e( "Don't show again", 'superbot' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Record the current admin's answer to the review notice.
	 */
	private static function dismiss_review_for_current_user() {
		update_user_meta( get_current_user_id(), self::REVIEW_DISMISSED_META, time() );
	}

	/**
	 * admin-ajax: dismiss the review notice (used by both buttons with JS).
	 */
	public static function ajax_dismiss_review() {
		check_ajax_referer( self::REVIEW_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		self::dismiss_review_for_current_user();
		wp_send_json_success();
	}

	/**
	 * admin-post: no-JS fallback for "Don't show again".
	 */
	public static function handle_dismiss_review() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'superbot' ) );
		}
		check_admin_referer( self::REVIEW_ACTION );
		self::dismiss_review_for_current_user();
		wp_safe_redirect( add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings      = superbot_ai_get_settings();
		$token         = superbot_ai_get_token();
		$store_url     = add_query_arg( 'token', $token, rest_url( 'superbot/v1/store' ) );
		$products_url  = add_query_arg( 'token', $token, rest_url( 'superbot/v1/products' ) );
		$order_url     = add_query_arg( 'token', $token, rest_url( 'superbot/v1/order' ) );
		$dashboard_url = 'https://superbotapp.ai/dashboard/setup-guide';
		$widget_ready  = ! empty( $settings['enabled'] ) && '' !== trim( (string) $settings['site_id'] );

		$rotated_key  = 'superbot_ai_rotated_' . get_current_user_id();
		$just_rotated = (bool) get_transient( $rotated_key );
		if ( $just_rotated ) {
			delete_transient( $rotated_key );
		}
		?>
		<div class="wrap superbot-ai-wrap">

			<div class="superbot-ai-header">
				<div class="superbot-ai-badge" aria-hidden="true">&#128172;</div>
				<div>
					<h1><?php esc_html_e( 'SuperBot AI', 'superbot' ); ?></h1>
					<p><?php esc_html_e( 'AI support chat for your WordPress or WooCommerce store.', 'superbot' ); ?></p>
				</div>
			</div>
			<?php // WordPress moves admin notices to just after this marker, so they sit below the header instead of splitting it. ?>
			<hr class="wp-header-end">

			<?php
			// "Settings saved." and Site ID errors. WordPress prints these by
			// itself only on pages under Settings (the WooCommerce.com build
			// without WooCommerce), so print them everywhere else.
			if ( ! isset( $GLOBALS['parent_file'] ) || 'options-general.php' !== $GLOBALS['parent_file'] ) {
				settings_errors();
			}
			?>

			<?php if ( $just_rotated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Your feed token was rotated. Update the URLs in SuperBot before using the old links again.', 'superbot' ); ?></p></div>
			<?php endif; ?>

			<?php self::render_checklist( $settings, $dashboard_url ); ?>

			<div class="superbot-ai-card">
				<h2><?php esc_html_e( 'Connection status', 'superbot' ); ?></h2>
				<p>
					<?php if ( $widget_ready ) : ?>
						<span class="superbot-ai-status superbot-ai-status-ready"><?php esc_html_e( 'Widget active', 'superbot' ); ?></span>
						<?php esc_html_e( 'The canonical SuperBot widget is configured for this site.', 'superbot' ); ?>
					<?php else : ?>
						<span class="superbot-ai-status superbot-ai-status-waiting"><?php esc_html_e( 'Needs setup', 'superbot' ); ?></span>
						<?php esc_html_e( 'Add a Site ID and enable the widget to finish installation.', 'superbot' ); ?>
					<?php endif; ?>
				</p>
				<p class="description"><?php esc_html_e( 'All conversations, knowledge, automations, team tools, analytics, and billing live in the shared SuperBot dashboard, so your site gets the same full product as every other platform.', 'superbot' ); ?></p>
				<p class="description"><?php esc_html_e( 'Every account starts on the Free plan: 200 conversations a month, no card needed. Starter is $25/month or $240/year for 2,000 conversations; Pro is $60/month or $576/year for unlimited. Every feature is on every plan.', 'superbot' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $dashboard_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open SuperBot dashboard', 'superbot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'superbot' ); ?></span></a>
					<?php if ( $widget_ready ) : ?>
						<a class="button" href="<?php echo esc_url( 'https://superbotapp.ai/dashboard/chats' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open inbox', 'superbot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'superbot' ); ?></span></a>
					<?php endif; ?>
					<?php if ( 'woocommerce.com' === SUPERBOT_AI_DISTRIBUTION ) : ?>
						<a class="button" href="<?php echo esc_url( 'https://superbotapp.ai/dashboard/billing?via=woocommerce' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plans & billing (WooCommerce.com)', 'superbot' ); ?></a>
					<?php endif; ?>
				</p>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'superbot_ai_settings_group' ); ?>
				<div class="superbot-ai-card">
					<h2><?php esc_html_e( 'Widget settings', 'superbot' ); ?></h2>
					<div class="superbot-ai-field">
						<label class="superbot-ai-label" for="superbot-ai-site-id"><?php esc_html_e( 'Site ID', 'superbot' ); ?></label>
						<input type="text" id="superbot-ai-site-id" name="<?php echo esc_attr( SUPERBOT_AI_OPTION_SETTINGS ); ?>[site_id]" value="<?php echo esc_attr( $settings['site_id'] ); ?>" placeholder="<?php esc_attr_e( 'Paste your Site ID here', 'superbot' ); ?>" />
						<p class="description">
							<?php esc_html_e( 'Copy it from the setup guide in your SuperBot dashboard. You can also paste the whole install snippet; the Site ID is read from it.', 'superbot' ); ?>
							<?php if ( '' === trim( (string) $settings['site_id'] ) ) : ?>
								<a href="<?php echo esc_url( self::GET_SITE_ID_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get your Site ID (free account)', 'superbot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'superbot' ); ?></span></a>
							<?php endif; ?>
						</p>
					</div>
					<div class="superbot-ai-field">
						<label for="superbot-ai-enabled"><input type="checkbox" id="superbot-ai-enabled" name="<?php echo esc_attr( SUPERBOT_AI_OPTION_SETTINGS ); ?>[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> /> <?php esc_html_e( 'Enable widget', 'superbot' ); ?></label>
						<p class="description"><?php esc_html_e( 'Show the SuperBot chat widget on your public site.', 'superbot' ); ?></p>
					</div>
					<div class="superbot-ai-field">
						<label class="superbot-ai-label" for="superbot-ai-hide-on"><?php esc_html_e( 'Hide on specific pages', 'superbot' ); ?></label>
						<input type="text" id="superbot-ai-hide-on" name="<?php echo esc_attr( SUPERBOT_AI_OPTION_SETTINGS ); ?>[hide_on]" value="<?php echo esc_attr( $settings['hide_on'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. checkout, privacy-policy, 42', 'superbot' ); ?>" />
						<p class="description"><?php esc_html_e( 'Comma-separated page slugs or IDs where the widget should not appear. Optional.', 'superbot' ); ?></p>
					</div>
					<div class="superbot-ai-field">
						<label class="superbot-ai-label" for="superbot-ai-api-base"><?php esc_html_e( 'API base (advanced)', 'superbot' ); ?></label>
						<input type="url" id="superbot-ai-api-base" name="<?php echo esc_attr( SUPERBOT_AI_OPTION_SETTINGS ); ?>[api_base]" value="<?php echo esc_attr( $settings['api_base'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Leave as the default unless SuperBot support asks you to change it.', 'superbot' ); ?></p>
					</div>
					<div class="superbot-ai-field"><?php submit_button( __( 'Save settings', 'superbot' ), 'primary', 'submit', false ); ?></div>
				</div>
			</form>

			<div class="superbot-ai-card">
				<h2><?php esc_html_e( 'Store-aware answers (AI Connect)', 'superbot' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Paste these private URLs into SuperBot Dashboard -> Settings -> AI Connect. The catalog endpoint supports page, per_page, and include_variations=1.', 'superbot' ); ?></p>
				<?php self::render_copy_field( 'superbot-ai-store-url', __( 'Store metadata API URL', 'superbot' ), $store_url ); ?>
				<?php self::render_copy_field( 'superbot-ai-products-url', __( 'Products API URL', 'superbot' ), $products_url ); ?>
				<?php self::render_copy_field( 'superbot-ai-order-url', __( 'Orders API URL', 'superbot' ), $order_url ); ?>

				<?php if ( ! superbot_ai_woocommerce_active() ) : ?>
					<div class="superbot-ai-note"><?php esc_html_e( 'WooCommerce is not active. The catalog feed shares recent posts and pages instead, and order lookup is unavailable until WooCommerce is installed.', 'superbot' ); ?></div>
				<?php endif; ?>
				<div class="superbot-ai-note"><?php esc_html_e( 'Keep these URLs private. They include a unique read-only token. Addresses and payment details are never returned by the order endpoint.', 'superbot' ); ?></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 14px;">
					<input type="hidden" name="action" value="superbot_ai_rotate_feed_token" />
					<?php wp_nonce_field( 'superbot_ai_rotate_feed_token' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Rotate feed token', 'superbot' ); ?></button>
				</form>
			</div>

		</div>
		<?php
	}

	/**
	 * Build the three "go live" steps from the saved settings only (no remote
	 * calls). Each step has a status and exactly one link-styled action.
	 *
	 * @param array  $settings      Saved settings (superbot_ai_get_settings()).
	 * @param string $dashboard_url SuperBot setup guide URL.
	 * @return array[]
	 */
	private static function checklist_steps( $settings, $dashboard_url ) {
		$has_site_id = '' !== trim( (string) $settings['site_id'] );
		$enabled     = ! empty( $settings['enabled'] );

		$steps = array();

		$steps[] = array(
			'done'     => $has_site_id,
			'title'    => __( 'Connect your SuperBot account', 'superbot' ),
			'detail'   => $has_site_id
				? __( 'Your Site ID is saved, so this site uses your SuperBot workspace.', 'superbot' )
				: __( 'Create a free SuperBot account (or log in), copy your Site ID from the setup guide, and paste it in Widget settings below.', 'superbot' ),
			'label'    => $has_site_id ? __( 'Change Site ID', 'superbot' ) : __( 'Get your Site ID', 'superbot' ),
			'url'      => $has_site_id ? '#superbot-ai-site-id' : self::GET_SITE_ID_URL,
			'external' => ! $has_site_id,
		);

		if ( ! $has_site_id ) {
			$widget_detail = __( 'Paste your Site ID below first. The widget needs it to know which workspace to answer from.', 'superbot' );
			$widget_label  = __( 'Paste your Site ID', 'superbot' );
			$widget_url    = '#superbot-ai-site-id';
			$widget_ext    = false;
		} elseif ( ! $enabled ) {
			$widget_detail = __( 'The widget is switched off. Tick "Enable widget" below and click Save settings.', 'superbot' );
			$widget_label  = __( 'Turn on the widget', 'superbot' );
			$widget_url    = '#superbot-ai-enabled';
			$widget_ext    = false;
		} else {
			$widget_detail = __( 'The chat widget is on for your public pages. Open your site and ask SuperBot a question to see it answer. If you use a caching plugin, clear its cache once.', 'superbot' );
			$widget_label  = __( 'Try a test chat', 'superbot' );
			$widget_url    = home_url( '/' );
			$widget_ext    = true;
		}
		$steps[] = array(
			'done'     => $has_site_id && $enabled,
			'title'    => __( 'Show the widget on your site', 'superbot' ),
			'detail'   => $widget_detail,
			'label'    => $widget_label,
			'url'      => $widget_url,
			'external' => $widget_ext,
		);

		$steps[] = array(
			'done'     => false,
			'ongoing'  => true,
			'title'    => __( 'Train your AI', 'superbot' ),
			'detail'   => __( 'Add your FAQs, policies and tone in the SuperBot dashboard so answers sound like you.', 'superbot' ),
			'label'    => __( 'Open SuperBot dashboard', 'superbot' ),
			'url'      => 'https://superbotapp.ai/dashboard/training',
			'external' => true,
		);

		return $steps;
	}

	/**
	 * Compact "3 steps to go live" checklist at the top of the settings page.
	 * The first unfinished step is marked current and gets the primary button.
	 *
	 * @param array  $settings      Saved settings.
	 * @param string $dashboard_url SuperBot setup guide URL.
	 */
	private static function render_checklist( $settings, $dashboard_url ) {
		$steps   = self::checklist_steps( $settings, $dashboard_url );
		$current = -1;
		$done    = 0;
		$live    = true;
		foreach ( $steps as $index => $step ) {
			if ( $step['done'] ) {
				++$done;
			} elseif ( -1 === $current ) {
				$current = $index;
			}
			if ( ! $step['done'] && empty( $step['ongoing'] ) ) {
				$live = false;
			}
		}
		?>
		<div class="superbot-ai-card superbot-ai-golive">
			<div class="superbot-ai-golive-head">
				<h2><?php echo $live ? esc_html__( "You're live", 'superbot' ) : esc_html__( '3 steps to go live', 'superbot' ); ?></h2>
				<span class="superbot-ai-golive-progress">
					<?php
					if ( $live ) {
						esc_html_e( 'Keep training your AI to improve its answers.', 'superbot' );
					} else {
						/* translators: 1: number of finished steps, 2: total number of steps. */
						echo esc_html( sprintf( __( '%1$d of %2$d done', 'superbot' ), $done, count( $steps ) ) );
					}
					?>
				</span>
			</div>
			<ol class="superbot-ai-golive-list">
				<?php
				foreach ( $steps as $index => $step ) :
					if ( $step['done'] ) {
						$state = 'done';
					} elseif ( $index === $current ) {
						$state = 'current';
					} else {
						$state = 'todo';
					}
					?>
					<li class="superbot-ai-golive-step is-<?php echo esc_attr( $state ); ?>"<?php echo 'current' === $state ? ' aria-current="step"' : ''; ?>>
						<span class="superbot-ai-golive-marker" aria-hidden="true"><?php echo $step['done'] ? '&#10003;' : esc_html( number_format_i18n( $index + 1 ) ); ?></span>
						<div class="superbot-ai-golive-copy">
							<strong><?php echo esc_html( $step['title'] ); ?></strong>
							<?php if ( 'done' === $state ) : ?>
								<span class="superbot-ai-status superbot-ai-status-ready"><?php esc_html_e( 'Done', 'superbot' ); ?></span>
							<?php elseif ( 'current' === $state ) : ?>
								<span class="superbot-ai-status superbot-ai-status-waiting"><?php esc_html_e( 'Next step', 'superbot' ); ?></span>
							<?php endif; ?>
							<p class="description"><?php echo esc_html( $step['detail'] ); ?></p>
						</div>
						<a class="button<?php echo 'current' === $state ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $step['url'] ); ?>"<?php echo $step['external'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
							<?php echo esc_html( $step['label'] ); ?>
							<?php if ( $step['external'] ) : ?>
								<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'superbot' ); ?></span>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
		<?php
	}

	/**
	 * Render a token-bearing, admin-only copy field.
	 *
	 * @param string $id Field id.
	 * @param string $label Field label.
	 * @param string $url URL.
	 */
	private static function render_copy_field( $id, $label, $url ) {
		?>
		<div class="superbot-ai-field">
			<label class="superbot-ai-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="superbot-ai-url-row">
				<input type="text" id="<?php echo esc_attr( $id ); ?>" readonly value="<?php echo esc_attr( $url ); ?>" />
				<button type="button" class="button superbot-ai-copy" data-superbot-copy="<?php echo esc_attr( $id ); ?>" data-label-idle="<?php esc_attr_e( 'Copy', 'superbot' ); ?>" data-label-copied="<?php esc_attr_e( 'Copied', 'superbot' ); ?>"><?php esc_html_e( 'Copy', 'superbot' ); ?></button>
			</div>
		</div>
		<?php
	}
}
