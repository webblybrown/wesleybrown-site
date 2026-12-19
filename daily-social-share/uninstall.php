<?php
/**
 * Removes everything when the plugin is deleted from the Plugins screen.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}dss_queue" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

delete_option( 'dss_settings' );
delete_option( 'dss_db_version' );
delete_option( 'dss_last_email_ts' );
delete_transient( 'dss_cron_lock' );
delete_post_meta_by_key( '_dss_share' );
wp_clear_scheduled_hook( 'dss_hourly_event' );
