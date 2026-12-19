<?php
/**
 * Galleries: the gallery editor, the [wb_gallery] shortcode and its output.
 */

defined( 'ABSPATH' ) || exit;

class WBG_Galleries {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_type' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'take_over_envira' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_shortcode( 'wb_gallery', array( __CLASS__, 'shortcode' ) );
		add_filter( 'render_block', array( __CLASS__, 'envira_block' ), 10, 2 );

		add_action( 'add_meta_boxes_' . WBG_TYPE, array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . WBG_TYPE, array( __CLASS__, 'save' ) );
		add_filter( 'manage_' . WBG_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . WBG_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	/**
	 * The gallery post type (admin only; galleries are shown through the shortcode).
	 */
	public static function register_type() {
		register_post_type(
			WBG_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Galleries', 'wb-gallery' ),
					'singular_name' => __( 'Gallery', 'wb-gallery' ),
					'menu_name'     => __( 'Galleries', 'wb-gallery' ),
					'all_items'     => __( 'All galleries', 'wb-gallery' ),
					'add_new'       => __( 'Add new', 'wb-gallery' ),
					'add_new_item'  => __( 'Add new gallery', 'wb-gallery' ),
					'edit_item'     => __( 'Edit gallery', 'wb-gallery' ),
					'search_items'  => __( 'Search galleries', 'wb-gallery' ),
					'not_found'     => __( 'No galleries yet.', 'wb-gallery' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-format-gallery',
				'menu_position'   => 27,
				'supports'        => array( 'title' ),
				'capability_type' => 'page',
			)
		);
	}

	/**
	 * Front-end files. The stylesheet is tiny and loads everywhere so galleries
	 * never flash unstyled; the script only loads on pages that use it.
	 */
	public static function assets() {
		wp_enqueue_style( 'wbg-front', WBG_URL . 'assets/gallery.css', array(), WBG_VERSION );
		wp_register_script( 'wbg-front', WBG_URL . 'assets/gallery.js', array(), WBG_VERSION, true );
	}

	/**
	 * A gallery's image IDs, in order.
	 *
	 * @param int $gallery_id Gallery ID.
	 * @return int[]
	 */
	public static function get_images( $gallery_id ) {
		$ids = get_post_meta( $gallery_id, WBG_META_IMAGES, true );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
	}

	/**
	 * The page a gallery is shown on.
	 *
	 * @param int $gallery_id Gallery ID.
	 * @return string URL or ''.
	 */
	public static function page_url( $gallery_id ) {
		$page_id = (int) get_post_meta( $gallery_id, '_wbg_page_id', true );
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			return (string) get_permalink( $page_id );
		}
		return (string) get_post_meta( $gallery_id, '_wbg_page_url', true );
	}

	/**
	 * The gallery set to show on a page, if any.
	 *
	 * @param int $page_id Page ID.
	 * @return int Gallery ID or 0.
	 */
	public static function for_page( $page_id ) {
		static $cache = array();
		$page_id = (int) $page_id;
		if ( ! $page_id ) {
			return 0;
		}
		if ( ! isset( $cache[ $page_id ] ) ) {
			$found = get_posts(
				array(
					'post_type'      => WBG_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_wbg_page_id',
					'meta_value'     => (string) $page_id,
					'no_found_rows'  => true,
				)
			);
			$cache[ $page_id ] = $found ? (int) $found[0] : 0;
		}
		return $cache[ $page_id ];
	}

	/**
	 * [wb_gallery id="123"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'ids'  => '',
				'set'  => '',
				'from' => 1,
			),
			$atts,
			'wb_gallery'
		);

		// [wb_gallery ids="12,15,19"]: a one-off set of photographs, e.g. inside a post.
		if ( '' !== trim( (string) $atts['ids'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', explode( ',', (string) $atts['ids'] ) ) ) );
			return $ids ? self::render( 0, $ids, sanitize_key( $atts['set'] ), max( 1, absint( $atts['from'] ) ) ) : '';
		}

		$id = absint( $atts['id'] );
		if ( ! $id || WBG_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
			return '';
		}
		return self::render( $id );
	}

	/**
	 * Once Envira Gallery is switched off, its shortcodes on existing pages are
	 * answered by the imported galleries, so no page needs editing.
	 */
	public static function take_over_envira() {
		if ( ! shortcode_exists( 'envira-gallery' ) ) {
			add_shortcode( 'envira-gallery', array( __CLASS__, 'envira_shortcode' ) );
		}
	}

	/**
	 * The imported gallery that came from an Envira gallery.
	 *
	 * @param string $key   Meta key (_wbg_envira_id or _wbg_envira_slug).
	 * @param string $value Envira ID or slug.
	 * @return int Gallery ID or 0.
	 */
	public static function find_imported( $key, $value ) {
		$found = get_posts(
			array(
				'post_type'      => WBG_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => $key,
				'meta_value'     => (string) $value,
				'no_found_rows'  => true,
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * [envira-gallery id="211"] / [envira-gallery slug="landscapes"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function envira_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'slug' => '',
			),
			$atts
		);

		$gallery = 0;
		if ( absint( $atts['id'] ) ) {
			$gallery = self::find_imported( '_wbg_envira_id', absint( $atts['id'] ) );
		} elseif ( '' !== $atts['slug'] ) {
			$gallery = self::find_imported( '_wbg_envira_slug', sanitize_title( $atts['slug'] ) );
		}
		return $gallery ? self::render( $gallery ) : '';
	}

	/**
	 * Envira's block, once Envira is switched off.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block.
	 * @return string
	 */
	public static function envira_block( $content, $block ) {
		if ( empty( $block['blockName'] ) || 'envira/envira-gallery' !== $block['blockName'] || class_exists( 'Envira_Gallery' ) || class_exists( 'Envira_Gallery_Lite' ) ) {
			return $content;
		}
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		foreach ( array( 'galleryId', 'gallery_id', 'id' ) as $key ) {
			if ( ! empty( $attrs[ $key ] ) && absint( $attrs[ $key ] ) ) {
				$gallery = self::find_imported( '_wbg_envira_id', absint( $attrs[ $key ] ) );
				return $gallery ? self::render( $gallery ) : $content;
			}
		}
		return $content;
	}

	/**
	 * Gallery HTML: a justified grid of links that the lightbox script picks up.
	 * Without JavaScript each thumbnail simply links to the large image.
	 *
	 * @param int        $gallery_id Gallery ID (0 with $only_ids).
	 * @param int[]|null $only_ids   Show exactly these photographs instead.
	 * @return string
	 */
	public static function render( $gallery_id, $only_ids = null, $set = '', $from = 1 ) {
		$ids = is_array( $only_ids ) ? $only_ids : self::get_images( $gallery_id );
		if ( empty( $ids ) ) {
			return '';
		}

		_prime_post_caches( $ids, false, true );

		$settings = wbg_get_settings();
		$sizes    = array(
			'small'  => 240,
			'medium' => 320,
			'large'  => 420,
		);
		$size     = isset( $sizes[ $settings['thumb_size'] ] ) ? $sizes[ $settings['thumb_size'] ] : 320;
		$layout   = in_array( $settings['gallery_layout'], array( 'masonry', 'rows', 'grid' ), true ) ? $settings['gallery_layout'] : 'masonry';
		$gap      = max( 0, min( 40, (int) $settings['gap'] ) );
		$items    = '';
		$number   = max( 1, (int) $from ) - 1; // one part of a split gallery carries on counting

		foreach ( $ids as $id ) {
			$meta = wp_get_attachment_metadata( $id );
			$full = wp_get_attachment_image_src( $id, '2048x2048' );
			if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || ! $full ) {
				continue;
			}

			$ratio = round( $meta['width'] / $meta['height'], 4 );
			$title = wbg_nice_title( $id );
			$alt   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			if ( '' === $alt ) {
				// Every photograph gets a description for search engines and screen readers.
				/* translators: 1: gallery name, 2: photographer */
				$alt = '' !== $title ? $title : sprintf( __( '%1$s photograph by %2$s', 'wb-gallery' ), get_the_title( $gallery_id ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
			}
			$image = wp_get_attachment_image(
				$id,
				'medium_large',
				false,
				array(
					'loading'  => 'lazy',
					'decoding' => 'async',
					'alt'      => $alt,
					'sizes'    => (int) ceil( max( 1, $ratio ) * $size * 1.3 ) . 'px',
				)
			);

			// When it was taken (or, with no date in the file, uploaded): what
			// "Newest" and "Oldest" sort by. The number is its place in my order.
			$taken = ! empty( $meta['image_meta']['created_timestamp'] ) ? (int) $meta['image_meta']['created_timestamp'] : (int) get_post_time( 'U', true, $id );
			++$number;

			$items .= sprintf(
				'<a class="wbg-item" href="%1$s" style="--r:%2$s" data-id="%6$d" data-n="%7$d" data-date="%8$d"%3$s>%4$s%5$s</a>',
				esc_url( $full[0] ),
				esc_attr( $ratio ),
				'' !== $title ? ' data-title="' . esc_attr( $title ) . '"' : '',
				$image,
				( '' !== $title && $settings['show_titles'] ) ? '<span class="wbg-cap">' . esc_html( $title ) . '</span>' : '',
				(int) $id,
				$number,
				$taken
			);
		}

		if ( '' === $items ) {
			return '';
		}

		wp_enqueue_script( 'wbg-front' );

		return sprintf(
			'<div class="wbg-gallery" data-layout="%1$s"%5$s style="--wbg-size:%2$dpx;--wbg-gap:%3$dpx">%4$s</div>',
			esc_attr( $layout ),
			$size,
			$gap,
			$items,
			// A whole gallery is shuffled on each visit; photographs inside a
			// post stay in the order the post put them in.
			is_array( $only_ids ) ? ( '' !== $set ? ' data-set="' . esc_attr( $set ) . '"' : '' ) : ' data-order="shuffle"'
		);
	}

	/* ---------------------------------------------------------------------
	 * Editor
	 * ------------------------------------------------------------------- */

	/**
	 * Meta boxes.
	 */
	public static function meta_boxes() {
		add_meta_box( 'wbg-images', __( 'Photos', 'wb-gallery' ), array( __CLASS__, 'images_box' ), WBG_TYPE, 'normal', 'high' );
		add_meta_box( 'wbg-intro', __( 'Introduction (optional)', 'wb-gallery' ), array( __CLASS__, 'intro_box' ), WBG_TYPE, 'normal' );
		add_meta_box( 'wbg-use', __( 'Where it appears', 'wb-gallery' ), array( __CLASS__, 'use_box' ), WBG_TYPE, 'side' );
	}

	/**
	 * The photo board: add, drag to reorder, star for the home slider, remove.
	 *
	 * @param WP_Post $post Gallery.
	 */
	public static function images_box( $post ) {
		$ids = self::get_images( $post->ID );
		_prime_post_caches( $ids, false, true );
		wp_nonce_field( 'wbg_save', 'wbg_nonce' );
		?>
		<div class="wbg-toolbar">
			<button type="button" class="button button-primary wbg-add" data-where="start"><?php esc_html_e( 'Add photos', 'wb-gallery' ); ?></button>
			<button type="button" class="button wbg-add" data-where="end"><?php esc_html_e( 'Add at the end', 'wb-gallery' ); ?></button>
			<span class="wbg-toolbar-gap"></span>
			<button type="button" class="button wbg-newest"><?php esc_html_e( 'Newest uploads first', 'wb-gallery' ); ?></button>
			<button type="button" class="button wbg-reverse"><?php esc_html_e( 'Reverse order', 'wb-gallery' ); ?></button>
			<span class="wbg-count"></span>
		</div>
		<p class="wbg-help">
			<?php esc_html_e( 'Drag photos to reorder them. The first photo is the cover. The star puts a photo in the home page slider. The cross takes it out of this gallery (it stays in the Media Library).', 'wb-gallery' ); ?>
		</p>
		<input type="hidden" id="wbg-images-field" name="wbg_images" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>" />
		<ul id="wbg-thumbs">
			<?php
			foreach ( $ids as $id ) {
				$src = wp_get_attachment_image_src( $id, 'medium' );
				if ( ! $src ) {
					continue;
				}
				$fav = WBG_Favourites::is_favourite( $id );
				printf(
					'<li data-id="%1$d" data-date="%2$d"%3$s><img src="%4$s" alt="" loading="lazy" /><button type="button" class="wbg-star" aria-pressed="%5$s" aria-label="%6$s"></button><button type="button" class="wbg-remove" aria-label="%7$s">&times;</button></li>',
					(int) $id,
					(int) strtotime( (string) get_post_field( 'post_date_gmt', $id ) . ' UTC' ) * 1000,
					$fav ? ' class="is-fav"' : '',
					esc_url( $src[0] ),
					$fav ? 'true' : 'false',
					esc_attr__( 'Show in the home page slider', 'wb-gallery' ),
					esc_attr__( 'Remove from gallery', 'wb-gallery' )
				);
			}
			?>
		</ul>
		<p class="wbg-empty-note"><?php esc_html_e( 'No photos yet. Press "Add photos" to choose some from the Media Library.', 'wb-gallery' ); ?></p>
		<?php
	}

	/**
	 * Optional text shown above the gallery.
	 *
	 * @param WP_Post $post Gallery.
	 */
	public static function intro_box( $post ) {
		?>
		<textarea name="wbg_intro" class="widefat" rows="3" placeholder="<?php esc_attr_e( 'A sentence or two shown above the photos.', 'wb-gallery' ); ?>"><?php echo esc_textarea( get_post_meta( $post->ID, '_wbg_intro', true ) ); ?></textarea>
		<?php
	}

	/**
	 * Which page shows this gallery.
	 *
	 * @param WP_Post $post Gallery.
	 */
	public static function use_box( $post ) {
		$page_id = (int) get_post_meta( $post->ID, '_wbg_page_id', true );
		?>
		<p><label for="wbg-page-id"><strong><?php esc_html_e( 'Show on this page', 'wb-gallery' ); ?></strong></label></p>
		<?php
		wp_dropdown_pages(
			array(
				'name'              => 'wbg_page_id',
				'id'                => 'wbg-page-id',
				'class'             => 'widefat',
				'selected'          => $page_id,
				'show_option_none'  => __( '(not on a page)', 'wb-gallery' ),
				'option_none_value' => '0',
			)
		);
		?>
		<p class="description"><?php esc_html_e( 'That page then shows its title, the introduction and this gallery. Nothing else on the page is needed.', 'wb-gallery' ); ?></p>
		<?php if ( $page_id && 'publish' === get_post_status( $page_id ) ) : ?>
			<p><a href="<?php echo esc_url( get_permalink( $page_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the page', 'wb-gallery' ); ?></a></p>
		<?php endif; ?>
		<details class="wbg-shortcode">
			<summary><?php esc_html_e( 'Use inside a blog post', 'wb-gallery' ); ?></summary>
			<input type="text" class="widefat" readonly value="<?php echo esc_attr( '[wb_gallery id="' . (int) $post->ID . '"]' ); ?>" onclick="this.select()" />
			<p class="description"><?php esc_html_e( 'Paste this shortcode where the gallery should appear.', 'wb-gallery' ); ?></p>
		</details>
		<?php
	}

	/**
	 * Save the gallery.
	 *
	 * @param int $post_id Gallery ID.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['wbg_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wbg_nonce'] ), 'wbg_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw = isset( $_POST['wbg_images'] ) ? sanitize_text_field( wp_unslash( $_POST['wbg_images'] ) ) : '';
		$ids = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) ) );
		update_post_meta( $post_id, WBG_META_IMAGES, $ids );

		update_post_meta( $post_id, '_wbg_page_id', isset( $_POST['wbg_page_id'] ) ? absint( $_POST['wbg_page_id'] ) : 0 );
		update_post_meta( $post_id, '_wbg_intro', isset( $_POST['wbg_intro'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wbg_intro'] ) ) : '' );
	}

	/**
	 * List columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$date = isset( $columns['date'] ) ? $columns['date'] : null;
		unset( $columns['date'] );
		$columns = array_merge(
			array_slice( $columns, 0, 1, true ),
			array( 'wbg_cover' => __( 'Cover', 'wb-gallery' ) ),
			array_slice( $columns, 1, null, true )
		);
		$columns['wbg_count'] = __( 'Photos', 'wb-gallery' );
		$columns['wbg_page']  = __( 'Shown on', 'wb-gallery' );
		if ( null !== $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	/**
	 * List column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Gallery ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'wbg_count' === $column ) {
			echo (int) count( self::get_images( $post_id ) );
		} elseif ( 'wbg_cover' === $column ) {
			$ids = self::get_images( $post_id );
			if ( $ids ) {
				echo wp_get_attachment_image( $ids[0], array( 80, 80 ), false, array( 'style' => 'width:80px;height:56px;object-fit:cover;border-radius:3px;display:block' ) );
			}
		} elseif ( 'wbg_page' === $column ) {
			$url = self::page_url( $post_id );
			if ( '' !== $url ) {
				printf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html( wp_parse_url( $url, PHP_URL_PATH ) ) );
			} else {
				echo '&mdash;';
			}
		}
	}
}
