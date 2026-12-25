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
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_metadata' ), 20, 2 );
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

		// Once every photograph has been looked at (see scan()), copies are
		// matched on what the picture looks like, which is surer than the
		// camera's time stamp and also works for scans with no camera data.
		if ( get_option( 'wbt_copies_scanned' ) ) {
			$hidden = array();
			foreach ( self::sets() as $set ) {
				$keep = array_shift( $set );
				foreach ( $set as $id ) {
					$hidden[ $id ] = $keep;
				}
			}
			set_transient( self::CACHE, $hidden, 6 * HOUR_IN_SECONDS );
			return $hidden;
		}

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

	/* ---------------------------------------------------------------------
	 * Matching on the picture itself
	 * ------------------------------------------------------------------- */

	/**
	 * A 64-bit fingerprint of what a photograph looks like: shrink it to 9x8
	 * grey pixels and note, for each pixel, whether the next one is brighter.
	 * The same picture at another size or saved again gives the same
	 * fingerprint, give or take a few bits.
	 *
	 * @param int $id Attachment.
	 * @return string 16 hex characters, or '' when the file cannot be read.
	 */
	public static function fingerprint( $id ) {
		$have = get_post_meta( $id, '_wbt_dhash', true );
		if ( is_string( $have ) && 16 === strlen( $have ) ) {
			return $have;
		}
		$file = get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		$path = '';
		foreach ( array( 'medium', 'medium_large', 'large' ) as $size ) {
			if ( $file && is_array( $meta ) && ! empty( $meta['sizes'][ $size ]['file'] ) && file_exists( dirname( $file ) . '/' . $meta['sizes'][ $size ]['file'] ) ) {
				$path = dirname( $file ) . '/' . $meta['sizes'][ $size ]['file'];
				break;
			}
		}
		if ( '' === $path && $file && file_exists( $file ) ) {
			$path = $file;
		}
		$hash = '';
		if ( '' !== $path && function_exists( 'imagecreatefromstring' ) ) {
			$image = @imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore
			if ( $image ) {
				$small = imagecreatetruecolor( 9, 8 );
				imagecopyresampled( $small, $image, 0, 0, 0, 0, 9, 8, imagesx( $image ), imagesy( $image ) );
				$bits = '';
				for ( $y = 0; $y < 8; $y++ ) {
					$last = null;
					for ( $x = 0; $x < 9; $x++ ) {
						$rgb  = imagecolorat( $small, $x, $y );
						$grey = ( ( $rgb >> 16 ) & 255 ) * 299 + ( ( $rgb >> 8 ) & 255 ) * 587 + ( $rgb & 255 ) * 114;
						if ( null !== $last ) {
							$bits .= $grey > $last ? '1' : '0';
						}
						$last = $grey;
					}
				}
				foreach ( str_split( $bits, 4 ) as $nibble ) {
					$hash .= dechex( bindec( $nibble ) );
				}
			}
		}
		// "x" marks one that could not be read, so it is not tried every time.
		update_post_meta( $id, '_wbt_dhash', '' !== $hash ? $hash : 'x' );
		return $hash;
	}

	/**
	 * Fingerprint photographs that have none yet, for a few seconds at a time.
	 *
	 * @param int $seconds How long to work for.
	 * @return array done this time, left
	 */
	public static function scan( $seconds = 20 ) {
		$stop = microtime( true ) + $seconds;
		$done = 0;
		do {
			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'post_mime_type' => 'image',
					'posts_per_page' => 40,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_query'     => array( array( 'key' => '_wbt_dhash', 'compare' => 'NOT EXISTS' ) ), // phpcs:ignore
				)
			);
			foreach ( $ids as $id ) {
				self::fingerprint( (int) $id );
				$done++;
				if ( microtime( true ) > $stop ) {
					break;
				}
			}
		} while ( $ids && microtime( true ) < $stop );

		$left = (int) ( new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_wbt_dhash', 'compare' => 'NOT EXISTS' ) ) ) ) )->found_posts; // phpcs:ignore
		if ( 0 === $left ) {
			update_option( 'wbt_copies_scanned', time(), false );
			self::forget();
		}
		return array( 'fingerprinted' => $done, 'left' => $left );
	}

	/** New uploads are fingerprinted as they arrive. */
	public static function on_metadata( $meta, $id ) {
		delete_post_meta( $id, '_wbt_dhash' );
		if ( get_option( 'wbt_copies_scanned' ) && wp_attachment_is_image( $id ) ) {
			add_action( 'shutdown', function () use ( $id ) { self::fingerprint( $id ); self::forget(); } );
		}
		return $meta;
	}

	/**
	 * Where each photograph is in use: attachment id => true.
	 *
	 * @return array
	 */
	public static function in_use() {
		global $wpdb;
		$used = array();
		foreach ( get_posts( array( 'post_type' => 'wbg_gallery', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $gallery ) {
			foreach ( (array) get_post_meta( $gallery, '_wbg_images', true ) as $id ) {
				$used[ (int) $id ] = true;
			}
		}
		foreach ( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_thumbnail_id','_product_image_gallery')" ) as $value ) {
			foreach ( wp_parse_id_list( $value ) as $id ) {
				$used[ $id ] = true;
			}
		}
		foreach ( $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '" . esc_sql( defined( 'WBG_META_FAV' ) ? WBG_META_FAV : '_wbg_favourite' ) . "' AND meta_value NOT IN ('','0')" ) as $id ) {
			$used[ (int) $id ] = true;
		}
		foreach ( array( (int) get_option( 'site_icon' ), (int) get_theme_mod( 'custom_logo' ) ) as $id ) {
			if ( $id ) {
				$used[ $id ] = true;
			}
		}
		$queue = $wpdb->prefix . 'dss_queue';
		if ( class_exists( 'DSS_Queue' ) ) {
			$queue = DSS_Queue::table();
			foreach ( $wpdb->get_col( "SELECT DISTINCT attachment_id FROM {$queue} WHERE status IN ('approved','posting')" ) as $id ) { // phpcs:ignore
				$used[ (int) $id ] = true;
			}
		}
		// Anything written into a post, page or product: by id, or by address.
		$text = implode( "\n", $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_type NOT IN ('attachment','revision','nav_menu_item','wbg_gallery') AND post_status NOT IN ('trash','auto-draft') AND post_content <> ''" ) );
		if ( preg_match_all( '/\bids="([\d,\s]+)"/', $text, $found ) ) {
			foreach ( $found[1] as $list ) {
				foreach ( wp_parse_id_list( $list ) as $id ) {
					$used[ $id ] = true;
				}
			}
		}
		if ( preg_match_all( '/wp-image-(\d+)|"id":(\d+)/', $text, $found ) ) {
			foreach ( array_merge( $found[1], $found[2] ) as $id ) {
				if ( '' !== $id ) {
					$used[ (int) $id ] = true;
				}
			}
		}
		$used['__text'] = $text;
		return $used;
	}

	/**
	 * Sets of the same photograph, the best copy first in each.
	 *
	 * @return array[] lists of attachment ids
	 */
	public static function sets() {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT p.ID, p.post_title, h.meta_value AS hash, m.meta_value AS meta, a.meta_value AS alt
			 FROM {$wpdb->posts} p
			 JOIN {$wpdb->postmeta} h ON h.post_id = p.ID AND h.meta_key = '_wbt_dhash'
			 JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_metadata'
			 LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = '_wp_attachment_image_alt'
			 WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND LENGTH(h.meta_value) = 16"
		);
		$used  = self::in_use();
		$info  = array();
		$boxes = array();
		foreach ( $rows as $row ) {
			$meta = maybe_unserialize( $row->meta );
			if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
				continue;
			}
			$id    = (int) $row->ID;
			$title = (string) $row->post_title;
			$nice  = ! preg_match( '/_|^default$|wesleybrown|\bcopy\b|\d{4,}/i', $title ) && str_word_count( $title ) > 1;
			$info[ $id ] = array(
				'hash'  => hex2bin( $row->hash ),
				'shape' => (int) $meta['width'] / (int) $meta['height'],
				'score' => ( isset( $used[ $id ] ) ? 100000 : 0 ) + max( (int) $meta['width'], (int) $meta['height'] ) + ( $nice ? 400 : 0 ) + ( '' !== trim( (string) $row->alt ) ? 200 : 0 ),
			);
			// Two fingerprints at most 6 bits apart share at least one of
			// their 8 bytes exactly, so only those need comparing.
			for ( $i = 0; $i < 8; $i++ ) {
				$boxes[ $i . ':' . $info[ $id ]['hash'][ $i ] ][] = $id;
			}
		}

		static $bits = null;
		if ( null === $bits ) {
			$bits = array();
			for ( $i = 0; $i < 256; $i++ ) {
				$bits[ chr( $i ) ] = substr_count( decbin( $i ), '1' );
			}
		}
		$parent = array();
		$find   = function ( $x ) use ( &$parent ) {
			if ( ! isset( $parent[ $x ] ) ) {
				$parent[ $x ] = $x;
			}
			while ( $parent[ $x ] !== $x ) {
				$parent[ $x ] = $parent[ $parent[ $x ] ];
				$x            = $parent[ $x ];
			}
			return $x;
		};
		foreach ( $boxes as $box ) {
			$n = count( $box );
			if ( $n < 2 || $n > 400 ) {
				continue; // a byte shared by hundreds (flat sky, black frame) proves nothing
			}
			for ( $i = 0; $i < $n; $i++ ) {
				for ( $j = $i + 1; $j < $n; $j++ ) {
					$a = $box[ $i ];
					$b = $box[ $j ];
					if ( abs( $info[ $a ]['shape'] - $info[ $b ]['shape'] ) > 0.03 * $info[ $a ]['shape'] ) {
						continue;
					}
					$diff = $info[ $a ]['hash'] ^ $info[ $b ]['hash'];
					$far  = 0;
					for ( $k = 0; $k < 8; $k++ ) {
						$far += $bits[ $diff[ $k ] ];
					}
					if ( $far <= 6 ) {
						$parent[ $find( $a ) ] = $find( $b );
					}
				}
			}
		}
		$groups = array();
		foreach ( array_keys( $parent ) as $id ) {
			$groups[ $find( $id ) ][ $id ] = $info[ $id ]['score'];
		}
		$sets = array();
		foreach ( $groups as $set ) {
			if ( count( $set ) < 2 ) {
				continue;
			}
			uksort(
				$set,
				function ( $a, $b ) use ( $set ) {
					return $set[ $a ] === $set[ $b ] ? $b - $a : $set[ $b ] - $set[ $a ];
				}
			);
			$sets[] = array_keys( $set );
		}
		return $sets;
	}

	/**
	 * The repeat copies that are safe to delete: not the kept copy, and not
	 * used in a gallery, a post, a product, the favourites or an approved
	 * social post, by id or by address.
	 *
	 * @return array copies (id => kept id), kept_in_use (count of repeats left alone)
	 */
	public static function removable() {
		$used   = self::in_use();
		$text   = $used['__text'];
		$copies = array();
		$spared = 0;
		foreach ( self::sets() as $set ) {
			$keep = array_shift( $set );
			foreach ( $set as $id ) {
				$file = (string) get_post_meta( $id, '_wp_attached_file', true );
				$stem = preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', basename( $file ) );
				if ( isset( $used[ $id ] ) || ( '' !== $stem && false !== strpos( $text, '/' . $stem ) ) ) {
					$spared++;
					continue;
				}
				$copies[ $id ] = $keep;
			}
		}
		return array( 'copies' => $copies, 'kept_in_use' => $spared );
	}

	/**
	 * Delete repeat copies, a batch at a time. Before each goes, anything
	 * the kept copy lacks (alt text, a proper title, being ticked for social)
	 * is carried over, and the old address is pointed at the kept copy.
	 *
	 * @param int $limit How many to delete this time.
	 * @return array
	 */
	public static function remove( $limit = 60 ) {
		$plan    = self::removable();
		$deleted = 0;
		$freed   = 0;
		$uploads = wp_get_upload_dir();
		foreach ( array_slice( $plan['copies'], 0, $limit, true ) as $id => $keep ) {
			$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			if ( '' !== $alt && '' === trim( (string) get_post_meta( $keep, '_wp_attachment_image_alt', true ) ) ) {
				update_post_meta( $keep, '_wp_attachment_image_alt', $alt );
			}
			$mine  = get_post( $keep );
			$other = get_post( $id );
			$poor  = '/_|^default$|wesleybrown|\bcopy\b|\d{4,}/i';
			if ( $mine && $other && preg_match( $poor, $mine->post_title ) && ! preg_match( $poor, $other->post_title ) && str_word_count( $other->post_title ) > 1 ) {
				wp_update_post( array( 'ID' => $keep, 'post_title' => $other->post_title, 'post_excerpt' => '' !== $mine->post_excerpt ? $mine->post_excerpt : $other->post_excerpt ) );
			}
			$old = (string) get_post_meta( $id, '_wp_attached_file', true );
			$new = (string) get_post_meta( $keep, '_wp_attached_file', true );
			if ( '' !== $old && '' !== $new ) {
				add_post_meta( $keep, '_wbt_old_file', $old . '|' . $new );
			}
			$path = get_attached_file( $id );
			if ( $path && file_exists( $path ) ) {
				$freed += (int) filesize( $path );
				// A safety net: the full-size file is put aside first, with a
				// note of what it was, so a wrong match can be put back. The
				// folder can be emptied once the library has been checked.
				$meta   = wp_get_attachment_metadata( $id );
				$source = ( is_array( $meta ) && ! empty( $meta['original_image'] ) && file_exists( dirname( $path ) . '/' . $meta['original_image'] ) ) ? dirname( $path ) . '/' . $meta['original_image'] : $path;
				$aside  = untrailingslashit( WP_CONTENT_DIR ) . '/wbt-removed-copies';
				if ( ! is_dir( $aside ) ) {
					wp_mkdir_p( $aside );
					file_put_contents( $aside . '/.htaccess', "Require all denied\nDeny from all\n" );
					file_put_contents( $aside . '/index.php', "<?php // Silence.\n" );
				}
				if ( ! @copy( $source, $aside . '/' . $id . '-' . basename( $source ) ) ) { // phpcs:ignore
					continue; // could not be put aside, so it is left alone
				}
				file_put_contents( $aside . '/list.csv', implode( ',', array( $id, '"' . str_replace( '"', "'", get_the_title( $id ) ) . '"', $old, 'kept:' . $keep, '"' . str_replace( '"', "'", get_the_title( $keep ) ) . '"' ) ) . "\n", FILE_APPEND );
			}
			if ( wp_delete_attachment( $id, true ) ) {
				$deleted++;
			}
		}
		self::forget();
		return array( 'deleted' => $deleted, 'left_to_delete' => max( 0, count( $plan['copies'] ) - $deleted ), 'main_files_freed_mb' => round( $freed / 1048576, 1 ) );
	}
}
