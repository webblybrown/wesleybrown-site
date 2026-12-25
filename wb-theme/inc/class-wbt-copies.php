<?php
/**
 * One of each photograph in the Media Library.
 *
 * Over the years the same photograph has been uploaded several times, at
 * different sizes and under different names. The library shows the best copy
 * of each and tucks the rest away, without deleting anything. "Show every
 * copy" brings them back.
 */

defined( 'ABSPATH' ) || exit;

class WBT_Copies {

	const CACHE = 'wbt_copies_v1';

	public static function init() {
		add_action( 'pre_get_posts', array( __CLASS__, 'list_view' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'grid_view' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'switch_link' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'remember' ) );
		foreach ( array( 'add_attachment', 'delete_attachment', 'save_post_wbg_gallery' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget' ) );
		}
		add_filter( 'dss_photo_is_good', array( __CLASS__, 'not_a_copy' ), 10, 2 );
	}

	public static function forget() {
		delete_transient( self::CACHE );
	}

	/**
	 * The copies to tuck away: attachment id => the id of the copy kept.
	 *
	 * Two items are the same photograph when the camera recorded the same
	 * moment, on the same camera, with the same settings and the same shape.
	 * Of each set, the one kept is the one in use on the site, then the
	 * largest, then the one with a proper title.
	 *
	 * @return array
	 */
	public static function hidden() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;

		$used = array();
		foreach ( get_posts( array( 'post_type' => 'wbg_gallery', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $gallery ) {
			foreach ( (array) get_post_meta( $gallery, '_wbg_images', true ) as $id ) {
				$used[ (int) $id ] = 1 + ( isset( $used[ (int) $id ] ) ? $used[ (int) $id ] : 0 );
			}
		}
		foreach ( $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_type IN ('post','page') AND post_status = 'publish' AND post_content LIKE '%[wb_gallery%'" ) as $content ) {
			if ( preg_match_all( '/\[wb_gallery\b[^\]]*\bids="([\d,\s]+)"/', $content, $found ) ) {
				foreach ( $found[1] as $list ) {
					foreach ( wp_parse_id_list( $list ) as $id ) {
						$used[ $id ] = 1 + ( isset( $used[ $id ] ) ? $used[ $id ] : 0 );
					}
				}
			}
		}

		$rows = $wpdb->get_results(
			"SELECT p.ID, p.post_title, m.meta_value AS meta, a.meta_value AS alt
			 FROM {$wpdb->posts} p
			 JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_metadata'
			 LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = '_wp_attachment_image_alt'
			 WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'"
		);
		$sets = array();
		foreach ( $rows as $row ) {
			$meta = maybe_unserialize( $row->meta );
			if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || empty( $meta['image_meta']['created_timestamp'] ) ) {
				continue; // no camera time stamp: nothing reliable to match on
			}
			$exif = $meta['image_meta'];
			$key  = implode(
				'|',
				array(
					(int) $exif['created_timestamp'],
					isset( $exif['camera'] ) ? $exif['camera'] : '',
					isset( $exif['shutter_speed'] ) ? $exif['shutter_speed'] : '',
					isset( $exif['aperture'] ) ? $exif['aperture'] : '',
					isset( $exif['iso'] ) ? $exif['iso'] : '',
					isset( $exif['focal_length'] ) ? $exif['focal_length'] : '',
					round( (int) $meta['width'] / (int) $meta['height'], 1 ),
				)
			);
			$title = (string) $row->post_title;
			$nice  = ! preg_match( '/_|^default$|wesleybrown|\bcopy\b|\d{4,}/i', $title ) && str_word_count( $title ) > 1;
			$score = ( isset( $used[ (int) $row->ID ] ) ? 100000 + 1000 * $used[ (int) $row->ID ] : 0 )
				+ max( (int) $meta['width'], (int) $meta['height'] )
				+ ( $nice ? 400 : 0 )
				+ ( '' !== trim( (string) $row->alt ) ? 200 : 0 );
			$sets[ $key ][ (int) $row->ID ] = $score;
		}

		$hidden = array();
		foreach ( $sets as $set ) {
			if ( count( $set ) < 2 ) {
				continue;
			}
			// Highest score first; the newest upload wins a tie.
			uksort(
				$set,
				function ( $a, $b ) use ( $set ) {
					return $set[ $a ] === $set[ $b ] ? $b - $a : $set[ $b ] - $set[ $a ];
				}
			);
			$ids  = array_keys( $set );
			$keep = array_shift( $ids );
			foreach ( $ids as $id ) {
				$hidden[ $id ] = $keep;
			}
		}
		set_transient( self::CACHE, $hidden, 6 * HOUR_IN_SECONDS );
		return $hidden;
	}

	/** Has this person asked to see every copy? */
	private static function showing_all() {
		return '1' === get_user_meta( get_current_user_id(), 'wbt_show_copies', true );
	}

	/** The "Show every copy" / "One of each" link. */
	public static function remember() {
		if ( ! isset( $_GET['wbt_copies'] ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		check_admin_referer( 'wbt_copies' );
		update_user_meta( get_current_user_id(), 'wbt_show_copies', 'all' === $_GET['wbt_copies'] ? '1' : '0' );
		wp_safe_redirect( remove_query_arg( array( 'wbt_copies', '_wpnonce' ) ) );
		exit;
	}

	private static function link( $show ) {
		return wp_nonce_url( add_query_arg( 'wbt_copies', $show ? 'all' : 'one', admin_url( 'upload.php' ) ), 'wbt_copies' );
	}

	/** The list view of the Media Library. */
	public static function list_view( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'upload.php' !== $pagenow || ! $query->is_main_query() || self::showing_all() || $query->get( 'post__in' ) ) {
			return;
		}
		$hidden = array_keys( self::hidden() );
		if ( $hidden ) {
			$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), $hidden ) );
		}
	}

	/** The grid view, and every "choose an image" window. */
	public static function grid_view( $args ) {
		if ( self::showing_all() || ! empty( $args['post__in'] ) ) {
			return $args;
		}
		$hidden = array_keys( self::hidden() );
		if ( $hidden ) {
			$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $hidden );
		}
		return $args;
	}

	public static function switch_link() {
		$screen = get_current_screen();
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}
		printf(
			'<a class="button" style="margin-right:6px" href="%s">%s</a>',
			esc_url( self::link( ! self::showing_all() ) ),
			esc_html( self::showing_all() ? __( 'One of each photograph', 'wb-gallery' ) : __( 'Show every copy', 'wb-gallery' ) )
		);
	}

	public static function notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}
		$count = count( self::hidden() );
		if ( ! $count ) {
			return;
		}
		if ( self::showing_all() ) {
			$text = sprintf( /* translators: %s: number */ __( 'Showing every copy, including %s that are repeats of another photograph.', 'wb-gallery' ), number_format_i18n( $count ) );
			$link = __( 'Show one of each', 'wb-gallery' );
		} else {
			$text = sprintf( /* translators: %s: number */ __( 'Showing one of each photograph. %s repeat copies (the same photograph uploaded again, often smaller) are tucked away, not deleted.', 'wb-gallery' ), number_format_i18n( $count ) );
			$link = __( 'Show every copy', 'wb-gallery' );
		}
		printf( '<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>', esc_html( $text ), esc_url( self::link( ! self::showing_all() ) ), esc_html( $link ) );
	}

	/** A repeat copy is not offered for social sharing: the kept one is. */
	public static function not_a_copy( $good, $id ) {
		return $good && ! isset( self::hidden()[ (int) $id ] );
	}
}
