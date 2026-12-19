<?php
/**
 * Photograph search: the box in the header asks this as you type.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The route: /wp-json/wbt/v1/search?q=...
 */
function wbt_search_route() {
	register_rest_route(
		'wbt/v1',
		'/search',
		array(
			'methods'             => 'GET',
			'callback'            => 'wbt_search_photos',
			'permission_callback' => '__return_true',
			'args'                => array(
				'q' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'wbt_search_route' );

/**
 * Photographs (and galleries) matching every word typed. Only photographs
 * the public can already see are searched: those in a gallery, or attached
 * to a published post.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function wbt_search_photos( $request ) {
	global $wpdb;

	$query = trim( preg_replace( '/\s+/', ' ', (string) $request->get_param( 'q' ) ) );
	$words = array_slice( array_filter( explode( ' ', $query ), static function ( $word ) { return strlen( $word ) >= 2; } ), 0, 6 );
	$out   = array(
		'query'     => $query,
		'photos'    => array(),
		'galleries' => array(),
		'more'      => false,
	);
	if ( empty( $words ) ) {
		return rest_ensure_response( $out );
	}

	$cached = get_transient( 'wbt_search_' . md5( strtolower( implode( ' ', $words ) ) ) );
	if ( is_array( $cached ) ) {
		return rest_ensure_response( $cached );
	}

	// Galleries whose own name matches.
	$links = class_exists( 'WBG_Slider' ) ? WBG_Slider::gallery_links() : array();
	foreach ( function_exists( 'wbt_galleries' ) ? wbt_galleries() : array() as $gallery ) {
		$hit = true;
		foreach ( $words as $word ) {
			if ( false === stripos( $gallery['title'], $word ) ) {
				$hit = false;
				break;
			}
		}
		if ( $hit ) {
			$out['galleries'][] = array(
				'title' => $gallery['title'],
				'url'   => $gallery['url'],
				'count' => (int) $gallery['count'],
			);
		}
	}

	// Photographs: every word must appear in the title, caption, description,
	// alt text or file name.
	$in_galleries = array_map( 'intval', array_keys( $links ) );
	$where        = array();
	$values       = array();
	foreach ( $words as $word ) {
		$like    = '%' . $wpdb->esc_like( $word ) . '%';
		$where[] = '( p.post_title LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s OR alt.meta_value LIKE %s OR file.meta_value LIKE %s )';
		array_push( $values, $like, $like, $like, $like, '%' . $wpdb->esc_like( str_replace( ' ', '-', $word ) ) . '%' );
	}
	$public = "p.post_parent IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' )";
	if ( $in_galleries ) {
		$public = '( p.ID IN ( ' . implode( ',', $in_galleries ) . ' ) OR ' . $public . ' )';
	}
	$limit = 36;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} alt ON ( alt.post_id = p.ID AND alt.meta_key = '_wp_attachment_image_alt' )
			LEFT JOIN {$wpdb->postmeta} file ON ( file.post_id = p.ID AND file.meta_key = '_wp_attached_file' )
			WHERE p.post_type = 'attachment' AND p.post_status = 'inherit' AND p.post_mime_type LIKE 'image/%%'
			AND {$public}
			AND " . implode( ' AND ', $where ) . '
			GROUP BY p.ID ORDER BY p.post_date DESC LIMIT ' . ( $limit + 1 ),
			$values
		)
	);
	// phpcs:enable

	$ids = array_map( 'intval', (array) $ids );
	if ( count( $ids ) > $limit ) {
		$out['more'] = true;
		$ids         = array_slice( $ids, 0, $limit );
	}
	if ( $ids ) {
		_prime_post_caches( $ids, false, true );
	}
	foreach ( $ids as $id ) {
		$meta  = wp_get_attachment_metadata( $id );
		$thumb = wp_get_attachment_image_src( $id, 'medium_large' );
		$full  = wp_get_attachment_image_src( $id, '2048x2048' );
		if ( ! $thumb || ! $full || ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			continue;
		}
		$title = function_exists( 'wbg_nice_title' ) ? wbg_nice_title( $id ) : get_the_title( $id );
		$alt   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$out['photos'][] = array(
			'id'      => $id,
			'title'   => $title,
			'alt'     => '' !== $alt ? $alt : $title,
			'thumb'   => $thumb[0],
			'full'    => $full[0],
			'r'       => round( $meta['width'] / $meta['height'], 4 ),
			'gallery' => isset( $links[ $id ] ) ? $links[ $id ][1] : '',
			'url'     => isset( $links[ $id ] ) ? $links[ $id ][0] : '',
		);
	}

	set_transient( 'wbt_search_' . md5( strtolower( implode( ' ', $words ) ) ), $out, 10 * MINUTE_IN_SECONDS );
	return rest_ensure_response( $out );
}

/**
 * The search button and panel in the header.
 */
function wbt_search_markup() {
	?>
	<button type="button" class="site-search-toggle" aria-expanded="false" aria-controls="site-search">
		<span class="site-search-icon" aria-hidden="true"></span>
		<span class="site-search-word"><?php esc_html_e( 'Search', 'wb-gallery' ); ?></span>
	</button>
	<div id="site-search" class="site-search" hidden>
		<form class="site-search-form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<label class="screen-reader-text" for="site-search-box"><?php esc_html_e( 'Search the photographs', 'wb-gallery' ); ?></label>
			<input type="search" id="site-search-box" name="s" placeholder="<?php esc_attr_e( 'Search the photographs: a place, a subject, a film', 'wb-gallery' ); ?>" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" />
			<button type="button" class="site-search-close"><?php esc_html_e( 'Close', 'wb-gallery' ); ?></button>
		</form>
		<p class="site-search-status" aria-live="polite"></p>
		<ul class="site-search-galleries"></ul>
		<div class="wbg-gallery site-search-results" data-layout="search"></div>
	</div>
	<?php
}
