<?php
/**
 * Wesley Brown theme.
 */

defined( 'ABSPATH' ) || exit;

define( 'WBT_VERSION', '4.5.0' );

/*
 * Galleries, the Envira import, favourites and the home slider are part of
 * the theme. (If the separate "WB Gallery" plugin is still active it is used
 * instead, to avoid loading the same code twice.)
 */
if ( ! class_exists( 'WBG_Galleries' ) ) {
	define( 'WBG_VERSION', WBT_VERSION );
	define( 'WBG_DIR', get_template_directory() . '/' );
	define( 'WBG_URL', get_template_directory_uri() . '/' );
	define( 'WBG_TYPE', 'wbg_gallery' );
	define( 'WBG_META_IMAGES', '_wbg_images' );
	define( 'WBG_META_FAV', '_wbg_favourite' );

	require_once WBG_DIR . 'inc/gallery-core.php';
	require_once WBG_DIR . 'inc/class-wbg-galleries.php';
	require_once WBG_DIR . 'inc/class-wbg-favourites.php';
	require_once WBG_DIR . 'inc/class-wbg-slider.php';
	require_once WBG_DIR . 'inc/class-wbg-admin.php';

	WBG_Galleries::init();
	WBG_Favourites::init();
	WBG_Slider::init();
	if ( is_admin() ) {
		WBG_Admin::init();
		require_once WBG_DIR . 'inc/class-wbg-assign.php';
		WBG_Assign::init();
	}
} else {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'The Wesley Brown theme already includes the galleries and slider. Please deactivate and delete the separate "WB Gallery" plugin.', 'wb-gallery' ) . '</p></div>';
		}
	);
}

require_once get_template_directory() . '/inc/template-tags.php';
require_once get_template_directory() . '/inc/search.php';
require_once get_template_directory() . '/inc/seo.php';
require_once get_template_directory() . '/inc/class-wbt-prints.php';
WBT_Prints::init();

if ( is_admin() ) {
	require_once get_template_directory() . '/inc/class-wbt-quickpost.php';
	WBT_Quickpost::init();
	require_once get_template_directory() . '/inc/class-wbt-alt.php';
	WBT_Alt::init();
	require_once get_template_directory() . '/inc/class-wbt-copies.php';
	WBT_Copies::init();
}

// Loaded on the public site too: it forwards the old addresses of renamed images.
require_once get_template_directory() . '/inc/class-wbt-rename.php';
WBT_Rename::init();

/**
 * One theme/gallery setting.
 *
 * @param string $key     Setting.
 * @param mixed  $default Fallback.
 * @return mixed
 */
function wbt_setting( $key, $default = '' ) {
	$settings = function_exists( 'wbg_get_settings' ) ? wbg_get_settings() : array();
	return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
}

/**
 * A text setting, falling back to the built-in wording when left empty.
 *
 * @param string $key Setting.
 * @return string
 */
function wbt_text( $key ) {
	$value    = trim( (string) wbt_setting( $key, '' ) );
	$defaults = wbt_default_texts();
	return '' !== $value ? $value : ( isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );
}

/**
 * Built-in wording, all editable in Galleries > Settings.
 *
 * @return array
 */
function wbt_default_texts() {
	$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	return array(
		'home_heading'     => 'Urban explorer, traveller, photographer.',
		'home_intro'       => 'I photograph abandoned places before they disappear, and the landscapes and cities I travel through to reach them.',
		'footer_statement' => 'Find beauty in decay.',
		'follow_text'      => 'New explores go up here first.',
		'footer_cta'       => 'A location to share, a print to order or a question about a photograph?',
		'contact_intro'    => 'Questions about a photograph, prints and licensing, a location worth seeing, or an idea for working together. I read everything and reply as soon as I am back from wherever I am.',
		'footer_text'      => sprintf( '© %1$s %2$s. All rights reserved. No unauthorised usage of images on this website. Please just ask!', gmdate( 'Y' ), $name ),
	);
}

/**
 * Default footer line (used as the placeholder on the settings screen).
 *
 * @return string
 */
function wbt_default_footer() {
	$defaults = wbt_default_texts();
	return $defaults['footer_text'];
}

/**
 * Theme setup.
 */
function wbt_setup() {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 96,
			'width'       => 96,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);

	register_nav_menus(
		array(
			'primary' => __( 'Main menu', 'wb-gallery' ),
			'social'  => __( 'Social links (footer)', 'wb-gallery' ),
		)
	);

	$GLOBALS['content_width'] = 1400;
}
add_action( 'after_setup_theme', 'wbt_setup' );

/**
 * Self-hosted fonts: no requests to other sites, and they load with the page.
 *
 * @return string
 */
function wbt_font_css() {
	$base = esc_url_raw( get_template_directory_uri() . '/assets/fonts/' );
	return "@font-face{font-family:'Archivo Black';font-style:normal;font-weight:400;font-display:swap;src:url('{$base}archivo-black.woff') format('woff');}"
		. "@font-face{font-family:'Bitter';font-style:normal;font-weight:100 900;font-display:swap;src:url('{$base}bitter.woff') format('woff');}"
		. "@font-face{font-family:'Bitter';font-style:italic;font-weight:100 900;font-display:swap;src:url('{$base}bitter-italic.woff') format('woff');}";
}

/**
 * Styles and scripts. No jQuery or other libraries on the public site.
 */
function wbt_assets() {
	wp_enqueue_style( 'wbt-style', get_stylesheet_uri(), array(), WBT_VERSION );
	wp_add_inline_style( 'wbt-style', wbt_font_css() );
	// The photograph viewer is loaded everywhere, for search results in the header.
	wp_enqueue_script( 'wbt-theme', get_template_directory_uri() . '/assets/theme.js', wp_script_is( 'wbg-front', 'registered' ) ? array( 'wbg-front' ) : array(), WBT_VERSION, true );
	wp_localize_script( 'wbt-theme', 'wbtSearch', array( 'url' => esc_url_raw( rest_url( 'wbt/v1/search' ) ) ) );
	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'wbt_assets', 20 );

/**
 * Head extras: font preloads and the browser bar colour.
 */
function wbt_head() {
	$fonts = get_template_directory_uri() . '/assets/fonts/';
	printf( '<link rel="preload" href="%s" as="font" type="font/woff" crossorigin />' . "\n", esc_url( $fonts . 'archivo-black.woff' ) );
	printf( '<link rel="preload" href="%s" as="font" type="font/woff" crossorigin />' . "\n", esc_url( $fonts . 'bitter.woff' ) );
	echo '<meta name="theme-color" content="#161412" />' . "\n";
	if ( wbt_logo_id() && ! has_site_icon() ) {
		printf( '<link rel="icon" href="%s" />' . "\n", esc_url( (string) wp_get_attachment_image_url( wbt_logo_id(), 'thumbnail' ) ) );
	}
}
add_action( 'wp_head', 'wbt_head', 2 );

/**
 * Was this page built with Elementor (and is Elementor switched on)?
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function wbt_is_elementor( $post_id ) {
	return did_action( 'elementor/loaded' ) && 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
}

/**
 * The gallery assigned to the current page, or 0.
 *
 * @return int
 */
function wbt_page_gallery() {
	return ( is_page() && class_exists( 'WBG_Galleries' ) ) ? WBG_Galleries::for_page( get_queried_object_id() ) : 0;
}

/**
 * The home page and gallery pages always use the theme's own templates, so
 * they look the same whether Elementor is switched on or off.
 *
 * @param string $template Template file WordPress is about to use.
 * @return string
 */
function wbt_force_templates( $template ) {
	if ( wbt_is_all_posts() ) {
		$own = locate_template( 'index.php' ); // every post, even where the home page is the posts page
	} elseif ( is_front_page() ) {
		$own = locate_template( 'front-page.php' );
	} elseif ( wbt_page_gallery() ) {
		$own = locate_template( 'page.php' );
	} elseif ( wbt_is_contact_page() ) {
		$own = locate_template( 'template-contact.php' );
	} elseif ( wbt_is_blog_page() ) {
		$own = locate_template( 'template-blog.php' );
	} else {
		$own = '';
	}
	return $own ? $own : $template;
}
add_filter( 'template_include', 'wbt_force_templates', 99999 );

/**
 * The image that leads the current page: a gallery's cover or a post's
 * featured image. The page takes its colour from it.
 *
 * @return int Attachment ID or 0.
 */
function wbt_lead_image() {
	static $lead = null;
	if ( null !== $lead ) {
		return $lead;
	}
	$lead    = 0;
	$gallery = wbt_page_gallery();
	if ( $gallery ) {
		$ids  = WBG_Galleries::get_images( $gallery );
		$lead = $ids ? (int) $ids[0] : 0;
	} elseif ( is_singular( 'post' ) && has_post_thumbnail() ) {
		$lead = (int) get_post_thumbnail_id();
	}
	return $lead;
}

/**
 * The dominant hue of an image, worked out once and remembered.
 *
 * @param int $attachment_id Attachment ID.
 * @return array|null [ hue 0-359, saturation 0-100 ]
 */
function wbt_image_tint( $attachment_id ) {
	$saved = get_post_meta( $attachment_id, '_wbt_tint', true );
	if ( is_string( $saved ) && '' !== $saved ) {
		$parts = array_map( 'intval', explode( ',', $saved ) );
		return ( 2 === count( $parts ) && $parts[0] >= 0 ) ? $parts : null;
	}

	$tint = null;
	$meta = wp_get_attachment_metadata( $attachment_id );
	$file = get_attached_file( $attachment_id );

	if ( $file && function_exists( 'imagecreatefromstring' ) && function_exists( 'imagecopyresampled' ) ) {
		foreach ( array( 'thumbnail', 'medium' ) as $size ) {
			if ( is_array( $meta ) && ! empty( $meta['sizes'][ $size ]['file'] ) ) {
				$small = trailingslashit( dirname( $file ) ) . $meta['sizes'][ $size ]['file'];
				if ( is_readable( $small ) ) {
					$file = $small;
					break;
				}
			}
		}
		if ( is_readable( $file ) && filesize( $file ) < 12 * MB_IN_BYTES ) {
			$tint = wbt_tint_from_data( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	update_post_meta( $attachment_id, '_wbt_tint', $tint ? implode( ',', $tint ) : '-1,0' );
	return $tint;
}

/**
 * Average colour of an image, weighted towards its colourful areas.
 *
 * @param string $data Raw image file contents.
 * @return array|null [ hue, saturation ]
 */
function wbt_tint_from_data( $data ) {
	$image = '' !== $data ? @imagecreatefromstring( $data ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( ! $image ) {
		return null;
	}

	$n     = 24;
	$small = imagecreatetruecolor( $n, $n );
	imagecopyresampled( $small, $image, 0, 0, 0, 0, $n, $n, imagesx( $image ), imagesy( $image ) );
	imagedestroy( $image );

	$sum = array( 0.0, 0.0, 0.0 );
	$tot = 0.0;
	for ( $x = 0; $x < $n; $x++ ) {
		for ( $y = 0; $y < $n; $y++ ) {
			$rgb = imagecolorat( $small, $x, $y );
			$r   = ( $rgb >> 16 ) & 255;
			$g   = ( $rgb >> 8 ) & 255;
			$b   = $rgb & 255;
			$w   = ( max( $r, $g, $b ) - min( $r, $g, $b ) ) / 255 + 0.05;
			$sum[0] += $r * $w;
			$sum[1] += $g * $w;
			$sum[2] += $b * $w;
			$tot    += $w;
		}
	}
	imagedestroy( $small );

	$r   = $sum[0] / $tot / 255;
	$g   = $sum[1] / $tot / 255;
	$b   = $sum[2] / $tot / 255;
	$max = max( $r, $g, $b );
	$min = min( $r, $g, $b );
	$d   = $max - $min;
	if ( $d < 0.02 ) {
		return null;
	}

	$l = ( $max + $min ) / 2;
	$s = $d / ( 1 - abs( 2 * $l - 1 ) );
	if ( $max === $r ) {
		$h = fmod( ( $g - $b ) / $d, 6 );
	} elseif ( $max === $g ) {
		$h = ( $b - $r ) / $d + 2;
	} else {
		$h = ( $r - $g ) / $d + 4;
	}
	$h = (int) round( $h * 60 );
	if ( $h < 0 ) {
		$h += 360;
	}

	return array( $h % 360, (int) round( min( 1, $s ) * 100 ) );
}

/**
 * Inline style for <html>: tints the page with its lead image's colour.
 *
 * @return string
 */
function wbt_tint_style() {
	$lead = wbt_lead_image();
	$tint = $lead ? wbt_image_tint( $lead ) : null;
	if ( ! $tint ) {
		return '';
	}
	return sprintf( ' style="--h:%1$d;--s:%2$d%%"', $tint[0], max( 6, min( 24, (int) round( $tint[1] * 0.5 ) ) ) );
}

/**
 * Body classes.
 *
 * @param array $classes Classes.
 * @return array
 */
function wbt_body_class( $classes ) {
	if ( is_front_page() ) {
		$classes[] = 'has-hero';
	}
	return $classes;
}
add_filter( 'body_class', 'wbt_body_class' );

/**
 * A gallery's page gets the gallery cover as its featured image when it has
 * none, so search engines and social shares show a real photograph.
 *
 * @param int $gallery_id Gallery ID.
 */
function wbt_sync_page_thumbnail( $gallery_id ) {
	if ( ! class_exists( 'WBG_Galleries' ) ) {
		return;
	}
	$page_id = (int) get_post_meta( $gallery_id, '_wbg_page_id', true );
	$ids     = WBG_Galleries::get_images( $gallery_id );
	if ( $page_id && $ids && ! has_post_thumbnail( $page_id ) ) {
		set_post_thumbnail( $page_id, $ids[0] );
	}
}
add_action( 'save_post_wbg_gallery', 'wbt_sync_page_thumbnail', 20 );
add_action( 'wbg_gallery_imported', 'wbt_sync_page_thumbnail' );

/**
 * Menu items that point at a gallery page carry that gallery's cover, so the
 * drop-down shows the photographs rather than a list of words.
 *
 * @param string   $title Item title.
 * @param WP_Post  $item  Menu item.
 * @param stdClass $args  Menu arguments.
 * @param int      $depth Depth.
 * @return string
 */
function wbt_menu_cover( $title, $item, $args, $depth ) {
	if ( ! $depth || empty( $args->theme_location ) || 'primary' !== $args->theme_location || 'page' !== $item->object || ! class_exists( 'WBG_Galleries' ) ) {
		return $title;
	}
	$gallery = WBG_Galleries::for_page( (int) $item->object_id );
	$ids     = $gallery ? WBG_Galleries::get_images( $gallery ) : array();
	if ( empty( $ids ) ) {
		return $title;
	}
	$image = wp_get_attachment_image(
		$ids[0],
		'medium',
		false,
		array(
			'alt'     => '',
			'loading' => 'lazy',
			'sizes'   => '170px',
		)
	);
	return '<span class="menu-cover">' . $image . '</span><span class="menu-label">' . $title . '</span>';
}
add_filter( 'nav_menu_item_title', 'wbt_menu_cover', 10, 4 );

/**
 * The site logo. Themes each keep their own logo setting, so when this theme
 * has none it uses the logo uploaded for a previous theme, then the site icon.
 *
 * @return int Attachment ID or 0.
 */
function wbt_logo_id() {
	static $logo = null;
	if ( null !== $logo ) {
		return $logo;
	}

	$logo = (int) get_theme_mod( 'custom_logo' );
	if ( $logo && wp_attachment_is_image( $logo ) ) {
		return $logo;
	}

	global $wpdb;
	$logo = 0;
	$rows = $wpdb->get_col( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'theme\\_mods\\_%' ORDER BY option_id DESC LIMIT 20" );
	foreach ( $rows as $row ) {
		$mods = maybe_unserialize( $row );
		if ( is_array( $mods ) && ! empty( $mods['custom_logo'] ) && wp_attachment_is_image( (int) $mods['custom_logo'] ) ) {
			$logo = (int) $mods['custom_logo'];
			break;
		}
	}

	if ( ! $logo && get_option( 'site_icon' ) && wp_attachment_is_image( (int) get_option( 'site_icon' ) ) ) {
		$logo = (int) get_option( 'site_icon' );
	}
	return $logo;
}

/**
 * On switching to this theme, carry the previous theme's logo across so it
 * also shows in Customize > Site Identity.
 */
function wbt_adopt_logo() {
	if ( ! get_theme_mod( 'custom_logo' ) && wbt_logo_id() ) {
		set_theme_mod( 'custom_logo', wbt_logo_id() );
	}
}
add_action( 'after_switch_theme', 'wbt_adopt_logo' );

/**
 * Is this the contact page? (The "Contact" template, or a page whose address
 * is /contact/, /contact-me/ or /contact-us/.)
 *
 * @return bool
 */
function wbt_is_contact_page() {
	if ( ! is_page() ) {
		return false;
	}
	$page = get_queried_object();
	return $page && ( 'template-contact.php' === get_page_template_slug( $page->ID ) || in_array( $page->post_name, array( 'contact', 'contact-me', 'contact-us', 'get-in-touch' ), true ) );
}

/**
 * The menu item that leads to the contact page is drawn as a button.
 *
 * @param array   $classes Classes.
 * @param WP_Post $item    Menu item.
 * @param object  $args    Menu arguments.
 * @param int     $depth   Depth.
 * @return array
 */
function wbt_menu_cta( $classes, $item, $args, $depth ) {
	if ( ! $depth && ! empty( $args->theme_location ) && 'primary' === $args->theme_location && preg_match( '#/(contact|contact-me|contact-us|get-in-touch)/?$#', (string) $item->url ) ) {
		$classes[] = 'is-cta';
	}
	return $classes;
}
add_filter( 'nav_menu_css_class', 'wbt_menu_cta', 10, 4 );

/**
 * The contact page's address, if there is one.
 *
 * @return string
 */
function wbt_contact_url() {
	foreach ( array( 'contact', 'contact-me', 'contact-us', 'get-in-touch' ) as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			return (string) get_permalink( $page );
		}
	}
	return '';
}

/**
 * The theme's own contact form: sends the message by email.
 * Spam is kept out with a hidden trap field and a check that a person took
 * a few seconds to write, rather than a puzzle for visitors to solve.
 */
function wbt_handle_contact() {
	$back = wp_get_referer() ? wp_get_referer() : home_url( '/' );
	$back = remove_query_arg( 'sent', $back );

	$name    = isset( $_POST['wbt_name'] ) ? sanitize_text_field( wp_unslash( $_POST['wbt_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$email   = isset( $_POST['wbt_email'] ) ? sanitize_email( wp_unslash( $_POST['wbt_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$message = isset( $_POST['wbt_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wbt_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$trap    = isset( $_POST['website'] ) ? (string) wp_unslash( $_POST['website'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
	$started = isset( $_POST['wbt_t'] ) ? (int) $_POST['wbt_t'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$elapsed = $started ? ( time() - (int) floor( $started / 1000 ) ) : 0;

	// A filled trap or an instant submission is a robot: pretend it worked.
	if ( '' !== $trap || ! $started || $elapsed < 3 || $elapsed > DAY_IN_SECONDS ) {
		wp_safe_redirect( add_query_arg( 'sent', '1', $back ) . '#contact-form' );
		exit;
	}

	if ( '' === $name || ! is_email( $email ) || strlen( $message ) < 5 || strlen( $message ) > 8000 ) {
		wp_safe_redirect( add_query_arg( 'sent', '0', $back ) . '#contact-form' );
		exit;
	}

	$to   = is_email( wbt_setting( 'contact_email', '' ) ) ? wbt_setting( 'contact_email', '' ) : get_option( 'admin_email' );
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$sent = wp_mail(
		$to,
		sprintf( '[%1$s] Message from %2$s', $site, $name ),
		"Name: {$name}\nEmail: {$email}\n\n{$message}\n",
		array( 'Reply-To: ' . $name . ' <' . $email . '>' )
	);

	wp_safe_redirect( add_query_arg( 'sent', $sent ? '1' : '0', $back ) . '#contact-form' );
	exit;
}
add_action( 'admin_post_nopriv_wbt_contact', 'wbt_handle_contact' );
add_action( 'admin_post_wbt_contact', 'wbt_handle_contact' );

/**
 * Lists of posts (blog, categories, tags, search) only ever show published
 * posts. WordPress would otherwise add private posts to these lists for a
 * logged-in administrator, which makes the site look different from what
 * visitors see. A private post can still be opened directly by its author.
 *
 * @param WP_Query $query Query.
 */
function wbt_published_only( $query ) {
	if ( is_admin() || ! $query->is_main_query() || $query->is_singular() ) {
		return;
	}
	if ( $query->is_home() || $query->is_archive() || $query->is_search() ) {
		$query->set( 'post_status', 'publish' );
	}
}
add_action( 'pre_get_posts', 'wbt_published_only' );

/**
 * The "earlier / later" links under a post skip private posts too.
 *
 * @param string $where SQL condition.
 * @return string
 */
function wbt_adjacent_published_only( $where ) {
	return str_replace( " OR p.post_status = 'private'", '', $where );
}
add_filter( 'get_previous_post_where', 'wbt_adjacent_published_only' );
add_filter( 'get_next_post_where', 'wbt_adjacent_published_only' );

/**
 * The page that lists every post, whatever its category.
 *
 * It is the "Posts page" chosen in Settings > Reading if there is one;
 * otherwise a page whose address is /blog/, /explores/, /reports/ or
 * /journal/ is used, and the theme fills it with the posts.
 *
 * @return int Page ID or 0.
 */
function wbt_blog_page_id() {
	static $id = null;
	if ( null !== $id ) {
		return $id;
	}
	$id = (int) get_option( 'page_for_posts' );
	if ( $id && 'publish' === get_post_status( $id ) ) {
		return $id;
	}
	$id = 0;
	foreach ( array( 'blog', 'explores', 'reports', 'journal' ) as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			$id = (int) $page->ID;
			break;
		}
	}
	return $id;
}

/**
 * Address of the all-posts page ('' if there is none yet).
 *
 * @return string
 */
function wbt_blog_url() {
	$id = wbt_blog_page_id();
	if ( $id ) {
		return (string) get_permalink( $id );
	}
	// No blog page has been made: the theme's own "every post" address.
	return get_option( 'permalink_structure' ) ? home_url( user_trailingslashit( 'blog' ) ) : add_query_arg( 'wbt_blog', '1', home_url( '/' ) );
}

/**
 * /blog/ lists every post, without a page having to be made for it. Used
 * only while the site has no blog page of its own.
 */
function wbt_blog_route() {
	add_rewrite_tag( '%wbt_blog%', '1' );
	if ( ! wbt_blog_page_id() ) {
		add_rewrite_rule( '^blog/?$', 'index.php?wbt_blog=1', 'top' );
		add_rewrite_rule( '^blog/page/([0-9]+)/?$', 'index.php?wbt_blog=1&paged=$matches[1]', 'top' );
	}
	// The addresses are registered once per theme version.
	if ( get_option( 'wbt_routes_version' ) !== WBT_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'wbt_routes_version', WBT_VERSION );
	}
}
add_action( 'init', 'wbt_blog_route', 20 );

/**
 * Is this the theme's own "every post" page?
 *
 * @return bool
 */
function wbt_is_all_posts() {
	return is_home() && '1' === (string) get_query_var( 'wbt_blog' );
}

/**
 * Its title in the browser tab and search results.
 *
 * @param array $parts Title parts.
 * @return array
 */
function wbt_all_posts_title( $parts ) {
	if ( wbt_is_all_posts() ) {
		$parts['title'] = __( 'Blog', 'wb-gallery' );
		unset( $parts['tagline'] );
		$parts['site'] = get_bloginfo( 'name' );
	}
	return $parts;
}
add_filter( 'document_title_parts', 'wbt_all_posts_title' );

/**
 * A menu item called "Blog" that points at one category goes to every post
 * instead: the categories are a tap away in the filter on that page.
 *
 * @param array $items Menu items.
 * @return array
 */
function wbt_blog_menu_item( $items ) {
	$all = wbt_blog_url();
	foreach ( $items as $item ) {
		if ( 'taxonomy' === $item->type && 'category' === $item->object && preg_match( '/^\s*(the\s+)?blog\s*$/i', wp_strip_all_tags( $item->title ) ) ) {
			$item->url = $all;
			if ( wbt_is_all_posts() || is_category() || is_singular( 'post' ) ) {
				$item->classes[] = 'current-menu-item';
			}
		}
	}
	return $items;
}
add_filter( 'wp_nav_menu_objects', 'wbt_blog_menu_item' );

/**
 * Is this a page the theme should fill with every post? (The "Blog (all
 * posts)" template, or the detected blog page when no Posts page is set.)
 *
 * @return bool
 */
function wbt_is_blog_page() {
	if ( ! is_page() ) {
		return false;
	}
	$page = get_queried_object_id();
	return 'template-blog.php' === get_page_template_slug( $page ) || ( ! (int) get_option( 'page_for_posts' ) && wbt_blog_page_id() === $page );
}
