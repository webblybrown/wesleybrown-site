<?php
/**
 * Plugin Name:       Daily Social Share
 * Description:       Shares one approved image a day from the media library to Facebook and Instagram, with AI-written captions, a 30-day schedule you can edit and reorder, and a weekly reminder email.
 * Version:           2.2.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       daily-social-share
 */

defined( 'ABSPATH' ) || exit;

define( 'DSS_VERSION', '2.2.2' );
define( 'DSS_DIR', plugin_dir_path( __FILE__ ) );
define( 'DSS_URL', plugin_dir_url( __FILE__ ) );
define( 'DSS_META_SHARE', '_dss_share' );
define( 'DSS_CRON_HOOK', 'dss_hourly_event' );

require_once DSS_DIR . 'includes/class-dss-queue.php';
require_once DSS_DIR . 'includes/class-dss-media.php';
require_once DSS_DIR . 'includes/class-dss-ai.php';
require_once DSS_DIR . 'includes/class-dss-publisher.php';
require_once DSS_DIR . 'includes/class-dss-cron.php';
require_once DSS_DIR . 'includes/class-dss-admin.php';

/**
 * Default settings.
 *
 * @return array
 */
function dss_default_settings() {
	return array(
		'openai_key'    => '',
		'openai_model'  => 'gpt-5.6',
		'use_vision'    => 1,
		'title_mode'    => 'subject',
		'ig_fit'        => 'border_dark',
		'brand_voice'   => '',
		'hashtag_count' => 8,
		'fb_enabled'    => 1,
		'ig_enabled'    => 1,
		'fb_page_id'    => '',
		'ig_user_id'    => '',
		'ig_username'   => '',
		'meta_token'    => '',
		'fb_app_id'     => '',
		'fb_app_secret' => '',
		'graph_version' => 'v25.0',
		'footer'        => '',
		'post_time'     => '09:00',
		'days_ahead'    => 30,
		'email_enabled' => 1,
		'email_to'      => '',
	);
}

/**
 * Saved settings merged with defaults.
 *
 * @return array
 */
function dss_get_settings() {
	$saved    = get_option( 'dss_settings', array() );
	$saved    = is_array( $saved ) ? $saved : array();
	$settings = wp_parse_args( $saved, dss_default_settings() );
	if ( ! isset( $saved['footer'] ) && ! empty( $saved['footer_fb'] ) ) {
		// Carried over from version 1.1/1.2, which had a box per network.
		$settings['footer'] = (string) $saved['footer_fb'];
	}
	unset( $settings['footer_fb'], $settings['footer_ig'] );
	if ( ! isset( $saved['footer'] ) && '' === $settings['footer'] ) {
		$settings['footer'] = dss_default_footer( $settings );
	}
	return $settings;
}

/**
 * Starting text for the "Add to every post" box: the website address.
 *
 * @param array $settings Settings (unused, kept for older callers).
 * @return string
 */
function dss_default_footer( $settings = array() ) {
	return 'See more: ' . home_url( '/' );
}

/**
 * Runs once after the plugin files are replaced with a newer version.
 *
 * @param string|false $from Version being upgraded from.
 */
function dss_upgrade( $from ) {
	DSS_Queue::install();

	$settings = dss_get_settings();

	if ( $from && version_compare( $from, '1.5.1', '<' ) ) {
		// Post to both Facebook and Instagram directly.
		$settings['fb_enabled'] = 1;
		$settings['ig_enabled'] = 1;

		// No links saved yet: start with the website and connected accounts.
		if ( '' === trim( $settings['footer'] ) ) {
			if ( '' === $settings['ig_username'] ) {
				$connection = DSS_Publisher::check_connection();
				if ( ! is_wp_error( $connection ) && '' !== $connection['ig_username'] ) {
					$settings['ig_username'] = $connection['ig_username'];
				}
			}
			$settings['footer'] = dss_default_footer( $settings );
		}

		update_option( 'dss_settings', $settings, false );
	}

	if ( $from && version_compare( $from, '1.5.3', '<' ) ) {
		// Website only: drop the auto-added Instagram / Facebook lines.
		$old_footer = trim( str_replace( "\r\n", "\n", $settings['footer'] ) );
		$lines      = array();
		foreach ( explode( "\n", $old_footer ) as $line ) {
			if ( ! preg_match( '#^(Instagram|Facebook): https://www\.(instagram|facebook)\.com/#', trim( $line ) ) ) {
				$lines[] = $line;
			}
		}
		$new_footer = trim( implode( "\n", $lines ) );
		if ( $new_footer !== $old_footer ) {
			$settings['footer'] = $new_footer;
			update_option( 'dss_settings', $settings, false );
			DSS_Queue::apply_footer( $old_footer, $new_footer );
		}
	}

	if ( $from && version_compare( $from, '1.6.0', '<' ) && 14 === (int) $settings['days_ahead'] ) {
		// Plan 30 days ahead instead of 14.
		$settings['days_ahead'] = 30;
		update_option( 'dss_settings', $settings, false );
	}

	// Posts already on the schedule get the links too.
	DSS_Queue::apply_footer( '', $settings['footer'] );

	if ( $from && version_compare( $from, '2.0.0', '<' ) ) {
		// Posts are now about the place (location, date, country, history),
		// so every planned post is thrown away and written again, from the
		// whole catalogue. Film-stock titles are no longer offered.
		DSS_Queue::follow_removed_copies();
		foreach ( DSS_Queue::shareable_ids() as $id ) {
			if ( get_post_meta( $id, '_dss_auto_done', true ) && ! DSS_Media::is_good( $id ) ) {
				delete_post_meta( $id, DSS_META_SHARE );
			}
		}
		DSS_Queue::rebuild();
	}
}

/**
 * Today's date (Y-m-d) in the site timezone.
 *
 * @return string
 */
function dss_today() {
	return wp_date( 'Y-m-d' );
}

/**
 * Human label for a Y-m-d date, e.g. "Thu 19 Nov".
 *
 * @param string $ymd Date.
 * @return string
 */
function dss_date_label( $ymd ) {
	$dt = date_create_immutable( $ymd . ' 12:00:00', wp_timezone() );
	return $dt ? wp_date( 'D j M', $dt->getTimestamp() ) : $ymd;
}

/**
 * Address used for the weekly reminder and failure alerts.
 *
 * @return string
 */
function dss_notify_email() {
	$settings = dss_get_settings();
	return is_email( $settings['email_to'] ) ? $settings['email_to'] : get_option( 'admin_email' );
}

/**
 * URL of the schedule screen.
 *
 * @return string
 */
function dss_schedule_url() {
	return admin_url( 'admin.php?page=dss-schedule' );
}

/**
 * Activation: create the table, start the hourly job.
 */
function dss_activate() {
	DSS_Queue::install();
	DSS_Cron::schedule();
	if ( ! get_option( 'dss_last_email_ts' ) ) {
		// Stops a reminder being sent the moment the plugin is switched on.
		update_option( 'dss_last_email_ts', time(), false );
	}
}
register_activation_hook( __FILE__, 'dss_activate' );

/**
 * Deactivation: stop the hourly job (data is kept).
 */
function dss_deactivate() {
	wp_clear_scheduled_hook( DSS_CRON_HOOK );
}
register_deactivation_hook( __FILE__, 'dss_deactivate' );

/**
 * Boot.
 */
function dss_boot() {
	$installed = get_option( 'dss_db_version' );
	if ( DSS_VERSION !== $installed ) {
		dss_upgrade( $installed );
	}
	DSS_Media::init();
	DSS_Cron::init();
	if ( is_admin() ) {
		DSS_Admin::init();
	}
}
add_action( 'plugins_loaded', 'dss_boot' );
