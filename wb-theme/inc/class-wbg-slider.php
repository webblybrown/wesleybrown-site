<?php
/**
 * The home page slider: [wb_slider], built from favourite images.
 */

defined( 'ABSPATH' ) || exit;

class WBG_Slider {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'wb_slider', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * For each image, the gallery page it belongs to: id => [url, title].
	 *
	 * @return array
	 */
	public static function gallery_links() {
		$map       = array();
		$galleries = get_posts(
			array(
				'post_type'      => WBG_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $galleries as $gallery ) {
			$url = WBG_Galleries::page_url( $gallery->ID );
			if ( '' === $url || ( get_option( 'page_on_front' ) && (int) get_post_meta( $gallery->ID, '_wbg_page_id', true ) === (int) get_option( 'page_on_front' ) ) ) {
				continue;
			}
			foreach ( WBG_Galleries::get_images( $gallery->ID ) as $id ) {
				if ( ! isset( $map[ $id ] ) ) {
					$map[ $id ] = array( $url, $gallery->post_title );
				}
			}
		}
		return $map;
	}

	/**
	 * [wb_slider] (optional: count="8" seconds="6" height="100" order="random|newest")
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$settings = wbg_get_settings();
		$atts     = shortcode_atts(
			array(
				'count'   => $settings['slider_count'],
				'seconds' => $settings['slider_seconds'],
				'height'  => $settings['slider_height'],
				'order'   => $settings['slider_order'],
			),
			$atts,
			'wb_slider'
		);

		$count   = max( 1, min( 30, (int) $atts['count'] ) );
		$seconds = max( 2, min( 30, (int) $atts['seconds'] ) );
		$height  = max( 30, min( 100, (int) $atts['height'] ) );

		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => $count,
				'fields'         => 'ids',
				'meta_key'       => WBG_META_FAV,
				'meta_value'     => '1',
				'orderby'        => 'newest' === $atts['order'] ? 'date' : 'rand',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		if ( empty( $ids ) ) {
			// No favourites starred yet: show each gallery's cover instead.
			foreach ( get_posts(
				array(
					'post_type'      => WBG_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => $count,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			) as $gallery_id ) {
				$cover = WBG_Galleries::get_images( $gallery_id );
				if ( $cover ) {
					$ids[] = $cover[0];
				}
			}
		}

		if ( empty( $ids ) ) {
			if ( current_user_can( 'upload_files' ) ) {
				return '<div class="wbg-slider-empty">' . esc_html__( 'Home slider: no favourites yet. Open the Media Library, click an image and tick "Favourite (show in the home page slider)". Only you can see this message.', 'wb-gallery' ) . '</div>';
			}
			return '';
		}

		$links  = self::gallery_links();
		$slides = '';

		foreach ( array_values( $ids ) as $index => $id ) {
			$src = wp_get_attachment_image_url( $id, 'full' );
			if ( ! $src ) {
				continue;
			}
			$srcset = (string) wp_get_attachment_image_srcset( $id, 'full' );
			$alt    = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			$title  = $settings['slider_titles'] ? wbg_nice_title( $id ) : '';
			if ( '' === $alt ) {
				$alt = wbg_nice_title( $id );
			}

			if ( '' === $slides ) {
				// First slide loads straight away; the rest load just before they are shown.
				$image = sprintf(
					'<img class="wbg-slide-img" src="%1$s"%2$s sizes="100vw" alt="%3$s" fetchpriority="high" decoding="async" />',
					esc_url( $src ),
					'' !== $srcset ? ' srcset="' . esc_attr( $srcset ) . '"' : '',
					esc_attr( $alt )
				);
			} else {
				$image = sprintf(
					'<img class="wbg-slide-img" data-src="%1$s"%2$s sizes="100vw" alt="%3$s" decoding="async" />',
					esc_url( $src ),
					'' !== $srcset ? ' data-srcset="' . esc_attr( $srcset ) . '"' : '',
					esc_attr( $alt )
				);
			}

			$caption = '';
			if ( '' !== $title ) {
				$caption .= '<p class="wbg-slide-title">' . esc_html( $title ) . '</p>';
			}
			if ( isset( $links[ $id ] ) ) {
				$caption .= sprintf(
					'<a class="wbg-slide-link" href="%1$s">%2$s</a>',
					esc_url( $links[ $id ][0] ),
					/* translators: %s: gallery name */
					esc_html( sprintf( __( 'See %s', 'wb-gallery' ), $links[ $id ][1] ) )
				);
			}

			$slides .= sprintf(
				'<div class="wbg-slide%1$s">%2$s%3$s</div>',
				'' === $slides ? ' is-active' : '',
				$image,
				'' !== $caption ? '<div class="wbg-slide-caption">' . $caption . '</div>' : ''
			);
		}

		if ( '' === $slides ) {
			return '';
		}

		wp_enqueue_script( 'wbg-front' );

		return sprintf(
			'<div class="wbg-slider" data-seconds="%1$d" style="--wbg-vh:%2$d;--wbg-secs:%1$ds" tabindex="0" aria-roledescription="carousel" aria-label="%3$s">%4$s<button type="button" class="wbg-nav wbg-prev" aria-label="%5$s"></button><button type="button" class="wbg-nav wbg-next" aria-label="%6$s"></button><div class="wbg-dots"></div></div>',
			$seconds,
			$height,
			esc_attr__( 'Featured photographs', 'wb-gallery' ),
			$slides,
			esc_attr__( 'Previous photograph', 'wb-gallery' ),
			esc_attr__( 'Next photograph', 'wb-gallery' )
		);
	}
}
