<?php
/**
 * Media library: the "Favourite (home page slider)" tick box.
 */

defined( 'ABSPATH' ) || exit;

class WBG_Favourites {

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
		add_action( 'wp_ajax_wbg_toggle_favourite', array( __CLASS__, 'ajax_toggle' ) );
	}

	/**
	 * Is this image a favourite?
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function is_favourite( $id ) {
		return '1' === (string) get_post_meta( $id, WBG_META_FAV, true );
	}

	/**
	 * Mark / unmark.
	 *
	 * @param int  $id Attachment ID.
	 * @param bool $on Favourite?
	 */
	public static function set( $id, $on ) {
		if ( $on && wp_attachment_is_image( $id ) ) {
			update_post_meta( $id, WBG_META_FAV, '1' );
		} else {
			delete_post_meta( $id, WBG_META_FAV );
		}
	}

	/**
	 * Tick box in the attachment details panel.
	 *
	 * @param array   $fields Fields.
	 * @param WP_Post $post   Attachment.
	 * @return array
	 */
	public static function field( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}
		$name = 'attachments[' . (int) $post->ID . '][wbg_favourite]';

		$fields['wbg_favourite'] = array(
			'label' => __( 'Home slider', 'wb-gallery' ),
			'input' => 'html',
			'html'  => sprintf(
				'<input type="hidden" name="%1$s" value="0" /><label for="attachments-%2$d-wbg_favourite"><input type="checkbox" id="attachments-%2$d-wbg_favourite" name="%1$s" value="1" %3$s /> %4$s</label>',
				esc_attr( $name ),
				(int) $post->ID,
				checked( self::is_favourite( $post->ID ), true, false ),
				esc_html__( 'Favourite (show in the home page slider)', 'wb-gallery' )
			),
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
		if ( isset( $attachment['wbg_favourite'] ) && ! empty( $post['ID'] ) ) {
			self::set( (int) $post['ID'], '1' === (string) $attachment['wbg_favourite'] );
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
		$columns['wbg_favourite'] = __( 'Slider', 'wb-gallery' );
		return $columns;
	}

	/**
	 * Column content: a live star toggle.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Attachment ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'wbg_favourite' !== $column || ! wp_attachment_is_image( $post_id ) ) {
			return;
		}
		printf(
			'<label><input type="checkbox" class="wbg-fav-toggle" data-id="%1$d" %2$s /><span class="screen-reader-text">%3$s</span></label>',
			(int) $post_id,
			checked( self::is_favourite( $post_id ), true, false ),
			esc_html__( 'Favourite for the home page slider', 'wb-gallery' )
		);
	}

	/**
	 * AJAX toggle from the list view.
	 */
	public static function ajax_toggle() {
		check_ajax_referer( 'wbg_admin', 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change that image.', 'wb-gallery' ) ), 403 );
		}
		self::set( $id, isset( $_POST['on'] ) && '1' === (string) $_POST['on'] );
		wp_send_json_success( array( 'on' => self::is_favourite( $id ) ) );
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions['wbg_fav_add']    = __( 'Add to home slider favourites', 'wb-gallery' );
		$actions['wbg_fav_remove'] = __( 'Remove from home slider favourites', 'wb-gallery' );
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
		if ( ! in_array( $action, array( 'wbg_fav_add', 'wbg_fav_remove' ), true ) ) {
			return $redirect;
		}
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( current_user_can( 'edit_post', $id ) ) {
				self::set( $id, 'wbg_fav_add' === $action );
			}
		}
		return $redirect;
	}

	/**
	 * "Favourites only" filter above the media list.
	 *
	 * @param string $post_type Post type.
	 */
	public static function filter_dropdown( $post_type = '' ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'attachment' !== $post_type && ( ! $screen || 'upload' !== $screen->id ) ) {
			return;
		}
		$current = isset( $_GET['wbg_filter'] ) ? sanitize_key( $_GET['wbg_filter'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<select name="wbg_filter">';
		printf( '<option value="">%s</option>', esc_html__( 'Home slider: all', 'wb-gallery' ) );
		printf( '<option value="1" %s>%s</option>', selected( $current, '1', false ), esc_html__( 'Home slider: favourites only', 'wb-gallery' ) );
		echo '</select>';
	}

	/**
	 * Apply the filter.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function filter_query( $query ) {
		global $pagenow;
		if ( ! is_admin() || 'upload.php' !== $pagenow || ! $query->is_main_query() ) {
			return;
		}
		if ( isset( $_GET['wbg_filter'] ) && '1' === $_GET['wbg_filter'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$query->set( 'meta_key', WBG_META_FAV );
			$query->set( 'meta_value', '1' );
		}
	}
}
