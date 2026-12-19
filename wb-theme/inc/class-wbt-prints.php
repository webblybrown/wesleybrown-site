<?php
/**
 * Selling prints through WooCommerce.
 *
 * Any photograph the public can see can be bought as an A4 or A3 print.
 * There is one hidden WooCommerce product ("Print"); the photograph and the
 * size travel with the basket line, and the price is taken from the prices
 * set under Galleries > Prints. Nothing here runs unless WooCommerce is
 * active.
 */

defined( 'ABSPATH' ) || exit;

class WBT_Prints {

	const OPTION  = 'wbt_prints';
	const PRODUCT = 'wbt_print_product';
	const ZONES   = 'wbt_print_zones';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_wbt_prints_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_wbt_prints_postage', array( __CLASS__, 'postage' ) );
		add_action( 'after_setup_theme', array( __CLASS__, 'support' ) );

		if ( ! self::woo() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_action( 'wc_ajax_wbt_buy_print', array( __CLASS__, 'ajax_buy' ) );
		add_action( 'wc_ajax_wbt_basket', array( __CLASS__, 'ajax_basket' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'price_lines' ), 20 );
		add_filter( 'woocommerce_cart_item_name', array( __CLASS__, 'line_name' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_thumbnail', array( __CLASS__, 'line_thumbnail' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_permalink', array( __CLASS__, 'line_link' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'line_details' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line' ), 10, 3 );
		add_filter( 'woocommerce_order_item_name', array( __CLASS__, 'order_line_name' ), 10, 2 );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'order_file_link' ), 10, 2 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'free_beats_flat' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'hide_product_page' ) );
	}

	/**
	 * Is WooCommerce running?
	 *
	 * @return bool
	 */
	public static function woo() {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * Tell WooCommerce the theme looks after its pages.
	 */
	public static function support() {
		add_theme_support( 'woocommerce' );
	}

	/**
	 * Settings, with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'enabled' => 0,
				'a4'      => '',
				'a3'      => '',
				'note'    => '',
			)
		);
	}

	/**
	 * The sizes on sale: [ key => [ label, paper size, price ] ]. A size with
	 * no price is not offered.
	 *
	 * @return array
	 */
	public static function sizes() {
		$s   = self::settings();
		$all = array(
			'a4' => array( 'A4', '210 × 297 mm' ),
			'a3' => array( 'A3', '297 × 420 mm' ),
		);
		$out = array();
		foreach ( $all as $key => $size ) {
			$price = (float) $s[ $key ];
			if ( $price > 0 ) {
				$out[ $key ] = array(
					'label' => $size[0],
					'paper' => $size[1],
					'price' => $price,
				);
			}
		}
		return $out;
	}

	/**
	 * Are prints on sale right now?
	 *
	 * @return bool
	 */
	public static function selling() {
		$s = self::settings();
		return self::woo() && ! empty( $s['enabled'] ) && self::sizes() && self::product_id( false );
	}

	/**
	 * A photograph the public can already see: in a gallery, or attached to a
	 * published post.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function is_public_photo( $id ) {
		$id = (int) $id;
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return false;
		}
		$links = class_exists( 'WBG_Slider' ) ? WBG_Slider::gallery_links() : array();
		if ( isset( $links[ $id ] ) ) {
			return true;
		}
		$parent = (int) get_post_field( 'post_parent', $id );
		return $parent && 'post' === get_post_type( $parent ) && 'publish' === get_post_status( $parent );
	}

	/**
	 * A photograph's name for the basket.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private static function photo_name( $id ) {
		$title = function_exists( 'wbg_nice_title' ) ? wbg_nice_title( $id ) : get_the_title( $id );
		/* translators: %d: photograph number */
		return '' !== $title ? $title : sprintf( __( 'Photograph %d', 'wb-gallery' ), $id );
	}

	/* ---------------------------------------------------------------------
	 * The one hidden product
	 * ------------------------------------------------------------------- */

	/**
	 * The "Print" product every sale is a line of. Made the first time it is
	 * needed; hidden from the shop and from search.
	 *
	 * @param bool $create Make it if it is missing.
	 * @return int Product ID, or 0.
	 */
	public static function product_id( $create = true ) {
		$id = (int) get_option( self::PRODUCT, 0 );
		if ( $id && 'product' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
			return $id;
		}
		if ( ! $create || ! self::woo() || ! class_exists( 'WC_Product_Simple' ) ) {
			return 0;
		}
		$sizes   = self::sizes();
		$first   = $sizes ? reset( $sizes ) : array( 'price' => 0 );
		$product = new WC_Product_Simple();
		$product->set_name( __( 'Print', 'wb-gallery' ) );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_regular_price( (string) $first['price'] );
		$product->set_virtual( false );
		$product->set_sold_individually( false );
		$product->set_manage_stock( false );
		$product->set_reviews_allowed( false );
		$product->set_description( __( 'Used by the theme for print sales: every print sold is a line of this product. Leave it published; it is hidden from the shop.', 'wb-gallery' ) );
		$id = (int) $product->save();
		if ( $id ) {
			update_option( self::PRODUCT, $id );
		}
		return $id;
	}

	/**
	 * Nobody should land on the hidden product's own page.
	 */
	public static function hide_product_page() {
		$id = self::product_id( false );
		if ( $id && is_singular( 'product' ) && (int) get_queried_object_id() === $id ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
	}

	/* ---------------------------------------------------------------------
	 * Basket
	 * ------------------------------------------------------------------- */

	/**
	 * What the buy panel needs to know about the basket.
	 *
	 * @return array
	 */
	private static function basket_summary() {
		$cart = WC()->cart;
		return array(
			'count'    => $cart ? (int) $cart->get_cart_contents_count() : 0,
			'total'    => $cart ? html_entity_decode( wp_strip_all_tags( $cart->get_cart_subtotal() ), ENT_QUOTES, 'UTF-8' ) : '',
			'basket'   => wc_get_cart_url(),
			'checkout' => wc_get_checkout_url(),
		);
	}

	/**
	 * Add a print to the basket.
	 */
	public static function ajax_buy() {
		nocache_headers();
		$photo = isset( $_POST['photo'] ) ? absint( $_POST['photo'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$size  = isset( $_POST['size'] ) ? sanitize_key( wp_unslash( $_POST['size'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$qty   = isset( $_POST['qty'] ) ? max( 1, min( 20, absint( $_POST['qty'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$sizes = self::sizes();

		if ( ! self::selling() ) {
			wp_send_json_error( array( 'message' => __( 'Prints are not on sale at the moment.', 'wb-gallery' ) ) );
		}
		if ( ! self::is_public_photo( $photo ) ) {
			wp_send_json_error( array( 'message' => __( 'That photograph is not available as a print.', 'wb-gallery' ) ) );
		}
		if ( ! isset( $sizes[ $size ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a size.', 'wb-gallery' ) ) );
		}
		if ( ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'The basket could not be opened. Reload the page and try again.', 'wb-gallery' ) ) );
		}

		$added = WC()->cart->add_to_cart(
			self::product_id(),
			$qty,
			0,
			array(),
			array(
				'wbt_print' => array(
					'photo' => $photo,
					'size'  => $size,
				),
			)
		);
		if ( ! $added ) {
			$notices = function_exists( 'wc_get_notices' ) ? wc_get_notices( 'error' ) : array();
			$why     = $notices ? wp_strip_all_tags( is_array( $notices[0] ) ? $notices[0]['notice'] : $notices[0] ) : __( 'It could not be added to the basket.', 'wb-gallery' );
			if ( function_exists( 'wc_clear_notices' ) ) {
				wc_clear_notices();
			}
			wp_send_json_error( array( 'message' => $why ) );
		}
		WC()->cart->calculate_totals();
		wp_send_json_success( self::basket_summary() );
	}

	/**
	 * How many things are in the basket (asked by pages served from a cache).
	 */
	public static function ajax_basket() {
		nocache_headers();
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}
		wp_send_json_success( self::basket_summary() );
	}

	/**
	 * Each print line is charged the price for its size.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function price_lines( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$sizes = self::sizes();
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['wbt_print'] ) || empty( $item['data'] ) ) {
				continue;
			}
			$size = isset( $item['wbt_print']['size'] ) ? $item['wbt_print']['size'] : '';
			if ( isset( $sizes[ $size ] ) ) {
				$item['data']->set_price( $sizes[ $size ]['price'] );
			}
			// The basket and checkout (old style or blocks) show the photograph
			// and its name, not the hidden product's.
			$photo = isset( $item['wbt_print']['photo'] ) ? (int) $item['wbt_print']['photo'] : 0;
			if ( $photo ) {
				/* translators: 1: photograph title, 2: size */
				$item['data']->set_name( sprintf( __( '%1$s, %2$s print', 'wb-gallery' ), self::photo_name( $photo ), isset( $sizes[ $size ] ) ? $sizes[ $size ]['label'] : strtoupper( $size ) ) );
				$item['data']->set_image_id( $photo );
			}
		}
	}

	/**
	 * The line's name: the photograph, and that it is a print.
	 *
	 * @param string $name Name.
	 * @param array  $item Cart item.
	 * @return string
	 */
	public static function line_name( $name, $item ) {
		if ( empty( $item['wbt_print']['photo'] ) ) {
			return $name;
		}
		$sizes = self::sizes();
		$size  = isset( $item['wbt_print']['size'], $sizes[ $item['wbt_print']['size'] ] ) ? $sizes[ $item['wbt_print']['size'] ]['label'] : '';
		/* translators: 1: photograph title, 2: size */
		return esc_html( sprintf( __( '%1$s, %2$s print', 'wb-gallery' ), self::photo_name( (int) $item['wbt_print']['photo'] ), $size ) );
	}

	/**
	 * The line's picture: the photograph itself.
	 *
	 * @param string $image Image HTML.
	 * @param array  $item  Cart item.
	 * @return string
	 */
	public static function line_thumbnail( $image, $item ) {
		if ( empty( $item['wbt_print']['photo'] ) ) {
			return $image;
		}
		$own = wp_get_attachment_image( (int) $item['wbt_print']['photo'], 'medium', false, array( 'alt' => '' ) );
		return '' !== $own ? $own : $image;
	}

	/**
	 * The line links to the photograph's gallery, not the hidden product.
	 *
	 * @param string $link Link.
	 * @param array  $item Cart item.
	 * @return string
	 */
	public static function line_link( $link, $item ) {
		if ( empty( $item['wbt_print']['photo'] ) ) {
			return $link;
		}
		$links = class_exists( 'WBG_Slider' ) ? WBG_Slider::gallery_links() : array();
		$id    = (int) $item['wbt_print']['photo'];
		return isset( $links[ $id ] ) ? $links[ $id ][0] : '';
	}

	/**
	 * Size and paper under the line.
	 *
	 * @param array $data Rows.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function line_details( $data, $item ) {
		if ( empty( $item['wbt_print']['photo'] ) ) {
			return $data;
		}
		$sizes = self::sizes();
		$key   = isset( $item['wbt_print']['size'] ) ? $item['wbt_print']['size'] : '';
		if ( isset( $sizes[ $key ] ) ) {
			$data[] = array(
				'key'   => __( 'Size', 'wb-gallery' ),
				'value' => $sizes[ $key ]['label'] . ' (' . $sizes[ $key ]['paper'] . ')',
			);
		}
		return $data;
	}

	/**
	 * The order remembers which photograph and size, for you to print from.
	 *
	 * @param WC_Order_Item_Product $line   Order line.
	 * @param string                $key    Cart item key.
	 * @param array                 $values Cart item.
	 */
	public static function order_line( $line, $key, $values ) {
		if ( empty( $values['wbt_print']['photo'] ) ) {
			return;
		}
		$photo = (int) $values['wbt_print']['photo'];
		$sizes = self::sizes();
		$size  = isset( $values['wbt_print']['size'] ) ? $values['wbt_print']['size'] : '';
		$line->add_meta_data( __( 'Photograph', 'wb-gallery' ), self::photo_name( $photo ), true );
		$line->add_meta_data( __( 'Size', 'wb-gallery' ), isset( $sizes[ $size ] ) ? $sizes[ $size ]['label'] . ' (' . $sizes[ $size ]['paper'] . ')' : strtoupper( $size ), true );
		$line->add_meta_data( __( 'File', 'wb-gallery' ), wp_basename( (string) get_attached_file( $photo ) ), true );
		$line->add_meta_data( '_wbt_photo_id', $photo, true );
		/* translators: 1: photograph title, 2: size */
		$line->set_name( sprintf( __( '%1$s, %2$s print', 'wb-gallery' ), self::photo_name( $photo ), isset( $sizes[ $size ] ) ? $sizes[ $size ]['label'] : strtoupper( $size ) ) );
	}

	/**
	 * Order pages and emails: no link to the hidden product.
	 *
	 * @param string        $name Name HTML.
	 * @param WC_Order_Item $item Item.
	 * @return string
	 */
	public static function order_line_name( $name, $item ) {
		return $item->get_meta( '_wbt_photo_id', true ) ? esc_html( $item->get_name() ) : $name;
	}

	/**
	 * Order screen in the admin: a link to the full-size file to print from.
	 *
	 * @param int           $item_id Item ID.
	 * @param WC_Order_Item $item    Item.
	 */
	public static function order_file_link( $item_id, $item ) {
		$photo = is_object( $item ) && method_exists( $item, 'get_meta' ) ? (int) $item->get_meta( '_wbt_photo_id', true ) : 0;
		$url   = $photo ? wp_get_original_image_url( $photo ) : '';
		if ( $url ) {
			echo '<p><a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the full-size photograph', 'wb-gallery' ) . '</a> <a href="' . esc_url( (string) get_edit_post_link( $photo ) ) . '">' . esc_html__( 'In the Media Library', 'wb-gallery' ) . '</a></p>';
		}
	}

	/**
	 * When free delivery is on offer, the paid UK rate is not shown beside it.
	 *
	 * @param array $rates Rates.
	 * @return array
	 */
	public static function free_beats_flat( $rates ) {
		$free = array();
		foreach ( $rates as $key => $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() ) {
				$free[ $key ] = $rate;
			}
		}
		return $free ? $free : $rates;
	}

	/* ---------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------- */

	/**
	 * The buy panel's script and what it needs to know.
	 */
	public static function assets() {
		if ( ! self::selling() ) {
			return;
		}
		$sizes = array();
		foreach ( self::sizes() as $key => $size ) {
			$sizes[] = array(
				'key'   => $key,
				'label' => $size['label'],
				'paper' => $size['paper'],
				'price' => html_entity_decode( wp_strip_all_tags( wc_price( $size['price'] ) ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		$s = self::settings();
		wp_enqueue_script( 'wbt-prints', get_template_directory_uri() . '/assets/prints.js', array( 'wbt-theme' ), WBT_VERSION, true );
		wp_localize_script(
			'wbt-prints',
			'wbtPrints',
			array(
				'buy'      => WC_AJAX::get_endpoint( 'wbt_buy_print' ),
				'basket'   => WC_AJAX::get_endpoint( 'wbt_basket' ),
				'cartUrl'  => wc_get_cart_url(),
				'sizes'    => $sizes,
				'note'     => (string) $s['note'],
				'delivery' => self::delivery_lines(),
			)
		);
	}

	/**
	 * The delivery terms, in words, for the buy panel.
	 *
	 * @return string[]
	 */
	public static function delivery_lines() {
		$z = get_option( self::ZONES, array() );
		if ( empty( $z['uk'] ) ) {
			return array();
		}
		$money = static function ( $amount ) {
			return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'decimals' => ( floor( $amount ) === (float) $amount ? 0 : 2 ) ) ) ), ENT_QUOTES, 'UTF-8' );
		};
		return array(
			/* translators: 1: UK delivery price, 2: free delivery threshold */
			sprintf( __( 'UK delivery %1$s, or free to the UK mainland when you spend %2$s.', 'wb-gallery' ), $money( (float) $z['uk'] ), $money( (float) $z['free'] ) ),
			/* translators: %s: worldwide delivery price */
			sprintf( __( 'Anywhere else in the world: %s.', 'wb-gallery' ), $money( (float) $z['world'] ) ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Admin: prices and postage
	 * ------------------------------------------------------------------- */

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . WBG_TYPE, __( 'Prints', 'wb-gallery' ), __( 'Prints', 'wb-gallery' ), 'manage_options', 'wbt-prints', array( __CLASS__, 'render' ) );
	}

	/**
	 * Save prices.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change these.', 'wb-gallery' ) );
		}
		check_admin_referer( 'wbt_prints' );
		$price = static function ( $key ) {
			$raw = isset( $_POST[ $key ] ) ? str_replace( array( '£', ',', ' ' ), array( '', '.', '' ), sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			return is_numeric( $raw ) && (float) $raw > 0 ? (string) round( (float) $raw, 2 ) : '';
		};
		update_option(
			self::OPTION,
			array(
				'enabled' => empty( $_POST['enabled'] ) ? 0 : 1,
				'a4'      => $price( 'a4' ),
				'a3'      => $price( 'a3' ),
				'note'    => isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '',
			)
		);
		if ( self::woo() ) {
			self::product_id(); // made now, so the first sale has nothing to wait for
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . WBG_TYPE . '&page=wbt-prints&saved=1' ) );
		exit;
	}

	/**
	 * Postcode areas of the UK that are not the mainland.
	 *
	 * @return string[]
	 */
	private static function offshore_postcodes() {
		$codes = array( 'IM*', 'JE*', 'GY*', 'BT*', 'HS*', 'ZE*', 'KW15*', 'KW16*', 'KW17*', 'IV51*', 'IV55*', 'IV56*', 'PA20*', 'KA27*', 'KA28*', 'TR21*', 'TR22*', 'TR23*', 'TR24*', 'TR25*' );
		foreach ( range( 41, 49 ) as $n ) {
			$codes[] = 'IV' . $n . '*';
			$codes[] = 'PA' . $n . '*';
		}
		foreach ( range( 60, 78 ) as $n ) {
			$codes[] = 'PA' . $n . '*';
		}
		foreach ( range( 42, 44 ) as $n ) {
			$codes[] = 'PH' . $n . '*';
		}
		foreach ( range( 30, 41 ) as $n ) {
			$codes[] = 'PO' . $n . '*';
		}
		return $codes;
	}

	/**
	 * Create (or bring up to date) the delivery zones in WooCommerce:
	 * UK mainland, the rest of the UK, and everywhere else.
	 */
	public static function postage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change these.', 'wb-gallery' ) );
		}
		check_admin_referer( 'wbt_prints_postage' );
		$back = admin_url( 'edit.php?post_type=' . WBG_TYPE . '&page=wbt-prints' );
		if ( ! self::woo() || ! class_exists( 'WC_Shipping_Zone' ) ) {
			wp_safe_redirect( $back . '&postage=nowoo' );
			exit;
		}

		try {
			self::write_zones();
		} catch ( \Throwable $e ) {
			// WooCommerce changed underneath us: say so instead of a blank screen.
			set_transient( 'wbt_prints_error', $e->getMessage(), 60 );
			wp_safe_redirect( $back . '&postage=failed' );
			exit;
		}
		wp_safe_redirect( $back . '&postage=done' );
		exit;
	}

	/**
	 * The zones themselves.
	 */
	private static function write_zones() {
		$amount = static function ( $key, $default ) {
			$raw = isset( $_POST[ $key ] ) ? str_replace( array( '£', ',', ' ' ), array( '', '.', '' ), sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			return is_numeric( $raw ) && (float) $raw >= 0 ? round( (float) $raw, 2 ) : $default;
		};
		$uk    = $amount( 'uk', 5 );
		$free  = $amount( 'free', 30 );
		$world = $amount( 'world', 20 );
		$had   = get_option( self::ZONES, array() );
		$had   = is_array( $had ) ? $had : array();

		// A zone of ours from last time is reused; otherwise a new one is made.
		$zone_for = static function ( $key, $name ) use ( $had ) {
			$zone = null;
			if ( ! empty( $had[ $key . '_zone' ] ) ) {
				try {
					$zone = new WC_Shipping_Zone( (int) $had[ $key . '_zone' ] );
					if ( ! $zone->get_id() ) {
						$zone = null;
					}
				} catch ( Exception $e ) {
					$zone = null;
				}
			}
			if ( ! $zone ) {
				$zone = new WC_Shipping_Zone();
			}
			$zone->set_zone_name( $name );
			$zone->set_locations( array() );
			return $zone;
		};
		// One method of a kind per zone: found, or added.
		$method_for = static function ( $zone, $type ) {
			foreach ( $zone->get_shipping_methods() as $method ) {
				if ( $type === $method->id ) {
					return (int) $method->instance_id;
				}
			}
			return (int) $zone->add_shipping_method( $type );
		};
		$flat = static function ( $instance, $title, $cost ) {
			update_option(
				'woocommerce_flat_rate_' . $instance . '_settings',
				array(
					'title'      => $title,
					'tax_status' => 'none',
					'cost'       => (string) $cost,
				)
			);
		};

		// 1. The rest of the UK (islands, Highlands postcodes, Northern Ireland,
		// Isle of Man, Channel Islands): the flat rate, no free delivery. It is
		// listed first, because WooCommerce uses the first zone that matches.
		$islands = $zone_for( 'islands', __( 'UK: islands, Highlands and Northern Ireland', 'wb-gallery' ) );
		foreach ( array( 'IM', 'JE', 'GG' ) as $country ) {
			$islands->add_location( $country, 'country' );
		}
		$islands->add_location( 'GB', 'country' );
		foreach ( self::offshore_postcodes() as $code ) {
			$islands->add_location( $code, 'postcode' );
		}
		$islands->set_zone_order( 1 );
		$islands->save();
		$flat( $method_for( $islands, 'flat_rate' ), __( 'UK delivery', 'wb-gallery' ), $uk );

		// 2. UK mainland: the flat rate, or free over the threshold.
		$mainland = $zone_for( 'mainland', __( 'UK mainland', 'wb-gallery' ) );
		$mainland->add_location( 'GB', 'country' );
		$mainland->set_zone_order( 2 );
		$mainland->save();
		$flat( $method_for( $mainland, 'flat_rate' ), __( 'UK delivery', 'wb-gallery' ), $uk );
		update_option(
			'woocommerce_free_shipping_' . $method_for( $mainland, 'free_shipping' ) . '_settings',
			array(
				'title'            => __( 'Free UK delivery', 'wb-gallery' ),
				'requires'         => 'min_amount',
				'min_amount'       => (string) $free,
				'ignore_discounts' => 'no',
			)
		);

		// 3. Everywhere else: WooCommerce's own "locations not covered" zone.
		$rest = new WC_Shipping_Zone( 0 );
		$flat( $method_for( $rest, 'flat_rate' ), __( 'Worldwide delivery', 'wb-gallery' ), $world );

		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
		update_option(
			self::ZONES,
			array(
				'uk'            => $uk,
				'free'          => $free,
				'world'         => $world,
				'islands_zone'  => (int) $islands->get_id(),
				'mainland_zone' => (int) $mainland->get_id(),
			)
		);
	}

	/**
	 * The Prints screen.
	 */
	public static function render() {
		$s     = self::settings();
		$z     = get_option( self::ZONES, array() );
		$z     = wp_parse_args(
			is_array( $z ) ? $z : array(),
			array(
				'uk'    => 5,
				'free'  => 30,
				'world' => 20,
			)
		);
		$woo   = self::woo();
		$sym   = $woo && function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '£';
		$set   = ! empty( $z['mainland_zone'] );
		$ready = self::selling();
		?>
		<div class="wrap wbt-prints">
			<h1><?php esc_html_e( 'Prints', 'wb-gallery' ); ?></h1>
			<p class="description" style="max-width:720px;font-size:14px"><?php esc_html_e( 'Every photograph visitors can see (in a gallery or a published post) gets a "Buy a print" button in the photo viewer. Set the price of each size here. Orders arrive in WooCommerce > Orders, each line naming the photograph, the size and the file, with a button to open the full-size photograph.', 'wb-gallery' ); ?></p>

			<?php if ( ! $woo ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'WooCommerce is not active. Activate it, then come back here.', 'wb-gallery' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Prices saved.', 'wb-gallery' ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['postage'] ) && 'done' === $_GET['postage'] ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Delivery set up in WooCommerce. Check it under WooCommerce > Settings > Shipping.', 'wb-gallery' ); ?></p></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['postage'] ) && 'failed' === $_GET['postage'] ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( sprintf( /* translators: %s: error */ __( 'Delivery could not be set up automatically (%s). Set the three rates by hand under WooCommerce > Settings > Shipping, and tell the theme author.', 'wb-gallery' ), (string) get_transient( 'wbt_prints_error' ) ) ); ?></p></div>
			<?php endif; ?>
			<p>
				<strong><?php esc_html_e( 'Status:', 'wb-gallery' ); ?></strong>
				<?php
				if ( $ready && $set ) {
					esc_html_e( 'Prints are on sale.', 'wb-gallery' );
				} elseif ( $ready ) {
					esc_html_e( 'Prints are on sale, but delivery has not been set up from here yet (see below).', 'wb-gallery' );
				} else {
					esc_html_e( 'Not on sale yet: tick "Sell prints", give at least one size a price and save.', 'wb-gallery' );
				}
				?>
			</p>

			<h2><?php esc_html_e( 'Prices', 'wb-gallery' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wbt_prints_save" />
				<?php wp_nonce_field( 'wbt_prints' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Sell prints', 'wb-gallery' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?> /> <?php esc_html_e( 'Show "Buy a print" on the site', 'wb-gallery' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbt-a4"><?php esc_html_e( 'A4 print (210 × 297 mm)', 'wb-gallery' ); ?></label></th>
						<td><?php echo esc_html( $sym ); ?> <input type="text" inputmode="decimal" id="wbt-a4" name="a4" value="<?php echo esc_attr( $s['a4'] ); ?>" class="small-text" style="width:110px" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbt-a3"><?php esc_html_e( 'A3 print (297 × 420 mm)', 'wb-gallery' ); ?></label></th>
						<td><?php echo esc_html( $sym ); ?> <input type="text" inputmode="decimal" id="wbt-a3" name="a3" value="<?php echo esc_attr( $s['a3'] ); ?>" class="small-text" style="width:110px" />
						<p class="description"><?php esc_html_e( 'Leave a size empty to stop offering it. A new price applies to anything already in a basket as well.', 'wb-gallery' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbt-note"><?php esc_html_e( 'A line about the prints', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbt-note" name="note" value="<?php echo esc_attr( $s['note'] ); ?>" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Printed on archival lustre paper and posted flat within 7 days.', 'wb-gallery' ); ?>" />
						<p class="description"><?php esc_html_e( 'Shown in the buy panel. Optional.', 'wb-gallery' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save prices', 'wb-gallery' ) ); ?>
			</form>

			<h2><?php esc_html_e( 'Delivery', 'wb-gallery' ); ?></h2>
			<p class="description" style="max-width:720px"><?php esc_html_e( 'This writes the delivery charges into WooCommerce for you: a flat UK rate, free delivery to the UK mainland over an order value, and one rate for the rest of the world. The Scottish islands and some Highlands postcodes, Northern Ireland, the Isle of Wight, the Isles of Scilly, the Isle of Man and the Channel Islands pay the flat UK rate without the free offer. Pressing it again updates the same zones.', 'wb-gallery' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wbt_prints_postage" />
				<?php wp_nonce_field( 'wbt_prints_postage' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wbt-uk"><?php esc_html_e( 'UK delivery', 'wb-gallery' ); ?></label></th>
						<td><?php echo esc_html( $sym ); ?> <input type="text" inputmode="decimal" id="wbt-uk" name="uk" value="<?php echo esc_attr( $z['uk'] ); ?>" style="width:110px" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbt-free"><?php esc_html_e( 'Free to the UK mainland when the order is at least', 'wb-gallery' ); ?></label></th>
						<td><?php echo esc_html( $sym ); ?> <input type="text" inputmode="decimal" id="wbt-free" name="free" value="<?php echo esc_attr( $z['free'] ); ?>" style="width:110px" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbt-world"><?php esc_html_e( 'Rest of the world', 'wb-gallery' ); ?></label></th>
						<td><?php echo esc_html( $sym ); ?> <input type="text" inputmode="decimal" id="wbt-world" name="world" value="<?php echo esc_attr( $z['world'] ); ?>" style="width:110px" /></td>
					</tr>
				</table>
				<?php submit_button( $set ? __( 'Update delivery in WooCommerce', 'wb-gallery' ) : __( 'Set up delivery in WooCommerce', 'wb-gallery' ), 'secondary', 'submit', true, $woo ? array() : array( 'disabled' => 'disabled' ) ); ?>
			</form>
			<p class="description" style="max-width:720px"><?php esc_html_e( 'If you had already made delivery zones in WooCommerce by hand, remove those under WooCommerce > Settings > Shipping so only these three apply.', 'wb-gallery' ); ?></p>
		</div>
		<?php
	}
}
