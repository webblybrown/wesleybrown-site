<?php
/**
 * Gallery + slider settings and helpers.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings.
 *
 * @return array
 */
function wbg_default_settings() {
	return array(
		'gallery_layout' => 'masonry',
		'thumb_size'     => 'medium',
		'gap'            => 10,
		'show_titles'    => 1,
		'slider_count'   => 8,
		'slider_seconds' => 6,
		'slider_order'   => 'random',
		'slider_height'  => 100,
		'slider_titles'  => 1,
		'home_latest'    => 1,
		'latest_date'    => 'taken',
		'latest_days'    => 30,
		'instagram_url'  => '',
		'facebook_url'   => '',
		'follow_band'    => 1,
		'follow_header'  => 1,
		'follow_text'    => '',
		'home_tiles'     => 1,
		'home_posts'     => 1,
		'footer_text'    => '',
		'home_heading'     => '',
		'home_intro'       => '',
		'footer_statement' => '',
		'footer_cta'       => '',
		'contact_intro'    => '',
		'contact_email'    => '',
		'contact_show'     => 0,
		'contact_shortcode' => '',
		'openai_key'       => '',
		'openai_model'     => '',
	);
}

/**
 * Saved settings merged with defaults.
 *
 * @return array
 */
function wbg_get_settings() {
	$saved = get_option( 'wbg_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), wbg_default_settings() );
}

/**
 * An image's title, or '' when the title is only a file name / placeholder
 * (e.g. "WB_07355_stack copy", "watermarked-69e5...", "default").
 *
 * @param int $attachment_id Attachment ID.
 * @return string
 */
function wbg_nice_title( $attachment_id ) {
	$title = trim( (string) get_the_title( $attachment_id ) );
	if ( '' === $title || 'default' === strtolower( $title ) || 0 === stripos( $title, 'watermarked' ) ) {
		return '';
	}
	if ( preg_match( '/_|\d{4,}|^(img|dsc|dscf|dscn|pxl)\b/i', $title ) ) {
		return '';
	}
	return trim( preg_replace( '/\s+copy(\s*\d+)?$/i', '', $title ) );
}
