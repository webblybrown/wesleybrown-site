<?php
/**
 * Media library: the "Use on social sharing" tick box.
 *
 * Envira Gallery images are ordinary media library attachments, so the same
 * tick box covers them.
 */

defined( 'ABSPATH' ) || exit;

class DSS_Media {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'field' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'save_field' ), 10, 2 );
		add_filter( 'manage_media_columns', array( __CLASS__, 'column' ) );
		add_action( 'manage_media_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_dropdown' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'on_delete' ) );
		add_action( 'wp_ajax_dss_toggle_media', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'admin_post_dss_flag_good', array( __CLASS__, 'handle_flag_good' ) );
		add_action( 'attachment_updated', array( __CLASS__, 'on_title_saved' ), 20, 1 );
		add_action( 'admin_init', array( __CLASS__, 'flag_good_once' ) );
	}

	/**
	 * Is this a photograph worth proposing for a post: a JPEG at full size
	 * (1,600 pixels or more on its long edge) with a proper title, not a file
	 * name or a placeholder?
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function is_good( $id ) {
		if ( 'image/jpeg' !== get_post_mime_type( $id ) ) {
			return false;
		}
		$meta = wp_get_attachment_metadata( $id );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || max( (int) $meta['width'], (int) $meta['height'] ) < 1600 ) {
			return false;
		}
		$title = trim( wp_specialchars_decode( (string) get_the_title( $id ), ENT_QUOTES ) );
		if ( '' === $title || str_word_count( preg_replace( '/[^a-z ]/i', ' ', $title ) ) < 2 ) {
			return false;
		}
		if ( preg_match( '/_|^(default|untitled)$|wesleybrown|watermark|\.co\.uk|\b(copy|hdr|stack|edit)\b|^(img|dsc|dscf|dscn|pxl|cnv|wes|wb)[\s_-]?\d/i', $title ) ) {
			return false;
		}
		// A film stock and camera ("Kodak T-Max 400 / Nikon F100") says what it
		// was shot on, not where: there is nothing to write a post about.
		if ( preg_match( '/\b(kodak|ilford|agfa|agfaphoto|fuji|fujifilm|portra|ektar|cinestill|lomography|t-max|tri-x|hp5|delta)\b/i', $title ) && preg_match( '/\b(nikon|pentax|canon|olympus|leica|minolta|f100|poundland|iso)\b|\d{3,4}/i', $title ) ) {
			return false;
		}
		// A long run of digits is a camera's numbering; a year is fine.
		if ( preg_match( '/\d{5,}/', $title ) || ( preg_match( '/\d{4}/', $title ) && ! preg_match( '/\b(19|20)\d{2}\b/', $title ) && ! preg_match( '/\b(1600|3200|6400)\b/', $title ) ) ) {
			return false;
		}
		if ( DSS_AI::title_is_filename( $id ) ) {
			return false;
		}
		/**
		 * Lets the theme rule a photograph out, for example a repeat copy of
		 * one that is already offered.
		 */
		return (bool) apply_filters( 'dss_photo_is_good', true, $id );
	}

	/**
	 * Photographs that belong to a gallery whose page is not public (a
	 * private or draft page). These are never ticked automatically.
	 *
	 * @return array id => true
	 */
	private static function private_ids() {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'wbg_gallery', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $gallery ) {
			$page = (int) get_post_meta( $gallery, '_wbg_page_id', true );
			if ( $page && 'publish' !== get_post_status( $page ) ) {
				foreach ( (array) get_post_meta( $gallery, '_wbg_images', true ) as $id ) {
					$out[ (int) $id ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Tick every full-size, well-named photograph that has not been decided
	 * on before. Ticking only makes a photograph available to be proposed:
	 * nothing is posted until its post has been approved.
	 *
	 * @return int How many were newly ticked.
	 */
	public static function flag_good() {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/jpeg',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array( 'key' => '_dss_auto_done', 'compare' => 'NOT EXISTS' ),
				),
			)
		);
		$private = self::private_ids();
		$count   = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( isset( $private[ $id ] ) || ! self::is_good( $id ) ) {
				continue;
			}
			update_post_meta( $id, '_dss_auto_done', 1 );
			if ( ! self::is_shared( $id ) ) {
				update_post_meta( $id, DSS_META_SHARE, '1' );
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Untick photographs that are a repeat copy of another one, so the same
	 * photograph is not proposed twice. One with an approved post is left
	 * alone; unapproved proposals for the copy are removed.
	 *
	 * @return int How many were unticked.
	 */
	public static function untick_copies() {
		global $wpdb;
		$count = 0;
		foreach ( DSS_Queue::shareable_ids() as $id ) {
			if ( apply_filters( 'dss_photo_is_good', true, $id ) ) {
				continue;
			}
			$table = DSS_Queue::table();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE attachment_id = %d AND status IN ('approved','posting')", $id ) ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE attachment_id = %d AND status = 'draft'", $id ) );
			delete_post_meta( $id, DSS_META_SHARE );
			$count++;
		}
		return $count;
	}

	/** Once, when this version arrives. */
	public static function flag_good_once() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! get_option( 'dss_flag_good_done' ) ) {
			update_option( 'dss_flag_good_done', time(), false );
			update_option( 'dss_flag_good_last', self::flag_good(), false );
		}
		if ( ! get_option( 'dss_untick_copies_done' ) && has_filter( 'dss_photo_is_good' ) ) {
			update_option( 'dss_untick_copies_done', time(), false );
			self::untick_copies();
			// The kept copy of each takes its place.
			update_option( 'dss_flag_good_last', (int) get_option( 'dss_flag_good_last', 0 ) + self::flag_good(), false );
		}
	}

	/** The button on the settings page. */
	public static function handle_flag_good() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'daily-social-share' ) );
		}
		check_admin_referer( 'dss_flag_good' );
		update_option( 'dss_flag_good_last', self::flag_good(), false );
		wp_safe_redirect( admin_url( 'admin.php?page=dss-settings&dss_flagged=1' ) );
		exit;
	}

	/**
	 * A photograph given a proper title later (in Quick Post or Quick Rename)
	 * is ticked then, once.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function on_title_saved( $id ) {
		if ( get_post_meta( $id, '_dss_auto_done', true ) || ! wp_attachment_is_image( $id ) || ! self::is_good( $id ) ) {
			return;
		}
		$private = self::private_ids();
		if ( isset( $private[ (int) $id ] ) ) {
			return;
		}
		update_post_meta( $id, '_dss_auto_done', 1 );
		if ( ! self::is_shared( $id ) ) {
			update_post_meta( $id, DSS_META_SHARE, '1' );
		}
	}

	/**
	 * How many photographs are ticked, and how many could be.
	 *
	 * @return int[] ticked, all JPEGs
	 */
	public static function counts() {
		global $wpdb;
		$ticked = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = '1'", DSS_META_SHARE ) );
		$all    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type = 'image/jpeg'" );
		return array( $ticked, $all );
	}

	/**
	 * Is this image ticked for sharing?
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function is_shared( $attachment_id ) {
		return '1' === (string) get_post_meta( $attachment_id, DSS_META_SHARE, true );
	}

	/**
	 * Tick / untick an image.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $on            Share it?
	 */
	public static function set_flag( $attachment_id, $on ) {
		$attachment_id = (int) $attachment_id;
		if ( $on && wp_attachment_is_image( $attachment_id ) ) {
			update_post_meta( $attachment_id, DSS_META_SHARE, '1' );
			return;
		}
		// Unticked by hand: the automatic ticking leaves it alone from now on.
		update_post_meta( $attachment_id, '_dss_auto_done', 1 );
		if ( self::is_shared( $attachment_id ) ) {
			delete_post_meta( $attachment_id, DSS_META_SHARE );
			DSS_Queue::remove_pending_for_attachment( $attachment_id );
		}
	}

	/**
	 * Tick box in the attachment details panel (grid pop-up and edit screen).
	 *
	 * @param array   $fields Fields.
	 * @param WP_Post $post   Attachment.
	 * @return array
	 */
	public static function field( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}

		$name = 'attachments[' . (int) $post->ID . '][dss_share]';

		$fields['dss_share'] = array(
			'label' => __( 'Social sharing', 'daily-social-share' ),
			'input' => 'html',
			'html'  => sprintf(
				'<input type="hidden" name="%1$s" value="0" /><label for="attachments-%2$d-dss_share"><input type="checkbox" id="attachments-%2$d-dss_share" name="%1$s" value="1" %3$s /> %4$s</label>',
				esc_attr( $name ),
				(int) $post->ID,
				checked( self::is_shared( $post->ID ), true, false ),
				esc_html__( 'Use on social sharing', 'daily-social-share' )
			),
			'helps' => __( 'Adds this image to the daily Facebook / Instagram rotation. The image title is used for the post.', 'daily-social-share' ),
		);

		return $fields;
	}

	/**
	 * Save the tick box.
	 *
	 * @param array $post       Post data.
	 * @param array $attachment Submitted fields.
	 * @return array
	 */
	public static function save_field( $post, $attachment ) {
		if ( isset( $attachment['dss_share'] ) && ! empty( $post['ID'] ) ) {
			self::set_flag( (int) $post['ID'], '1' === (string) $attachment['dss_share'] );
		}
		return $post;
	}

	/**
	 * Column in the media list view.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function column( $columns ) {
		$columns['dss_share'] = __( 'Social', 'daily-social-share' );
		return $columns;
	}

	/**
	 * Column content: a live tick box.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Attachment ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'dss_share' !== $column || ! wp_attachment_is_image( $post_id ) ) {
			return;
		}
		printf(
			'<label><input type="checkbox" class="dss-media-toggle" data-id="%1$d" %2$s /><span class="screen-reader-text">%3$s</span></label>',
			(int) $post_id,
			checked( self::is_shared( $post_id ), true, false ),
			esc_html__( 'Use on social sharing', 'daily-social-share' )
		);
	}

	/**
	 * AJAX: tick box in the list view.
	 */
	public static function ajax_toggle() {
		check_ajax_referer( 'dss_admin', 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change that image.', 'daily-social-share' ) ), 403 );
		}
		self::set_flag( $id, ! empty( $_POST['on'] ) && '1' === (string) $_POST['on'] );
		wp_send_json_success( array( 'on' => self::is_shared( $id ) ) );
	}

	/**
	 * Bulk actions in the media list view.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions['dss_add']    = __( 'Use on social sharing', 'daily-social-share' );
		$actions['dss_remove'] = __( 'Remove from social sharing', 'daily-social-share' );
		return $actions;
	}

	/**
	 * Run a bulk action.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $ids      Attachment IDs.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'dss_add', 'dss_remove' ), true ) ) {
			return $redirect;
		}
		$count = 0;
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( current_user_can( 'edit_post', $id ) && wp_attachment_is_image( $id ) ) {
				self::set_flag( $id, 'dss_add' === $action );
				$count++;
			}
		}
		return add_query_arg( 'dss_bulk', $count, $redirect );
	}

	/**
	 * Confirmation after a bulk action.
	 */
	public static function bulk_notice() {
		if ( ! isset( $_GET['dss_bulk'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of images */
					_n( 'Social sharing updated for %d image.', 'Social sharing updated for %d images.', absint( $_GET['dss_bulk'] ), 'daily-social-share' ), // phpcs:ignore WordPress.Security.NonceVerification
					absint( $_GET['dss_bulk'] ) // phpcs:ignore WordPress.Security.NonceVerification
				)
			)
		);
	}

	/**
	 * "Social sharing only" filter above the media list.
	 *
	 * @param string $post_type Post type.
	 */
	public static function filter_dropdown( $post_type = '' ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'attachment' !== $post_type && ( ! $screen || 'upload' !== $screen->id ) ) {
			return;
		}
		$current = isset( $_GET['dss_filter'] ) ? sanitize_key( $_GET['dss_filter'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<select name="dss_filter">';
		printf( '<option value="">%s</option>', esc_html__( 'Social sharing: all', 'daily-social-share' ) );
		printf( '<option value="1" %s>%s</option>', selected( $current, '1', false ), esc_html__( 'Social sharing: ticked only', 'daily-social-share' ) );
		echo '</select>';
	}

	/**
	 * Apply the list filter.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function filter_query( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'upload.php' !== $pagenow || ! $query->is_main_query() ) {
			return;
		}
		if ( isset( $_GET['dss_filter'] ) && '1' === $_GET['dss_filter'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$query->set( 'meta_key', DSS_META_SHARE );
			$query->set( 'meta_value', '1' );
		}
	}

	/**
	 * Deleted image: take its unsent posts off the schedule.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function on_delete( $attachment_id ) {
		DSS_Queue::remove_pending_for_attachment( (int) $attachment_id );
	}
}
