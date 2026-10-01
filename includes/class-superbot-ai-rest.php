<?php
/**
 * Secure REST feeds for SuperBot AI Connect.
 *
 * @package SuperBot_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only REST feeds the SuperBot dashboard consumes via AI Connect.
 */
class Superbot_AI_REST {

	const MAX_PAGE_SIZE              = 100;
	const MAX_VARIATIONS_PER_PRODUCT = 50;

	/** Order-lookup throttle: FAILED attempts allowed per IP per window. */
	const ORDER_FAILURES_PER_WINDOW = 40;
	const ORDER_RATE_WINDOW         = 600;

	/**
	 * Register the REST hook.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register every superbot/v1 route.
	 */
	public static function register_routes() {
		register_rest_route(
			'superbot/v1',
			'/store',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_store' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
			)
		);

		register_rest_route(
			'superbot/v1',
			'/products',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_products' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
				'args'                => array(
					'page'               => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page'           => array(
						'type'              => 'integer',
						'default'           => self::MAX_PAGE_SIZE,
						'sanitize_callback' => 'absint',
					),
					'include_variations' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			'superbot/v1',
			'/order',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_order' ),
				'permission_callback' => array( __CLASS__, 'check_token' ),
				'args'                => array(
					'order_id' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'email'    => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
				),
			)
		);
	}

	/**
	 * Validate the shared secret: ?token= query parameter or X-Superbot-Token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function check_token( $request ) {
		// Header first. A token in a query string is copied into server access
		// logs, proxy logs, and browser history, so the header is the path we
		// want callers on; the query parameter stays supported because existing
		// AI Connect configurations were set up with full URLs.
		$provided = $request->get_header( 'x-superbot-token' );
		if ( ! is_string( $provided ) || '' === $provided ) {
			$provided = $request->get_param( 'token' );
		}

		// peek, not get: this runs before authentication, so it must never be
		// able to write. An absent token means the feeds are simply closed.
		$expected = superbot_ai_peek_token();
		if ( '' !== $expected && is_string( $provided ) && '' !== $provided && hash_equals( $expected, $provided ) ) {
			return true;
		}

		return new WP_Error(
			'superbot_ai_forbidden',
			__( 'Invalid or missing token.', 'superbot' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Per-IP throttle for the order endpoint, counting failures only.
	 *
	 * The token authenticates the *integration*, not the person holding it. If
	 * it ever leaks, the order endpoint is an oracle: guess an order id, guess
	 * an email, learn whether they belong together. Bounding the guess rate is
	 * what turns that from an afternoon's work into an infeasible one.
	 *
	 * Only misses are counted. Every request comes from one caller -- SuperBot's
	 * backend -- so a budget spent by successful lookups would throttle a busy
	 * store's real customers at exactly the moment they are asking where their
	 * order is. A brute-force search produces misses by definition; a working
	 * integration produces hits, and pays nothing.
	 *
	 * Stored as one options row per caller per time window. The window number
	 * is part of the key, so a new window starts from zero without any expiry
	 * bookkeeping, and stale windows are swept on the next miss.
	 */
	private static function rate_limit_key() {
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$window = (int) floor( time() / self::ORDER_RATE_WINDOW );
		return 'superbot_ai_ol_' . $window . '_' . md5( $ip );
	}

	/**
	 * Whether this caller still has failed-lookup budget left.
	 *
	 * Read straight from the table: get_option() would hand back a value cached
	 * earlier in the request or in a persistent object cache, and the counter
	 * is written below with SQL that bypasses both.
	 *
	 * @return bool
	 */
	private static function within_order_rate_limit() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must see the live counter; a cached read defeats the limit.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				self::rate_limit_key()
			)
		);

		return (int) $count < self::ORDER_FAILURES_PER_WINDOW;
	}

	/**
	 * Charge one failed lookup against this caller's budget.
	 *
	 * A single INSERT ... ON DUPLICATE KEY UPDATE, so concurrent misses each
	 * count: there is no read-then-write for two requests to race on. Old
	 * windows are deleted here too, so the table never accumulates rows.
	 */
	private static function record_failed_order_lookup() {
		global $wpdb;

		$key = self::rate_limit_key();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic counter; caching would defeat it.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no')
				ON DUPLICATE KEY UPDATE option_value = option_value + 1",
				$key
			)
		);

		$current_prefix = 'superbot_ai_ol_' . (int) floor( time() / self::ORDER_RATE_WINDOW ) . '_';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sweep of expired counter rows.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s",
				$wpdb->esc_like( 'superbot_ai_ol_' ) . '%',
				$wpdb->esc_like( $current_prefix ) . '%'
			)
		);
	}

	/**
	 * GET /superbot/v1/store
	 *
	 * Returns a small, non-sensitive capability description. This lets the
	 * SuperBot dashboard identify a WooCommerce connection before it reads the
	 * catalog, without exposing admin or customer data.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_store() {
		$woocommerce_active = superbot_ai_woocommerce_active();

		return rest_ensure_response(
			array(
				'source'       => $woocommerce_active ? 'woocommerce' : 'wordpress',
				'site_name'    => get_bloginfo( 'name' ),
				'site_url'     => home_url( '/' ),
				'language'     => get_locale(),
				'currency'     => $woocommerce_active && function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
				'capabilities' => array(
					'catalog'      => true,
					'order_lookup' => $woocommerce_active,
					'pagination'   => true,
					'variations'   => $woocommerce_active,
				),
				'versions'     => array(
					'wordpress'   => get_bloginfo( 'version' ),
					'woocommerce' => $woocommerce_active && defined( 'WC_VERSION' ) ? WC_VERSION : '',
					'plugin'      => SUPERBOT_AI_VERSION,
				),
			)
		);
	}

	/**
	 * GET /superbot/v1/products?page=1&per_page=100&include_variations=0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_products( $request ) {
		if ( superbot_ai_woocommerce_active() && function_exists( 'wc_get_products' ) ) {
			return rest_ensure_response( self::woocommerce_products( $request ) );
		}
		return rest_ensure_response( self::content_fallback( $request ) );
	}

	/**
	 * Published WooCommerce products with public-safe fields only.
	 *
	 * Variants are deliberately opt-in: a storefront with many variable products
	 * should not accidentally create a very expensive request while a basic
	 * catalog crawl is running.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function woocommerce_products( $request ) {
		$page               = max( 1, absint( $request->get_param( 'page' ) ) );
		$per_page           = absint( $request->get_param( 'per_page' ) );
		$per_page           = min( self::MAX_PAGE_SIZE, max( 1, $per_page ? $per_page : self::MAX_PAGE_SIZE ) );
		$include_variations = (bool) $request->get_param( 'include_variations' );

		$result = wc_get_products(
			array(
				'status'   => 'publish',
				'limit'    => $per_page,
				'page'     => $page,
				'paginate' => true,
				'orderby'  => 'date',
				'order'    => 'DESC',
			)
		);

		$products      = is_object( $result ) && isset( $result->products ) ? $result->products : array();
		$total         = is_object( $result ) && isset( $result->total ) ? absint( $result->total ) : count( $products );
		$max_num_pages = is_object( $result ) && isset( $result->max_num_pages ) ? absint( $result->max_num_pages ) : 1;
		$items         = array();

		foreach ( $products as $product ) {
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
				continue;
			}
			$items[] = self::format_product( $product, $include_variations );
		}

		return array(
			'source'     => 'woocommerce',
			'count'      => count( $items ),
			'pagination' => array(
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $total,
				'total_pages' => max( 1, $max_num_pages ),
			),
			'products'   => $items,
		);
	}

	/**
	 * Format a WooCommerce product into the cross-platform catalog contract.
	 *
	 * @param WC_Product $product Product.
	 * @param bool       $include_variations Whether variants were requested.
	 * @return array
	 */
	private static function format_product( $product, $include_variations ) {
		$image_id = $product->get_image_id();
		$date     = $product->get_date_modified();
		$gallery  = array();

		foreach ( array_slice( (array) $product->get_gallery_image_ids(), 0, 10 ) as $gallery_id ) {
			$image_url = wp_get_attachment_image_url( $gallery_id, 'large' );
			if ( $image_url ) {
				$gallery[] = $image_url;
			}
		}

		$item = array(
			'id'                => $product->get_id(),
			'parent_id'         => $product->get_parent_id(),
			'type'              => $product->get_type(),
			'name'              => $product->get_name(),
			'slug'              => $product->get_slug(),
			'sku'               => $product->get_sku(),
			'status'            => $product->get_status(),
			'permalink'         => $product->get_permalink(),
			'price'             => $product->get_price(),
			'regular_price'     => $product->get_regular_price(),
			'sale_price'        => $product->get_sale_price(),
			'currency'          => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'on_sale'           => $product->is_on_sale(),
			'stock_status'      => $product->get_stock_status(),
			'stock_quantity'    => $product->managing_stock() ? $product->get_stock_quantity() : null,
			'description'       => wp_strip_all_tags( $product->get_description() ),
			'short_description' => wp_strip_all_tags( $product->get_short_description() ),
			'image'             => $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '',
			'gallery'           => $gallery,
			'categories'        => self::product_categories( $product->get_id() ),
			'updated_at'        => $date ? $date->date( DATE_ATOM ) : '',
		);

		if ( $include_variations && is_a( $product, 'WC_Product_Variable' ) ) {
			$item['variations'] = self::product_variations( $product );
		}

		/**
		 * Filter a public product item before it is sent to SuperBot.
		 *
		 * @since 1.1.0
		 *
		 * @param array      $item Product data.
		 * @param WC_Product $product Product instance.
		 */
		return apply_filters( 'superbot_ai_product_feed_item', $item, $product );
	}

	/**
	 * Public category names and IDs only.
	 *
	 * @param int $product_id Product ID.
	 * @return array
	 */
	private static function product_categories( $product_id ) {
		$terms = wp_get_post_terms( $product_id, 'product_cat' );
		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$categories = array();
		foreach ( $terms as $term ) {
			$categories[] = array(
				'id'   => $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
			);
		}
		return $categories;
	}

	/**
	 * Fetch a bounded set of public variants.
	 *
	 * @param WC_Product_Variable $product Variable product.
	 * @return array
	 */
	private static function product_variations( $product ) {
		$items = array();
		foreach ( array_slice( $product->get_children(), 0, self::MAX_VARIATIONS_PER_PRODUCT ) as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( ! $variation || ! is_a( $variation, 'WC_Product_Variation' ) ) {
				continue;
			}
			$image_id = $variation->get_image_id();
			$items[]  = array(
				'id'             => $variation->get_id(),
				'sku'            => $variation->get_sku(),
				'attributes'     => $variation->get_attributes(),
				'price'          => $variation->get_price(),
				'regular_price'  => $variation->get_regular_price(),
				'sale_price'     => $variation->get_sale_price(),
				'stock_status'   => $variation->get_stock_status(),
				'stock_quantity' => $variation->managing_stock() ? $variation->get_stock_quantity() : null,
				'image'          => $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '',
			);
		}
		return $items;
	}

	/**
	 * Fallback when WooCommerce is not installed: published posts and pages.
	 *
	 * This path used to ignore page and per_page and always return the 100 most
	 * recent items, so a site with more content than that could never be read
	 * past the first page -- the route accepted the parameters and the readme
	 * advertised paging, but only the WooCommerce branch honoured either.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function content_fallback( $request ) {
		$page     = max( 1, absint( $request->get_param( 'page' ) ) );
		$per_page = absint( $request->get_param( 'per_page' ) );
		$per_page = min( self::MAX_PAGE_SIZE, max( 1, $per_page ? $per_page : self::MAX_PAGE_SIZE ) );

		$query = new WP_Query(
			array(
				'post_type'              => array( 'post', 'page' ),
				'post_status'            => 'publish',
				'posts_per_page'         => $per_page,
				'paged'                  => $page,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'      => $post->ID,
				'type'    => $post->post_type,
				'title'   => get_the_title( $post ),
				'url'     => get_permalink( $post ),
				'excerpt' => wp_strip_all_tags( get_the_excerpt( $post ) ),
			);
		}

		return array(
			'source'     => 'content',
			'count'      => count( $items ),
			'pagination' => array(
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => max( 1, (int) $query->max_num_pages ),
			),
			'items'      => $items,
		);
	}

	/**
	 * Ids of orders whose customer-facing number (order meta `_order_number`,
	 * as written by sequential-numbering plugins) equals the requested number.
	 *
	 * @since 1.2.2
	 *
	 * @param string $wanted Customer-facing order number.
	 * @return int[]
	 */
	private static function find_order_ids_by_number_meta( $wanted ) {
		$query = array(
			'limit'   => 5,
			'return'  => 'ids',
			'orderby' => 'date',
			'order'   => 'DESC',
		);

		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		if ( $hpos ) {
			// HPOS supports meta_query directly. Bounded to 5 rows and only
			// reached when the id lookup already missed.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query['meta_query'] = array(
				array(
					'key'   => '_order_number',
					'value' => $wanted,
				),
			);
			return wc_get_orders( $query );
		}

		// The legacy posts datastore rejects meta_query ("called incorrectly"
		// since WooCommerce 9.2) and ignores it, so map the lookup onto the
		// WP_Query arguments that datastore does pass through.
		$map = static function ( $wp_query_args, $query_vars ) use ( $wanted ) {
			if ( ! empty( $query_vars['superbot_order_number'] ) ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				$wp_query_args['meta_key']   = '_order_number';
				$wp_query_args['meta_value'] = $wanted; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			}
			return $wp_query_args;
		};
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $map, 10, 2 );
		$query['superbot_order_number'] = $wanted;
		$ids = wc_get_orders( $query );
		remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $map, 10 );

		return $ids;
	}

	/**
	 * Resolve what the customer calls their order number to a WC_Order.
	 *
	 * On a stock store the order number is the post id, so wc_get_order() is
	 * enough. Sequential-order-number plugins break that: the number printed on
	 * the confirmation email is the only one the customer has, and it is not the
	 * id. Looking up by id alone meant those stores could never answer "where is
	 * order #1042" -- the one question this endpoint exists for.
	 *
	 * The id path is tried first and the search is a last resort, so the common
	 * case stays a single object read.
	 *
	 * @param string $requested Order id or customer-facing order number.
	 * @return WC_Order|false
	 */
	private static function find_order( $requested ) {
		$wanted = ltrim( $requested, '#' );

		// Stock stores: the order number IS the post id, so one read settles it.
		// The number is compared rather than assumed, so a store using sequential
		// numbers cannot have id 1042 returned for order #1042.
		$numeric = absint( $wanted );
		if ( $numeric ) {
			$order = wc_get_order( $numeric );
			if ( $order && is_a( $order, 'WC_Order' ) && (string) $order->get_order_number() === $wanted ) {
				return $order;
			}
		}

		// Sequential-number stores keep the displayed number in order meta.
		$matches = self::find_order_ids_by_number_meta( $wanted );

		foreach ( (array) $matches as $match_id ) {
			$order = wc_get_order( $match_id );
			if ( $order && is_a( $order, 'WC_Order' ) && (string) $order->get_order_number() === $wanted ) {
				return $order;
			}
		}

		return false;
	}

	/**
	 * GET /superbot/v1/order?order_id=&email=
	 *
	 * Returns safe order fields only when the email matches the billing email.
	 * A mismatch returns the same 404 as an absent order, so callers cannot use
	 * the endpoint to probe which order IDs exist.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_order( $request ) {
		if ( ! superbot_ai_woocommerce_active() ) {
			return new WP_Error(
				'superbot_ai_no_woocommerce',
				__( 'WooCommerce is not active on this site.', 'superbot' ),
				array( 'status' => 501 )
			);
		}

		$requested = trim( (string) $request->get_param( 'order_id' ) );
		$email     = strtolower( trim( (string) $request->get_param( 'email' ) ) );
		$not_found = new WP_Error(
			'superbot_ai_order_not_found',
			__( 'Order not found.', 'superbot' ),
			array( 'status' => 404 )
		);

		// Checked before any lookup work, so a caller that is out of budget costs
		// nothing but the check itself.
		if ( ! self::within_order_rate_limit() ) {
			return new WP_Error(
				'superbot_ai_rate_limited',
				__( 'Too many failed order lookups. Try again shortly.', 'superbot' ),
				array( 'status' => 429 )
			);
		}

		if ( '' === $requested || ! is_email( $email ) ) {
			self::record_failed_order_lookup();
			return $not_found;
		}

		$order = self::find_order( $requested );
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			self::record_failed_order_lookup();
			return $not_found;
		}

		$billing_email = strtolower( trim( (string) $order->get_billing_email() ) );
		if ( '' === $billing_email || ! hash_equals( $billing_email, $email ) ) {
			// The email mismatch is the guess worth charging for: it is the one
			// an attacker repeats while sweeping addresses against a known order.
			self::record_failed_order_lookup();
			return $not_found;
		}

		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => $item->get_name(),
				'sku'      => $item->get_product() ? $item->get_product()->get_sku() : '',
				'quantity' => $item->get_quantity(),
			);
		}

		$date = $order->get_date_created();
		return rest_ensure_response(
			array(
				'order_id'     => $order->get_id(),
				'order_number' => $order->get_order_number(),
				'status'       => $order->get_status(),
				'date'         => $date ? $date->date( DATE_ATOM ) : '',
				'total'        => $order->get_total(),
				'currency'     => $order->get_currency(),
				'items'        => $items,
			)
		);
	}
}
