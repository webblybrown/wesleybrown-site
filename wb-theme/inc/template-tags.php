<?php
/**
 * Pieces of markup shared between templates.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Published galleries that are shown on a page, in menu order.
 *
 * @return array [ [ id, title, url, cover attachment ID, count ] ]
 */
function wbt_galleries() {
	static $list = null;
	if ( null !== $list ) {
		return $list;
	}
	$list = array();
	if ( ! class_exists( 'WBG_Galleries' ) ) {
		return $list;
	}
	$galleries = get_posts(
		array(
			'post_type'      => WBG_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 30,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'ID'         => 'ASC',
			),
			'no_found_rows'  => true,
		)
	);
	$front = (int) get_option( 'page_on_front' );
	foreach ( $galleries as $gallery ) {
		$url = WBG_Galleries::page_url( $gallery->ID );
		$ids = WBG_Galleries::get_images( $gallery->ID );
		if ( '' === $url || empty( $ids ) ) {
			continue;
		}
		// A gallery attached to the home page only ever fed the old home page
		// slider: it is not one of the galleries to show.
		if ( $front && (int) get_post_meta( $gallery->ID, '_wbg_page_id', true ) === $front ) {
			continue;
		}
		$list[] = array(
			'id'    => (int) $gallery->ID,
			'title' => $gallery->post_title,
			'url'   => $url,
			'cover' => (int) $ids[0],
			'count' => count( $ids ),
		);
	}
	return $list;
}

/**
 * Gallery tiles: the first is large, the rest fill in around it.
 *
 * @param int $exclude Gallery ID to leave out (the one being viewed).
 * @return string
 */
function wbt_gallery_tiles( $exclude = 0 ) {
	$tiles = '';
	foreach ( wbt_galleries() as $gallery ) {
		if ( $exclude === $gallery['id'] ) {
			continue;
		}
		$image = wp_get_attachment_image(
			$gallery['cover'],
			'large',
			false,
			array(
				'loading' => 'lazy',
				'sizes'   => '(max-width: 700px) 100vw, 50vw',
				'alt'     => '',
			)
		);
		if ( '' === $image ) {
			continue;
		}
		$tiles .= sprintf(
			'<a class="wbt-tile" href="%1$s">%2$s<span class="wbt-tile-text"><span class="wbt-tile-name">%3$s</span><span class="wbt-tile-count">%4$s</span></span></a>',
			esc_url( $gallery['url'] ),
			$image,
			esc_html( $gallery['title'] ),
			/* translators: %s: number of photographs */
			esc_html( sprintf( _n( '%s photograph', '%s photographs', $gallery['count'], 'wb-gallery' ), number_format_i18n( $gallery['count'] ) ) )
		);
	}
	return '' !== $tiles ? '<div class="wbt-mosaic' . ( $exclude ? ' is-even' : '' ) . '">' . $tiles . '</div>' : '';
}

/**
 * Minutes to read the current post.
 *
 * @return int
 */
function wbt_reading_time() {
	$words = str_word_count( wp_strip_all_tags( strip_shortcodes( (string) get_post_field( 'post_content', get_the_ID() ) ) ) );
	return max( 1, (int) ceil( $words / 220 ) );
}

/**
 * A blog post in a list: photograph beside the title.
 *
 * @param string $heading Heading tag for the title.
 */
function wbt_report_row( $heading = 'h2' ) {
	$heading = in_array( $heading, array( 'h2', 'h3' ), true ) ? $heading : 'h2';
	?>
	<article <?php post_class( 'wbt-report' ); ?>>
		<a class="wbt-report-image" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
			<?php
			if ( has_post_thumbnail() ) {
				the_post_thumbnail(
					'large',
					array(
						'loading' => 'lazy',
						'sizes'   => '(max-width: 800px) 100vw, 45vw',
						'alt'     => '',
					)
				);
			}
			?>
		</a>
		<div class="wbt-report-text">
			<p class="wbt-meta">
				<?php
				$wbt_cats = get_the_category();
				if ( $wbt_cats ) {
					printf( '<a class="wbt-report-cat" href="%1$s">%2$s</a>', esc_url( get_category_link( $wbt_cats[0] ) ), esc_html( $wbt_cats[0]->name ) );
				}
				?>
				<span class="wbt-report-when">
					<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
					<span>
						<?php
						/* translators: %d: minutes */
						echo esc_html( sprintf( _n( '%d minute read', '%d minute read', wbt_reading_time(), 'wb-gallery' ), wbt_reading_time() ) );
						?>
					</span>
				</span>
			</p>
			<<?php echo $heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="wbt-report-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></<?php echo $heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<p class="wbt-report-excerpt"><?php echo esc_html( wbt_summary( 32 ) ); ?></p>
		</div>
	</article>
	<?php
}

/**
 * Breadcrumb trail. Uses Rank Math's when it is switched on there; otherwise
 * prints its own, with the structured data search engines read.
 */
function wbt_breadcrumbs() {
	if ( is_front_page() ) {
		return;
	}

	if ( function_exists( 'rank_math_the_breadcrumbs' ) && class_exists( '\RankMath\Helper' ) && \RankMath\Helper::get_settings( 'general.breadcrumbs' ) ) {
		echo '<div class="wbt-crumbs">';
		rank_math_the_breadcrumbs();
		echo '</div>';
		return;
	}

	$trail = array( array( __( 'Home', 'wb-gallery' ), home_url( '/' ) ) );

	if ( is_singular( 'post' ) ) {
		$blog = (int) get_option( 'page_for_posts' );
		if ( $blog ) {
			$trail[] = array( get_the_title( $blog ), get_permalink( $blog ) );
		}
		$cats = get_the_category();
		if ( $cats ) {
			$trail[] = array( $cats[0]->name, get_category_link( $cats[0] ) );
		}
		$trail[] = array( get_the_title(), get_permalink() );
	} elseif ( is_page() ) {
		foreach ( array_reverse( get_post_ancestors( get_the_ID() ) ) as $ancestor ) {
			$trail[] = array( get_the_title( $ancestor ), get_permalink( $ancestor ) );
		}
		$trail[] = array( get_the_title(), get_permalink() );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$trail[] = array( single_term_title( '', false ), get_term_link( get_queried_object() ) );
	} elseif ( is_home() ) {
		$trail[] = array( single_post_title( '', false ), get_permalink( (int) get_option( 'page_for_posts' ) ) );
	} else {
		return;
	}

	$items = array();
	echo '<nav class="wbt-crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'wb-gallery' ) . '"><ol>';
	foreach ( $trail as $index => $crumb ) {
		$last = ( count( $trail ) - 1 === $index );
		if ( $last ) {
			printf( '<li aria-current="page">%s</li>', esc_html( $crumb[0] ) );
		} else {
			printf( '<li><a href="%1$s">%2$s</a></li>', esc_url( $crumb[1] ), esc_html( $crumb[0] ) );
		}
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $index + 1,
			'name'     => wp_strip_all_tags( $crumb[0] ),
			'item'     => is_string( $crumb[1] ) ? $crumb[1] : '',
		);
	}
	echo '</ol></nav>';

	echo '<script type="application/ld+json">' . wp_json_encode(
		array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		)
	) . '</script>';
}

/**
 * Structured data for a gallery page, so search engines understand it is a
 * collection of photographs and who made them.
 *
 * @param int $gallery_id Gallery ID.
 */
function wbt_gallery_schema( $gallery_id ) {
	$ids    = array_slice( WBG_Galleries::get_images( $gallery_id ), 0, 40 );
	$author = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$images = array();

	foreach ( $ids as $id ) {
		$src = wp_get_attachment_image_src( $id, '2048x2048' );
		if ( ! $src ) {
			continue;
		}
		$title = wbg_nice_title( $id );
		$image = array(
			'@type'           => 'ImageObject',
			'contentUrl'      => $src[0],
			'width'           => (int) $src[1],
			'height'          => (int) $src[2],
			'creator'         => array(
				'@type' => 'Person',
				'name'  => $author,
			),
			'creditText'      => $author,
			'copyrightNotice' => '© ' . $author,
		);
		if ( '' !== $title ) {
			$image['name'] = $title;
		}
		$images[] = $image;
	}

	$data = array(
		'@context' => 'https://schema.org',
		'@type'    => 'ImageGallery',
		'name'     => get_the_title(),
		'url'      => get_permalink(),
		'author'   => array(
			'@type' => 'Person',
			'name'  => $author,
			'url'   => home_url( '/' ),
		),
		'image'    => $images,
	);

	$intro = trim( (string) get_post_meta( $gallery_id, '_wbg_intro', true ) );
	if ( '' !== $intro ) {
		$data['description'] = $intro;
	}

	echo '<script type="application/ld+json">' . wp_json_encode( $data ) . '</script>';
}

/**
 * The home page statement, one clause per line: "Urban explorer," / "traveller," / "photographer."
 *
 * @return string
 */
function wbt_statement_lines() {
	$out = '';
	foreach ( preg_split( '/(?<=,)\s+/', wbt_text( 'home_heading' ) ) as $index => $line ) {
		$out .= sprintf( '<span class="wbt-line" style="--i:%1$d"><span>%2$s</span></span> ', $index, esc_html( $line ) );
	}
	return trim( $out );
}

/**
 * The bar above a gallery: jump to another gallery, and choose how the
 * photos are laid out.
 *
 * @param int $current Gallery being viewed.
 */
function wbt_gallery_bar( $current ) {
	$layout = wbt_setting( 'gallery_layout', 'masonry' );
	$views  = array(
		'masonry' => __( 'Columns', 'wb-gallery' ),
		'rows'    => __( 'Rows', 'wb-gallery' ),
		'grid'    => __( 'Grid', 'wb-gallery' ),
	);
	?>
	<div class="wbt-gallery-bar">
		<nav class="wbt-gallery-tabs" aria-label="<?php esc_attr_e( 'Galleries', 'wb-gallery' ); ?>">
			<?php foreach ( wbt_galleries() as $gallery ) : ?>
				<a href="<?php echo esc_url( $gallery['url'] ); ?>"<?php echo $current === $gallery['id'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $gallery['title'] ); ?></a>
			<?php endforeach; ?>
		</nav>
		<div class="wbt-sorts" role="group" aria-label="<?php esc_attr_e( 'Order', 'wb-gallery' ); ?>">
			<button type="button" class="wbt-sort" data-wbg-sort="shuffle" aria-pressed="true"><?php esc_html_e( 'Shuffle', 'wb-gallery' ); ?></button>
			<button type="button" class="wbt-sort" data-wbg-sort="newest" aria-pressed="false"><?php esc_html_e( 'Newest', 'wb-gallery' ); ?></button>
			<button type="button" class="wbt-sort" data-wbg-sort="oldest" aria-pressed="false"><?php esc_html_e( 'Oldest', 'wb-gallery' ); ?></button>
		</div>
		<div class="wbt-views" role="group" aria-label="<?php esc_attr_e( 'Layout', 'wb-gallery' ); ?>">
			<?php foreach ( $views as $key => $label ) : ?>
				<button type="button" class="wbt-view wbt-view-<?php echo esc_attr( $key ); ?>" data-wbg-view="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo $layout === $key ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $label ); ?>">
					<span class="wbt-view-icon" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
					<span class="screen-reader-text"><?php echo esc_html( $label ); ?></span>
				</button>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
}

/**
 * A strip of favourite photographs for the footer, each leading to its gallery.
 *
 * @return string
 */
function wbt_footer_strip() {
	if ( ! class_exists( 'WBG_Slider' ) ) {
		return '';
	}
	$ids = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => 6,
			'fields'         => 'ids',
			'meta_key'       => WBG_META_FAV,
			'meta_value'     => '1',
			'orderby'        => 'rand',
			'no_found_rows'  => true,
		)
	);
	if ( count( $ids ) < 4 ) {
		$ids = array();
		foreach ( wbt_galleries() as $gallery ) {
			$ids[] = $gallery['cover'];
		}
	}
	$links = WBG_Slider::gallery_links();
	$out   = '';
	foreach ( array_slice( $ids, 0, 6 ) as $id ) {
		$image = wp_get_attachment_image(
			$id,
			'medium_large',
			false,
			array(
				'loading' => 'lazy',
				'sizes'   => '(max-width: 700px) 34vw, 17vw',
				'alt'     => '',
			)
		);
		if ( '' === $image ) {
			continue;
		}
		if ( isset( $links[ $id ] ) ) {
			$out .= sprintf( '<a href="%1$s" aria-label="%2$s">%3$s</a>', esc_url( $links[ $id ][0] ), esc_attr( $links[ $id ][1] ), $image );
		} else {
			$out .= '<span>' . $image . '</span>';
		}
	}
	return '' !== $out ? '<div class="wbt-footer-strip">' . $out . '</div>' : '';
}

/**
 * The photographs for "Just added": the latest uploads first, leaving out any
 * that were TAKEN more than a few weeks ago (30 days unless changed in the
 * settings).
 *
 * The date is the one the camera saved in the file. So a post about an old
 * trip, written today, does not put years-old photographs under "Just
 * added", while a post about last week's trip does. A file with no date
 * saved in it (a film scan, say) goes by the day it was added to the site.
 *
 * @param int $count How many at most.
 * @return int[] Attachment IDs.
 */
function wbt_latest_photos( $count = 20 ) {
	$days  = max( 1, (int) wbt_setting( 'latest_days', 30 ) );
	$now   = time() + (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ); // site time, as a number
	$floor = $now - $days * DAY_IN_SECONDS;
	$since = gmdate( 'Y-m-d H:i:s', $floor );

	// Which photographs the public can see: in a gallery, or in a published post.
	$public = array();
	if ( class_exists( 'WBG_Galleries' ) ) {
		foreach ( wbt_galleries() as $gallery ) {
			foreach ( WBG_Galleries::get_images( $gallery['id'] ) as $id ) {
				$public[ (int) $id ] = true;
			}
		}
	}
	$posts = get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 40,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);
	$post_ids = array();
	$post_of  = array(); // photograph => the post it is in
	foreach ( $posts as $post ) {
		$post_ids[] = (int) $post->ID;
		if ( preg_match_all( '/\[wb_gallery\b[^\]]*\bids="([\d,\s]+)"/', $post->post_content, $found ) ) {
			foreach ( $found[1] as $list ) {
				foreach ( wp_parse_id_list( $list ) as $id ) {
					$public[ (int) $id ] = true;
					if ( ! isset( $post_of[ (int) $id ] ) ) {
						$post_of[ (int) $id ] = (int) $post->ID;
					}
				}
			}
		}
		if ( preg_match_all( '/wp-image-(\d+)/', $post->post_content, $found ) ) {
			foreach ( $found[1] as $id ) {
				$public[ (int) $id ] = true;
				if ( ! isset( $post_of[ (int) $id ] ) ) {
					$post_of[ (int) $id ] = (int) $post->ID;
				}
			}
		}
	}

	// A photograph taken in the last few weeks was also uploaded in them, so
	// only recent uploads need looking at.
	$recent = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => 400,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'date_query'     => array( array( 'after' => $since, 'inclusive' => true ) ),
			'no_found_rows'  => true,
		)
	);

	$keep    = array(); // id => when it was uploaded
	$undated = array(); // no date in the file: id => the post it is in
	$old     = array(); // post => how many of its photographs are older
	$fresh   = array(); // post => how many were taken in time
	foreach ( $recent as $photo ) {
		$id     = (int) $photo->ID;
		$parent = (int) $photo->post_parent;
		if ( ! isset( $public[ $id ] ) && ! in_array( $parent, $post_ids, true ) ) {
			continue;
		}
		$home  = isset( $post_of[ $id ] ) ? $post_of[ $id ] : ( in_array( $parent, $post_ids, true ) ? $parent : 0 );
		$meta  = wp_get_attachment_metadata( $id );
		$taken = is_array( $meta ) && ! empty( $meta['image_meta']['created_timestamp'] ) ? (int) $meta['image_meta']['created_timestamp'] : 0;
		if ( $taken > 0 && $taken < $floor ) {
			$old[ $home ] = isset( $old[ $home ] ) ? $old[ $home ] + 1 : 1;
			continue; // an older photograph, however recently it was uploaded
		}
		if ( $taken > 0 ) {
			$fresh[ $home ] = isset( $fresh[ $home ] ) ? $fresh[ $home ] + 1 : 1;
		} else {
			$undated[ $id ] = $home;
		}
		// Uploads made together share a time to the second; the ID settles the order.
		$keep[ $id ] = strtotime( $photo->post_date . ' UTC' ) + $id / 100000000;
	}

	// A photograph with no date in its file is dropped when it comes from a
	// post whose dated photographs are mostly older: that post is about an old
	// trip, so its undated photographs are old too.
	foreach ( $undated as $id => $home ) {
		if ( $home && ! empty( $old[ $home ] ) && $old[ $home ] > ( isset( $fresh[ $home ] ) ? $fresh[ $home ] : 0 ) ) {
			unset( $keep[ $id ] );
		}
	}

	// The latest blog post leads, its photographs in the order the post shows
	// them; then the post before it, and so on. $post_of was filled newest
	// post first, in each post's own order, so it is already in that order.
	$order = array();
	foreach ( $post_of as $id => $home ) {
		if ( isset( $keep[ $id ] ) ) {
			$order[] = $id;
			unset( $keep[ $id ] );
		}
	}
	// Everything else (photographs added straight to a gallery) follows, the
	// latest upload first.
	arsort( $keep, SORT_NUMERIC );
	return array_slice( array_merge( $order, array_keys( $keep ) ), 0, $count );
}

/**
 * Home page: a line of the newest photographs that scrolls sideways.
 * Each opens in the photo viewer.
 */
function wbt_latest_strip() {
	$ids = wbt_latest_photos( 20 );
	if ( empty( $ids ) ) {
		return; // nothing new lately: the section is left out
	}
	_prime_post_caches( $ids, false, true );

	$links = class_exists( 'WBG_Slider' ) ? WBG_Slider::gallery_links() : array();
	$items = '';

	foreach ( $ids as $id ) {
		$meta = wp_get_attachment_metadata( $id );
		$full = wp_get_attachment_image_src( $id, '2048x2048' );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || ! $full ) {
			continue;
		}
		$ratio   = round( $meta['width'] / $meta['height'], 4 );
		$title   = wbg_nice_title( $id );
		$gallery = isset( $links[ $id ] ) ? $links[ $id ][1] : '';
		if ( '' === $gallery ) {
			// Not in a gallery: it came from a blog post, so that is named instead.
			$parent  = (int) get_post_field( 'post_parent', $id );
			$gallery = $parent && 'publish' === get_post_status( $parent ) ? get_the_title( $parent ) : '';
		}
		$caption = '' !== $title ? $title : $gallery;

		// Month and year: when it was taken if the file says, otherwise when it was added.
		$when  = '';
		$stamp = '';
		$mode  = (string) wbt_setting( 'latest_date', 'taken' );
		$taken = isset( $meta['image_meta']['created_timestamp'] ) ? (int) $meta['image_meta']['created_timestamp'] : 0;
		if ( 'taken' === $mode && $taken > 0 ) {
			$when  = wp_date( 'F Y', $taken, new DateTimeZone( 'UTC' ) );
			$stamp = gmdate( 'Y-m', $taken );
		} elseif ( 'none' !== $mode ) {
			/* translators: %s: month and year */
			$when  = sprintf( 'taken' === $mode ? __( 'Added %s', 'wb-gallery' ) : '%s', get_the_date( 'F Y', $id ) );
			$stamp = get_the_date( 'Y-m', $id );
		}
		if ( '' !== $when ) {
			$caption = '' !== $caption ? $caption . ', ' . $when : $when;
		}

		$alt     = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		if ( '' === $alt ) {
			/* translators: 1: gallery name, 2: photographer */
			$alt = '' !== $title ? $title : sprintf( __( '%1$s photograph by %2$s', 'wb-gallery' ), $gallery, wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		}

		$items .= sprintf(
			'<a class="wbg-item" href="%1$s" style="--r:%2$s" data-id="%6$d"%3$s>%4$s%5$s</a>',
			esc_url( $full[0] ),
			esc_attr( $ratio ),
			'' !== $caption ? ' data-title="' . esc_attr( $caption ) . '"' : '',
			wp_get_attachment_image(
				$id,
				'medium_large',
				false,
				array(
					'loading'  => 'lazy',
					'decoding' => 'async',
					'alt'      => $alt,
					'sizes'    => (int) ceil( $ratio * 380 ) . 'px',
				)
			),
			'' !== $when ? '<time class="wbt-strip-date" datetime="' . esc_attr( $stamp ) . '">' . esc_html( $when ) . '</time>' : '',
			(int) $id
		);
	}

	if ( '' === $items ) {
		return;
	}
	wp_enqueue_script( 'wbg-front' );
	?>
	<section class="wbt-section wbt-latest" aria-labelledby="wbt-latest-title">
		<div class="wbt-section-head">
			<h2 id="wbt-latest-title" class="wbt-section-title"><?php esc_html_e( 'Just added', 'wb-gallery' ); ?></h2>
			<div class="wbt-strip-nav">
				<button type="button" class="wbt-strip-prev" aria-label="<?php esc_attr_e( 'Scroll back', 'wb-gallery' ); ?>"></button>
				<button type="button" class="wbt-strip-next" aria-label="<?php esc_attr_e( 'Scroll on', 'wb-gallery' ); ?>"></button>
			</div>
		</div>
		<div class="wbg-gallery wbt-strip" data-layout="strip" tabindex="0" aria-label="<?php esc_attr_e( 'The newest photographs', 'wb-gallery' ); ?>">
			<?php echo $items; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	</section>
	<?php
}

/**
 * [wb_feature]: one large photograph between paragraphs of a post.
 *
 * Put it in a post up to three (or more) times. Each one shows a different
 * landscape photograph from the post's own set, in a 16:9 frame, and the
 * script picks them afresh at random every time the page is opened. The lead
 * image is never repeated.
 *
 * With no attributes the set is the photographs uploaded to the post (Quick
 * Post attaches them). [wb_feature ids="12,15,19,22"] names the set instead.
 *
 * @param array $atts Attributes.
 * @return string
 */
function wbt_feature_shortcode( $atts ) {
	static $slots   = array();
	static $printed = array();

	$atts    = shortcode_atts( array( 'ids' => '' ), $atts, 'wb_feature' );
	$post_id = (int) get_the_ID();

	if ( '' !== trim( (string) $atts['ids'] ) ) {
		$ids = array_filter( array_map( 'absint', explode( ',', (string) $atts['ids'] ) ) );
	} else {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'post_parent'    => $post_id,
				'posts_per_page' => 60,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
	}
	$lead = (int) get_post_thumbnail_id( $post_id );
	$ids  = array_values( array_diff( array_map( 'intval', $ids ), array( $lead ) ) );
	if ( empty( $ids ) ) {
		return '';
	}

	$key  = 'f' . $post_id . '-' . substr( md5( implode( ',', $ids ) ), 0, 6 );
	$slot = isset( $slots[ $key ] ) ? $slots[ $key ] : 0;
	$slots[ $key ] = $slot + 1;

	_prime_post_caches( $ids, false, true );
	$pool = array();
	foreach ( $ids as $id ) {
		$meta = wp_get_attachment_metadata( $id );
		$big  = wp_get_attachment_image_src( $id, 'full' );
		$view = wp_get_attachment_image_src( $id, '2048x2048' );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || ! $big || ! $view ) {
			continue;
		}
		// Landscape photographs only. They are shown in a 16:9 frame so the large
		// photographs in a post are all the same shape; a 3:2 photograph loses a
		// thin strip top and bottom.
		if ( $meta['width'] / $meta['height'] < 1.2 ) {
			continue;
		}
		$title = wbg_nice_title( $id );
		$alt   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$pool[] = array(
			'src'    => $big[0],
			'srcset' => (string) wp_get_attachment_image_srcset( $id, 'full' ),
			'full'   => $view[0],
			'alt'    => '' !== $alt ? $alt : $title,
			'title'  => $title,
			'r'      => 1.7778,
		);
	}
	if ( ! isset( $pool[ $slot ] ) ) {
		return '';
	}

	$out = '';
	if ( empty( $printed[ $key ] ) ) {
		$printed[ $key ] = true;
		// The whole set, once per page, for the script to pick from.
		$out .= '<script type="application/json" class="wbt-feature-pool" data-key="' . esc_attr( $key ) . '">' . wp_json_encode( $pool ) . '</script>';
	}

	// Shown as-is if the script does not run; otherwise swapped for a random pick.
	$photo = $pool[ $slot ];
	wp_enqueue_script( 'wbg-front' );

	$out .= sprintf(
		'<figure class="wbt-feature" data-key="%1$s"><div class="wbg-gallery" data-layout="feature"><a class="wbg-item" href="%2$s" style="--r:%3$s"%4$s><img src="%5$s"%6$s sizes="(max-width: 1500px) 100vw, 1500px" alt="%7$s" loading="lazy" decoding="async" /></a></div><figcaption%8$s>%9$s</figcaption></figure>',
		esc_attr( $key ),
		esc_url( $photo['full'] ),
		esc_attr( $photo['r'] ),
		'' !== $photo['title'] ? ' data-title="' . esc_attr( $photo['title'] ) . '"' : '',
		esc_url( $photo['src'] ),
		'' !== $photo['srcset'] ? ' srcset="' . esc_attr( $photo['srcset'] ) . '"' : '',
		esc_attr( $photo['alt'] ),
		'' === $photo['title'] ? ' hidden' : '',
		esc_html( $photo['title'] )
	);
	return $out;
}
add_shortcode( 'wb_feature', 'wbt_feature_shortcode' );

/**
 * The category filter above a list of posts: "All", then every category that
 * has posts, with the number in each. Each is a real link to its own page
 * (good for search engines); the script swaps the list in place.
 */
function wbt_blog_filter() {
	$categories = get_categories(
		array(
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
		)
	);
	if ( count( $categories ) < 2 ) {
		return;
	}
	$all     = wbt_blog_url();
	$current = is_category() ? (int) get_queried_object_id() : 0;
	?>
	<nav class="wbt-filter" aria-label="<?php esc_attr_e( 'Categories', 'wb-gallery' ); ?>">
		<?php if ( '' !== $all ) : ?>
			<a href="<?php echo esc_url( $all ); ?>"<?php echo $current ? '' : ' aria-current="page"'; ?>>
				<?php esc_html_e( 'All', 'wb-gallery' ); ?>
				<span><?php echo esc_html( number_format_i18n( (int) wp_count_posts( 'post' )->publish ) ); ?></span>
			</a>
		<?php endif; ?>
		<?php foreach ( $categories as $category ) : ?>
			<a href="<?php echo esc_url( get_category_link( $category ) ); ?>"<?php echo $current === (int) $category->term_id ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $category->name ); ?>
				<span><?php echo esc_html( number_format_i18n( $category->count ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php
}

/**
 * A list of posts with its page links, from the given query.
 *
 * @param WP_Query $query Query.
 */
function wbt_blog_list( $query ) {
	if ( ! $query->have_posts() ) {
		echo '<p>' . esc_html__( 'Nothing here yet.', 'wb-gallery' ) . '</p>';
		return;
	}
	// The big post at the top is the one written last. A post given the date
	// of its trip can sit a day or two behind another by date, so of the posts
	// dated within 30 days of the newest, the one created last leads.
	if ( max( 1, (int) get_query_var( 'paged' ) ) < 2 && count( $query->posts ) > 1 ) {
		$top  = strtotime( $query->posts[0]->post_date );
		$lead = 0;
		foreach ( $query->posts as $at => $one ) {
			if ( $top - strtotime( $one->post_date ) > 30 * DAY_IN_SECONDS ) {
				break;
			}
			if ( (int) $one->ID > (int) $query->posts[ $lead ]->ID ) {
				$lead = $at;
			}
		}
		if ( $lead > 0 ) {
			$first = array_splice( $query->posts, $lead, 1 );
			array_unshift( $query->posts, $first[0] );
			$query->rewind_posts();
		}
	}

	echo '<div class="wbt-reports">';
	while ( $query->have_posts() ) {
		$query->the_post();
		wbt_report_row( 'h2' );
	}
	echo '</div>';
	wp_reset_postdata();

	$links = paginate_links(
		array(
			'total'     => (int) $query->max_num_pages,
			'current'   => max( 1, (int) get_query_var( 'paged' ) ),
			'mid_size'  => 1,
			'prev_text' => __( 'Newer', 'wb-gallery' ),
			'next_text' => __( 'Older', 'wb-gallery' ),
		)
	);
	if ( $links ) {
		echo '<nav class="pagination" aria-label="' . esc_attr__( 'Pages', 'wb-gallery' ) . '"><div class="nav-links">' . wp_kses_post( $links ) . '</div></nav>';
	}
}

/**
 * The Instagram and Facebook accounts, from Galleries > Settings.
 *
 * @return array [ [ key, name, handle, url ] ]
 */
function wbt_socials() {
	static $list = null;
	if ( null !== $list ) {
		return $list;
	}
	$list = array();

	$instagram = trim( (string) wbt_setting( 'instagram_url', '' ) );
	if ( '' === $instagram ) {
		$social    = get_option( 'dss_settings', array() );
		$instagram = is_array( $social ) && ! empty( $social['ig_username'] ) ? (string) $social['ig_username'] : '';
	}
	if ( '' !== $instagram ) {
		// "@name", "name" or a full address all work.
		$name = preg_match( '#instagram\.com/([A-Za-z0-9._]+)#i', $instagram, $m ) ? $m[1] : ltrim( $instagram, '@/ ' );
		$name = preg_replace( '/[^A-Za-z0-9._]/', '', $name );
		if ( '' !== $name ) {
			$list[] = array(
				'key'    => 'instagram',
				'name'   => 'Instagram',
				'handle' => '@' . $name,
				'url'    => 'https://www.instagram.com/' . $name . '/',
			);
		}
	}

	$facebook = trim( (string) wbt_setting( 'facebook_url', '' ) );
	if ( '' !== $facebook ) {
		if ( ! preg_match( '#^https?://#i', $facebook ) ) {
			$facebook = 'https://www.facebook.com/' . ltrim( preg_replace( '#^(www\.)?facebook\.com/#i', '', $facebook ), '@/ ' );
		}
		$handle = '';
		if ( preg_match( '#facebook\.com/([A-Za-z0-9.\-]+)/?(\?.*)?$#i', $facebook, $m ) && ! in_array( strtolower( $m[1] ), array( 'profile.php', 'people', 'pages', 'p' ), true ) ) {
			$handle = $m[1];
		}
		$list[] = array(
			'key'    => 'facebook',
			'name'   => 'Facebook',
			'handle' => $handle,
			'url'    => esc_url_raw( $facebook ),
		);
	}
	return $list;
}

/**
 * Instagram and Facebook as a short list of links (header, footer, contact).
 *
 * @param string $class List class.
 * @return string
 */
function wbt_social_links( $class = 'wbt-social' ) {
	$items = '';
	foreach ( wbt_socials() as $social ) {
		$items .= sprintf(
			'<li><a class="is-%1$s" href="%2$s" target="_blank" rel="me noopener">%3$s</a></li>',
			esc_attr( $social['key'] ),
			esc_url( $social['url'] ),
			esc_html( $social['name'] )
		);
	}
	return '' !== $items ? '<ul class="' . esc_attr( $class ) . '">' . $items . '</ul>' : '';
}

/**
 * The large "Follow" band above the footer.
 *
 * @return string
 */
function wbt_follow_band() {
	$socials = wbt_socials();
	if ( empty( $socials ) || ! wbt_setting( 'follow_band', 1 ) ) {
		return '';
	}
	$links = '';
	foreach ( $socials as $social ) {
		$links .= sprintf(
			'<li><a class="is-%1$s" href="%2$s" target="_blank" rel="me noopener"><span class="wbt-follow-name">%3$s</span>%4$s<span class="screen-reader-text"> %5$s</span></a></li>',
			esc_attr( $social['key'] ),
			esc_url( $social['url'] ),
			esc_html( $social['name'] ),
			'' !== $social['handle'] ? '<span class="wbt-follow-handle">' . esc_html( $social['handle'] ) . '</span>' : '',
			esc_html__( '(opens in a new tab)', 'wb-gallery' )
		);
	}
	return '<section class="wbt-follow" aria-labelledby="wbt-follow-title" data-reveal>'
		. '<div class="wbt-follow-lead"><h2 id="wbt-follow-title">' . esc_html__( 'Follow along', 'wb-gallery' ) . '</h2><p>' . esc_html( wbt_text( 'follow_text' ) ) . '</p></div>'
		. '<ul class="wbt-follow-links">' . $links . '</ul>'
		. '</section>';
}

/**
 * Tell search engines these accounts belong to this site's author.
 */
function wbt_social_schema() {
	$socials = wbt_socials();
	if ( ! is_front_page() || empty( $socials ) ) {
		return;
	}
	echo '<script type="application/ld+json">' . wp_json_encode(
		array(
			'@context' => 'https://schema.org',
			'@type'    => 'Person',
			'name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'      => home_url( '/' ),
			'jobTitle' => 'Photographer',
			'sameAs'   => wp_list_pluck( $socials, 'url' ),
		)
	) . '</script>' . "\n";
}
add_action( 'wp_head', 'wbt_social_schema', 20 );

/**
 * A post's summary for lists. A summary written for the post is used as it
 * is. Otherwise it is taken from the text, with a space kept between
 * paragraphs (so words do not run together) and without the opening lines
 * of details such as "Location: ..." and "Date of visit: ...".
 *
 * @param int $words Longest summary, in words.
 * @return string
 */
function wbt_summary( $words = 32 ) {
	$post = get_post();
	if ( ! $post ) {
		return '';
	}
	if ( '' !== trim( $post->post_excerpt ) ) {
		return wp_trim_words( $post->post_excerpt, $words );
	}
	$html = strip_shortcodes( (string) $post->post_content );
	$html = preg_replace( '#<(script|style|figure|figcaption|h[1-6])\b[^>]*>.*?</\1>#is', ' ', $html );
	// Every block or line ends a "line" of text.
	$html  = preg_replace( '#<br\s*/?>|</(p|div|li|tr|td|th|section|article|blockquote|ul|ol|table)>#i', "\n", $html );
	$lines = array();
	foreach ( preg_split( '/\n+/', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) as $line ) {
		$line = trim( preg_replace( '/\s+/u', ' ', $line ) );
		if ( '' === $line ) {
			continue;
		}
		// "Location: Wales, UK", "Date of Visit: July 2026", "Explored with ...": details, not the story.
		$detail = strlen( $line ) < 110 && ! preg_match( '/[.!?]\s+\p{Lu}/u', $line ) && ( preg_match( '/^[^.:]{2,28}:\s/u', $line ) || preg_match( '/^(explored|visited|shot|taken)\s+(with|on|in)\b/i', $line ) );
		if ( $detail && count( $lines ) < 1 ) {
			continue;
		}
		$lines[] = $line;
		if ( str_word_count( implode( ' ', $lines ) ) > $words ) {
			break;
		}
	}
	return wp_trim_words( implode( ' ', $lines ), $words );
}

/**
 * A post with a lot of photographs in one gallery reads as a wall of
 * pictures under the words. On the page, a gallery of more than 30 is shown
 * as several smaller ones (up to 20 each) set between the paragraphs that
 * come before it. Nothing saved in the post changes.
 *
 * @param string $content Post content, before shortcodes are run.
 * @return string
 */
function wbt_split_big_galleries( $content ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() || false === strpos( $content, '[wb_gallery' ) ) {
		return $content;
	}
	$pattern = '/(?:<!--\s*wp:shortcode\s*-->\s*)?\[wb_gallery\b[^\]]*\bids="([\d,\s]+)"[^\]]*\](?:\s*<!--\s*\/wp:shortcode\s*-->)?/';
	if ( ! preg_match_all( $pattern, $content, $found, PREG_OFFSET_CAPTURE ) ) {
		return $content;
	}

	// Where a paragraph ends, in whichever way this post marks paragraphs.
	if ( false !== strpos( $content, '<!-- /wp:paragraph -->' ) ) {
		$end = '/<!--\s*\/wp:paragraph\s*-->/';
	} elseif ( false !== stripos( $content, '</p>' ) ) {
		$end = '/<\/p>/i';
	} else {
		$end = '/\n\s*\n/';
	}
	$blocks = false !== strpos( $content, '<!-- wp:' );

	$out    = '';
	$cursor = 0;
	$set    = 0;
	$from   = 1; // each photograph's number, for its shareable address
	foreach ( $found[0] as $at => $match ) {
		$start = (int) $match[1];
		$text  = substr( $content, $cursor, $start - $cursor ); // the words since the last gallery
		$ids   = wp_parse_id_list( $found[1][ $at ][0] );
		$next  = $start + strlen( $match[0] );

		// Places a gallery could go: after each paragraph of some length that
		// has more words following it.
		$slots = array();
		if ( count( $ids ) > 30 && preg_match_all( $end, $text, $ends, PREG_OFFSET_CAPTURE ) ) {
			$last = 0;
			foreach ( $ends[0] as $one ) {
				$stop = (int) $one[1] + strlen( $one[0] );
				$para = trim( wp_strip_all_tags( preg_replace( '/<!--.*?-->/s', '', substr( $text, $last, $stop - $last ) ) ) );
				$rest = trim( wp_strip_all_tags( preg_replace( '/<!--.*?-->/s', '', substr( $text, $stop ) ) ) );
				$last = $stop;
				if ( strlen( $para ) >= 150 && '' !== $rest ) {
					$slots[] = $stop;
				}
			}
		}

		$parts = min( (int) ceil( count( $ids ) / 20 ), count( $slots ) + 1 );
		if ( $parts < 2 ) {
			$out   .= $text . $match[0];
			$cursor = $next;
			continue;
		}

		// Even parts when there is room for them all; otherwise 20 between the
		// paragraphs and whatever is left at the end.
		$groups = array();
		if ( $parts === (int) ceil( count( $ids ) / 20 ) ) {
			$size = (int) ceil( count( $ids ) / $parts );
			$groups = array_chunk( $ids, $size );
		} else {
			$groups   = array_chunk( array_slice( $ids, 0, 20 * ( $parts - 1 ) ), 20 );
			$groups[] = array_slice( $ids, 20 * ( $parts - 1 ) );
		}
		$parts = count( $groups );

		++$set;
		$codes = array();
		foreach ( $groups as $group ) {
			$code    = '[wb_gallery ids="' . implode( ',', $group ) . '" set="post' . $set . '" from="' . $from . '"]';
			$codes[] = $blocks ? "\n\n<!-- wp:shortcode -->\n" . $code . "\n<!-- /wp:shortcode -->\n\n" : "\n\n" . $code . "\n\n";
			$from   += count( $group );
		}

		// Spread through the paragraphs; the last part stays where the gallery was.
		$places = count( $slots ) + 1;
		$piece  = '';
		$begin  = 0;
		for ( $k = 1; $k < $parts; $k++ ) {
			$slot   = $slots[ (int) ceil( $k * $places / $parts ) - 1 ];
			$piece .= substr( $text, $begin, $slot - $begin ) . $codes[ $k - 1 ];
			$begin  = $slot;
		}
		$out   .= $piece . substr( $text, $begin ) . $codes[ $parts - 1 ];
		$cursor = $next;
	}
	return $out . substr( $content, $cursor );
}
add_filter( 'the_content', 'wbt_split_big_galleries', 8 );
