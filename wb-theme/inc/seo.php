<?php
/**
 * Search engines: every gallery photograph in the sitemap, the words on
 * gallery pages, old addresses, and the one-off tidy-ups.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The photographs a post or page shows through a gallery.
 *
 * @param int $post_id Post or page.
 * @return int[]
 */
function wbt_content_photo_ids( $post_id ) {
	$ids = array();
	if ( ! class_exists( 'WBG_Galleries' ) ) {
		return $ids;
	}
	if ( 'page' === get_post_type( $post_id ) ) {
		$gallery = WBG_Galleries::for_page( $post_id );
		if ( $gallery ) {
			$ids = WBG_Galleries::get_images( $gallery );
		}
	}
	$content = (string) get_post_field( 'post_content', $post_id );
	if ( preg_match_all( '/\[wb_gallery\b[^\]]*\bids="([\d,\s]+)"/', $content, $found ) ) {
		foreach ( $found[1] as $list ) {
			$ids = array_merge( $ids, wp_parse_id_list( $list ) );
		}
	}
	if ( preg_match_all( '/\[wb_gallery\b[^\]]*\bid="(\d+)"/', $content, $found ) ) {
		foreach ( $found[1] as $gallery ) {
			$ids = array_merge( $ids, WBG_Galleries::get_images( (int) $gallery ) );
		}
	}
	if ( 'page' !== get_post_type( $post_id ) && preg_match_all( '/\[envira-gallery\b[^\]]*\bid="(\d+)"/', $content, $found ) ) {
		foreach ( $found[1] as $envira ) {
			$gallery = WBG_Galleries::find_imported( '_wbg_envira_id', (int) $envira );
			if ( $gallery ) {
				$ids = array_merge( $ids, WBG_Galleries::get_images( $gallery ) );
			}
		}
	}
	return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
}

/**
 * Rank Math only lists the images it finds written into a page. Galleries
 * are drawn by the theme, so their photographs are added here: that is how
 * Google is told about every photograph.
 *
 * @param array $images  Images already found.
 * @param int   $post_id Post or page.
 * @return array
 */
function wbt_sitemap_images( $images, $post_id ) {
	$images = is_array( $images ) ? $images : array();
	$have   = array();
	foreach ( $images as $image ) {
		if ( ! empty( $image['src'] ) ) {
			$have[ $image['src'] ] = true;
		}
	}
	foreach ( array_slice( wbt_content_photo_ids( (int) $post_id ), 0, 1000 - count( $images ) ) as $id ) {
		$src = wp_get_attachment_image_url( $id, '2048x2048' );
		if ( ! $src || isset( $have[ $src ] ) ) {
			continue;
		}
		$title         = function_exists( 'wbg_nice_title' ) ? wbg_nice_title( $id ) : '';
		$alt           = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$images[]      = array(
			'src'   => $src,
			'title' => $title,
			'alt'   => '' !== $alt ? $alt : $title,
		);
		$have[ $src ] = true;
	}
	return $images;
}
add_filter( 'rank_math/sitemap/urlimages', 'wbt_sitemap_images', 10, 2 );

/**
 * The words written on a gallery's page, split around where the gallery
 * goes: what comes before it is the introduction, the rest follows the
 * photographs.
 *
 * @param WP_Post $page Page.
 * @return string[] before, after (safe HTML)
 */
function wbt_gallery_page_text( $page ) {
	$content = (string) $page->post_content;
	$parts   = preg_split( '/\[(?:envira-gallery|wb_gallery)\b[^\]]*\]/', $content, 2 );
	$clean   = function ( $html ) {
		$html = preg_replace( '/\[(?:envira-gallery|wb_gallery)\b[^\]]*\]/', '', (string) $html );
		$html = preg_replace( '/\sdata-(?:start|end)="[^"]*"/', '', $html );
		$html = trim( wp_kses_post( strip_shortcodes( $html ) ) );
		return '' === trim( wp_strip_all_tags( $html ) ) ? '' : wpautop( $html );
	};
	return array( $clean( $parts[0] ), isset( $parts[1] ) ? $clean( $parts[1] ) : '' );
}

/**
 * Addresses that have moved.
 */
function wbt_old_addresses() {
	if ( ! is_404() ) {
		return;
	}
	$moved = array(
		'abandoned-2' => '/architecture/',
	);
	$path  = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
	if ( isset( $moved[ $path ] ) ) {
		wp_safe_redirect( home_url( $moved[ $path ] ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'wbt_old_addresses', 1 );

/**
 * One-off tidy-ups, each run once on the live site. Nothing here overwrites
 * words that have already been written.
 */
function wbt_seo_setup() {
	$done = get_option( 'wbt_seo_setup', array() );
	$done = is_array( $done ) ? $done : array();
	$jobs = array(
		'2026-12-gallery-words' => 'wbt_setup_gallery_words',
		'2026-12-architecture'  => 'wbt_setup_architecture',
		'2026-12-post-seo'      => 'wbt_setup_post_seo',
		'2026-12-travel'        => 'wbt_setup_travel',
		'2026-12-housekeeping'  => 'wbt_setup_housekeeping',
		'2026-12-sitemap'       => 'wbt_setup_sitemap',
		'2026-12-file-paths'    => 'wbt_setup_file_paths',
		'2026-12-alt-watermark' => 'wbt_setup_alt_watermark',
	);
	foreach ( $jobs as $key => $job ) {
		if ( isset( $done[ $key ] ) ) {
			continue;
		}
		// Marked first, so two visitors arriving together cannot both run it.
		$done[ $key ] = time();
		update_option( 'wbt_seo_setup', $done, false );
		try {
			call_user_func( $job );
		} catch ( Throwable $e ) {
			error_log( '[wb-theme] ' . $key . ': ' . $e->getMessage() ); // phpcs:ignore
		}
	}
}
add_action( 'init', 'wbt_seo_setup', 30 );

/**
 * Set a Rank Math field only if it is empty.
 */
function wbt_seo_fill( $post_id, $title, $description, $keyword = '' ) {
	foreach ( array( 'rank_math_title' => $title, 'rank_math_description' => $description, 'rank_math_focus_keyword' => $keyword ) as $key => $value ) {
		if ( '' !== $value && '' === trim( (string) get_post_meta( $post_id, $key, true ) ) ) {
			update_post_meta( $post_id, $key, $value );
		}
	}
}

/**
 * A gallery by its name, and the page it shows on.
 *
 * @param string $name Gallery title.
 * @return array gallery id, page id (0 when not found)
 */
function wbt_setup_find_gallery( $name ) {
	$found = get_posts(
		array(
			'post_type'      => 'wbg_gallery',
			'post_status'    => 'publish',
			'title'          => $name,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	$id = $found ? (int) $found[0] : 0;
	return array( $id, $id ? (int) get_post_meta( $id, '_wbg_page_id', true ) : 0 );
}

function wbt_setup_gallery_words() {
	$words = array(
		'Landscapes'    => array(
			"Landscape photography from Scotland, Wales, England and further afield: Highland lochs and the North Coast 500, the Isle of Skye, the Brecon Beacons, the Peak District and the coast around Portsmouth, with Iceland and the windmills of Kinderdijk along the way.\n\nMost of these come from road trips, taken with a camera, a drone or sometimes just a phone. Open any photograph to see it full size.",
			'Landscape Photography: Scotland, Wales and the UK | Wesley Brown',
			'Landscape photographs by Wesley Brown from the Scottish Highlands, the North Coast 500, Wales, the Peak District, the south coast and Iceland.',
		),
		'Nightscapes'   => array(
			'Photographs made after dark: star trails and the night sky, the Northern Lights over Tromsø in Norway and Abisko in Sweden, and cities lit up at night, including the bridges and waterfront of Rotterdam.',
			'Night Photography: Aurora, Star Trails and Cities | Wesley Brown',
			'Night photography by Wesley Brown: the Northern Lights in Tromsø and Abisko, star trails over the South Downs and Rotterdam after dark.',
		),
		'Architechture' => array(
			'Buildings worth looking up at: the Colosseum, the Pantheon and the Vatican in Rome, Antwerpen-Centraal station, and castles, cathedrals and churches across the UK, some of them photographed from the air.',
			'Architecture Photography: Rome, Antwerp and the UK | Wesley Brown',
			'Architecture photographs by Wesley Brown: the Colosseum, Pantheon and Vatican in Rome, Antwerpen-Centraal station, and castles and cathedrals across the UK.',
		),
		'35mm Film'     => array(
			"Photographs shot on 35mm film, mostly with a Nikon F100 and a Pentax 17. The film stocks include Kodak Pro Image 100, Kodak ColorPlus, Kodak T-Max 400, Ilford HP5, Ilford Delta 3200, Agfa Vista and Fuji Provia.\n\nThe negatives have been scanned, and each photograph is titled with the film and camera it was taken on.",
			'35mm Film Photography: Nikon F100 and Pentax 17 | Wesley Brown',
			'35mm film photographs by Wesley Brown, shot on a Nikon F100 and Pentax 17 with Kodak, Ilford, Agfa and Fuji film. Each frame names its film stock.',
		),
	);
	foreach ( $words as $name => $set ) {
		list( $gallery, $page ) = wbt_setup_find_gallery( $name );
		if ( ! $gallery && 'Architechture' === $name ) {
			list( $gallery, $page ) = wbt_setup_find_gallery( 'Architecture' );
		}
		if ( ! $gallery ) {
			continue;
		}
		if ( '' === trim( (string) get_post_meta( $gallery, '_wbg_intro', true ) ) ) {
			update_post_meta( $gallery, '_wbg_intro', $set[0] );
		}
		if ( $page ) {
			wbt_seo_fill( $page, $set[1], $set[2] );
		}
	}
}

function wbt_setup_architecture() {
	list( $gallery, $page ) = wbt_setup_find_gallery( 'Architechture' );
	if ( $gallery ) {
		wp_update_post( array( 'ID' => $gallery, 'post_title' => 'Architecture' ) );
	}
	if ( $page && 'abandoned-2' === get_post_field( 'post_name', $page ) ) {
		wp_update_post( array( 'ID' => $page, 'post_title' => 'Architecture', 'post_name' => 'architecture' ) );
	}
	// The label in the menu was typed by hand.
	foreach ( get_nav_menu_locations() as $menu_id ) {
		foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
			if ( 'architechture' === strtolower( trim( $item->post_title ) ) ) {
				wp_update_post( array( 'ID' => $item->ID, 'post_title' => ( strtoupper( $item->post_title ) === $item->post_title ) ? 'ARCHITECTURE' : 'Architecture' ) );
			}
		}
	}
}

function wbt_setup_post_seo() {
	$posts = array(
		'exploring-browning-barracks-aldershot-a-last-look-before-redevelopment' => array(
			'Browning Barracks, Aldershot: A Last Look Before Redevelopment',
			'Urban exploration of Browning Barracks in Aldershot, the former depot of the Parachute Regiment, photographed before the site is redeveloped.',
			'Browning Barracks',
		),
		'exploring-abandoned-chapels-wales' => array(
			'Abandoned Chapels in Wales: A 1,000 Mile Urbex Road Trip',
			'A three-day, 1,000-mile urban exploration road trip across Wales, photographing abandoned chapels, churches, collieries and slate quarries.',
			'abandoned chapels in Wales',
		),
	);
	foreach ( $posts as $slug => $set ) {
		$post = get_page_by_path( $slug, OBJECT, 'post' );
		if ( $post ) {
			wbt_seo_fill( $post->ID, $set[0], $set[1], $set[2] );
		}
	}
}

/**
 * A Travel category and a Travel gallery, built from the travel posts.
 */
function wbt_setup_travel() {
	$slugs = array(
		'north-coast-500-scotland',
		'rome',
		'rotterdam-centraal-and-windmills-rotterdam',
		'antwerpen-centraal-railway-station-antwerp-belgium',
		'bangkok-pai-chiang-mai-and-chiang-rai-thailand',
		'northern-lights-tromso-norway-and-abisko-sweden',
	);
	$term  = term_exists( 'Travel', 'category' );
	if ( ! $term ) {
		$term = wp_insert_term( 'Travel', 'category', array( 'slug' => 'travel', 'description' => 'Travel photography and the stories behind it: cities, road trips and landscapes from the UK, Europe and further afield.' ) );
	}
	$travel = is_array( $term ) ? (int) $term['term_id'] : 0;
	$old    = get_category_by_slug( 'photography-blog' );
	$photos = array();
	foreach ( $slugs as $slug ) {
		$post = get_page_by_path( $slug, OBJECT, 'post' );
		if ( ! $post ) {
			continue;
		}
		if ( $travel ) {
			// Travel takes the place of the general "Photography Blog" label.
			$cats = wp_get_post_categories( $post->ID );
			if ( $old ) {
				$cats = array_diff( $cats, array( (int) $old->term_id ) );
			}
			wp_set_post_categories( $post->ID, array_values( array_unique( array_merge( $cats, array( $travel ) ) ) ) );
		}
		$photos = array_merge( $photos, wbt_content_photo_ids( $post->ID ) );
	}
	$photos = array_values( array_unique( $photos ) );

	if ( ! $photos || get_page_by_path( 'travel' ) || wbt_setup_find_gallery( 'Travel' )[0] ) {
		return;
	}
	$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Travel', 'post_name' => 'travel' ) );
	if ( ! $page || is_wp_error( $page ) ) {
		return;
	}
	$gallery = wp_insert_post( array( 'post_type' => 'wbg_gallery', 'post_status' => 'publish', 'post_title' => 'Travel' ) );
	if ( ! $gallery || is_wp_error( $gallery ) ) {
		return;
	}
	update_post_meta( $gallery, '_wbg_images', $photos );
	update_post_meta( $gallery, '_wbg_page_id', (int) $page );
	update_post_meta( $gallery, '_wbg_intro', "Travel photography from the trips in between: Rome, Thailand, the North Coast 500 in Scotland, the Northern Lights in Norway and Sweden, Rotterdam and Antwerp.\n\nEach set has its own write-up on the blog." );
	set_post_thumbnail( $page, $photos[0] );
	wbt_seo_fill( $page, 'Travel Photography: Rome, Thailand and Scotland | Wesley Brown', 'Travel photographs by Wesley Brown from Rome, Thailand, the North Coast 500, Tromsø and Abisko, Rotterdam and Antwerp.' );

	// Into the Photography menu, beside the other galleries.
	$places = get_nav_menu_locations();
	if ( ! empty( $places['primary'] ) ) {
		$parent = 0;
		$upper  = false;
		foreach ( (array) wp_get_nav_menu_items( $places['primary'] ) as $item ) {
			if ( 'landscapes' === strtolower( trim( $item->title ) ) ) {
				$parent = (int) $item->menu_item_parent;
				$upper  = strtoupper( $item->title ) === $item->title;
			}
		}
		wp_update_nav_menu_item(
			$places['primary'],
			0,
			array(
				'menu-item-title'     => $upper ? 'TRAVEL' : 'Travel',
				'menu-item-object'    => 'page',
				'menu-item-object-id' => (int) $page,
				'menu-item-type'      => 'post_type',
				'menu-item-parent-id' => $parent,
				'menu-item-status'    => 'publish',
			)
		);
	}
}

function wbt_setup_housekeeping() {
	// The hidden product behind every print is not a page for search engines.
	$product = (int) get_option( 'wbt_print_product', 0 );
	if ( $product ) {
		update_post_meta( $product, 'rank_math_robots', array( 'noindex' ) );
	}

	// The privacy policy was still WordPress's unfinished template.
	$policy = get_page_by_path( 'privacy-policy' );
	if ( ! $policy ) {
		$drafts = get_posts( array( 'post_type' => 'page', 'post_status' => 'draft', 'title' => 'Privacy Policy', 'posts_per_page' => 1 ) );
		$policy = $drafts ? $drafts[0] : null;
	}
	if ( $policy && 'draft' === $policy->post_status ) {
		wp_update_post(
			array(
				'ID'           => $policy->ID,
				'post_status'  => 'publish',
				'post_name'    => 'privacy-policy',
				'post_content' => wbt_privacy_text(),
			)
		);
		update_option( 'wp_page_for_privacy_policy', (int) $policy->ID );
	}
}

function wbt_privacy_text() {
	$contact = esc_url( home_url( '/contact/' ) );
	return '<p>This is the personal photography website of Wesley Brown. This page explains what information the site collects when you visit, get in touch or buy a print, and what is done with it.</p>'
		. '<h2>When you just look around</h2>'
		. '<p>The site uses Google Analytics to count visits and see which pages and photographs are looked at. This sets cookies in your browser and records things like the pages you view, the kind of device you use and roughly where in the world you are. It does not tell me who you are.</p>'
		. '<p>Like almost every website, the hosting company keeps server logs that include your IP address, for security and fault-finding.</p>'
		. '<h2>When you get in touch</h2>'
		. '<p>If you use the contact form, your name, email address and message are sent to me by email so that I can reply. I do not add you to a mailing list or pass your details to anyone else.</p>'
		. '<p>If you choose to sign up for email updates or allow notifications from this site, that is handled by Brevo, and you can unsubscribe or turn notifications off at any time.</p>'
		. '<h2>When you buy a print</h2>'
		. '<p>To take and send your order I need your name, email address, delivery address and what you ordered. Payment is handled by PayPal: your card or account details go to PayPal and are never seen or stored by this site. Order details are kept for as long as tax and accounting rules require.</p>'
		. '<p>Your name and address are shared only as far as is needed to print and deliver your order.</p>'
		. '<h2>Links to other sites</h2>'
		. '<p>The site links to Instagram and Facebook. Those sites have their own privacy policies once you follow a link.</p>'
		. '<h2>Your rights</h2>'
		. '<p>Under UK data protection law you can ask for a copy of the information held about you, ask for it to be corrected or deleted, or object to how it is used. To do any of these, <a href="' . $contact . '">get in touch</a>. If you are unhappy with the answer you can complain to the Information Commissioner\'s Office (ico.org.uk).</p>'
		. '<h2>Photographs</h2>'
		. '<p>All photographs on this site are © Wesley Brown. Please <a href="' . $contact . '">ask</a> before using them.</p>';
}

/**
 * Rank Math keeps a saved copy of each sitemap. Throw it away so the next
 * one is built with the renamed pages, the new ones and the gallery images.
 */
function wbt_setup_sitemap() {
	if ( class_exists( '\\RankMath\\Sitemap\\Cache' ) ) {
		\RankMath\Sitemap\Cache::invalidate_storage();
	}
}

/**
 * About a thousand photographs had their file recorded as a full path on a
 * server the site no longer lives on ("/home/sites/.../wp-content/uploads/
 * 2025/08/name.jpg"). WordPress expects the path from the uploads folder
 * ("2025/08/name.jpg"). With the old path the file looks missing, so those
 * photographs could not be renamed or described. Each is corrected only when
 * the file really is at the corrected place; the old value is kept.
 */
function wbt_setup_file_paths() {
	global $wpdb;
	$uploads = wp_get_upload_dir();
	$base    = trailingslashit( $uploads['basedir'] );
	$rows    = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE '/%'" );
	foreach ( $rows as $row ) {
		$at = strpos( $row->meta_value, '/wp-content/uploads/' );
		if ( false === $at ) {
			continue;
		}
		$relative = substr( $row->meta_value, $at + strlen( '/wp-content/uploads/' ) );
		if ( '' === $relative || ! file_exists( $base . $relative ) ) {
			continue;
		}
		update_post_meta( (int) $row->post_id, '_wbt_old_attached_file', $row->meta_value );
		update_post_meta( (int) $row->post_id, '_wp_attached_file', $relative );
		// The alt text tool set these aside as "file missing"; let it try again.
		delete_post_meta( (int) $row->post_id, '_wbt_alt_skip' );
		clean_post_cache( (int) $row->post_id );
	}
}

/**
 * Some alt text named the watermark as if it were a place ("... at
 * wesleybrown.co.uk"). Those are cleared so the alt text tool writes them
 * again.
 */
function wbt_setup_alt_watermark() {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attachment_image_alt' AND ( meta_value LIKE '%wesleybrown.co.uk%' OR meta_value LIKE '%unidentified building%' )" );
	foreach ( $ids as $id ) {
		delete_post_meta( (int) $id, '_wp_attachment_image_alt' );
	}
}
