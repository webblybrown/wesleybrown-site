<?php
/**
 * Media Library: a tick box per gallery on every image, so photographs can be
 * put into (or taken out of) galleries without opening each gallery.
 */

defined( 'ABSPATH' ) || exit;

class WBG_Assign {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'field' ), 11, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'save_field' ), 11, 2 );
		add_filter( 'manage_media_columns', array( __CLASS__, 'column' ) );
		add_action( 'manage_media_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_action( 'wp_ajax_wbg_toggle_gallery', array( __CLASS__, 'ajax_toggle' ) );
	}

	/**
	 * The galleries to offer: the ones on the main menu, in menu order. If the
	 * menu has none (or no menu is set yet), every gallery by name.
	 *
	 * @return array [ id => title ].
	 */
	public static function galleries() {
		static $list = null;
		if ( null !== $list ) {
			return $list;
		}
		$list = self::menu_galleries();
		if ( $list ) {
			return $list;
		}
		foreach ( get_posts(
			array(
				'post_type'      => WBG_TYPE,
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 60,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		) as $gallery ) {
			$list[ (int) $gallery->ID ] = '' !== $gallery->post_title ? $gallery->post_title : __( '(untitled gallery)', 'wb-gallery' );
		}
		return $list;
	}

	/**
	 * Galleries whose pages are on the main menu, named as the menu names them.
	 *
	 * @return array [ id => title ].
	 */
	public static function menu_galleries() {
		$list      = array();
		$locations = get_nav_menu_locations();
		if ( empty( $locations['primary'] ) ) {
			return $list;
		}
		$items = wp_get_nav_menu_items( (int) $locations['primary'] );
		if ( ! $items ) {
			return $list;
		}
		foreach ( $items as $item ) {
			if ( 'page' !== $item->object || (int) $item->object_id === (int) get_option( 'page_on_front' ) ) {
				continue; // the home page's own gallery only fed the old slider
			}
			$gallery_id = WBG_Galleries::for_page( (int) $item->object_id );
			if ( $gallery_id && ! isset( $list[ $gallery_id ] ) ) {
				$list[ $gallery_id ] = '' !== $item->title ? wp_strip_all_tags( $item->title ) : get_the_title( $gallery_id );
			}
		}
		return $list;
	}

	/**
	 * Which galleries an image is in.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int[] Gallery IDs.
	 */
	public static function galleries_of( $attachment_id ) {
		static $members = null;
		if ( null === $members ) {
			$members = array();
			foreach ( array_keys( self::galleries() ) as $gallery_id ) {
				$members[ $gallery_id ] = array_flip( WBG_Galleries::get_images( $gallery_id ) );
			}
		}
		$in = array();
		foreach ( $members as $gallery_id => $ids ) {
			if ( isset( $ids[ (int) $attachment_id ] ) ) {
				$in[] = $gallery_id;
			}
		}
		return $in;
	}

	/**
	 * Put an image into a gallery, or take it out. New arrivals go to the
	 * start; the rest of the gallery keeps its order.
	 *
	 * @param int  $gallery_id    Gallery ID.
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $on            In or out.
	 */
	public static function set( $gallery_id, $attachment_id, $on ) {
		$attachment_id = (int) $attachment_id;
		$ids           = WBG_Galleries::get_images( $gallery_id );
		$has           = in_array( $attachment_id, $ids, true );
		if ( $on && ! $has ) {
			array_unshift( $ids, $attachment_id );
		} elseif ( ! $on && $has ) {
			$ids = array_values( array_diff( $ids, array( $attachment_id ) ) );
		} else {
			return;
		}
		update_post_meta( $gallery_id, WBG_META_IMAGES, $ids );
	}

	/**
	 * Tick boxes in the attachment details panel (grid pop-up and edit screen).
	 *
	 * @param array   $fields Fields.
	 * @param WP_Post $post   Attachment.
	 * @return array
	 */
	public static function field( $fields, $post ) {
		$galleries = self::galleries();
		if ( empty( $galleries ) || ! wp_attachment_is_image( $post->ID ) ) {
			return $fields;
		}
		$in   = self::galleries_of( $post->ID );
		$html = '<span class="wbg-assign">';
		foreach ( $galleries as $gallery_id => $title ) {
			$name  = 'attachments[' . (int) $post->ID . '][wbg_gallery_' . (int) $gallery_id . ']';
			$html .= sprintf(
				'<input type="hidden" name="%1$s" value="0" /><label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>',
				esc_attr( $name ),
				checked( in_array( $gallery_id, $in, true ), true, false ),
				esc_html( $title )
			);
		}
		$html .= '</span>';

		$fields['wbg_galleries'] = array(
			'label' => __( 'Galleries', 'wb-gallery' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => __( 'Tick a gallery to put this photograph at the start of it.', 'wb-gallery' ),
		);
		return $fields;
	}

	/**
	 * Save the tick boxes.
	 *
	 * @param array $post       Post data.
	 * @param array $attachment Submitted fields.
	 * @return array
	 */
	public static function save_field( $post, $attachment ) {
		if ( empty( $post['ID'] ) ) {
			return $post;
		}
		foreach ( array_keys( self::galleries() ) as $gallery_id ) {
			$key = 'wbg_gallery_' . $gallery_id;
			if ( isset( $attachment[ $key ] ) && current_user_can( 'edit_post', $gallery_id ) ) {
				self::set( $gallery_id, (int) $post['ID'], '1' === (string) $attachment[ $key ] );
			}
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
		if ( self::galleries() ) {
			$columns['wbg_galleries'] = __( 'Galleries', 'wb-gallery' );
		}
		return $columns;
	}

	/**
	 * Column content: a live tick box per gallery.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Attachment ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'wbg_galleries' !== $column || ! wp_attachment_is_image( $post_id ) ) {
			return;
		}
		$in = self::galleries_of( $post_id );
		echo '<span class="wbg-assign">';
		foreach ( self::galleries() as $gallery_id => $title ) {
			printf(
				'<label><input type="checkbox" class="wbg-gallery-toggle" data-id="%1$d" data-gallery="%2$d" %3$s /> %4$s</label>',
				(int) $post_id,
				(int) $gallery_id,
				checked( in_array( $gallery_id, $in, true ), true, false ),
				esc_html( $title )
			);
		}
		echo '</span>';
	}

	/**
	 * AJAX: a tick box in the list view.
	 */
	public static function ajax_toggle() {
		check_ajax_referer( 'wbg_admin', 'nonce' );
		$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$gallery = isset( $_POST['gallery'] ) ? absint( $_POST['gallery'] ) : 0;
		if ( ! $id || ! $gallery || WBG_TYPE !== get_post_type( $gallery ) || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'edit_post', $gallery ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change that.', 'wb-gallery' ) ), 403 );
		}
		self::set( $gallery, $id, isset( $_POST['on'] ) && '1' === (string) $_POST['on'] );
		wp_send_json_success( array( 'count' => count( WBG_Galleries::get_images( $gallery ) ) ) );
	}
}
