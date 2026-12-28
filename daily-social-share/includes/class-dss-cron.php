<?php
/**
 * The hourly job: keep the schedule topped up, send today's approved post,
 * and send the Sunday 8pm reminder.
 */

defined( 'ABSPATH' ) || exit;

class DSS_Cron {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( DSS_CRON_HOOK, array( __CLASS__, 'run' ) );
		add_action( 'dss_captions_burst', array( __CLASS__, 'burst' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Make sure the hourly job exists. It runs on the hour, so an 8pm email
	 * and a 9am post go out at those times rather than at a random minute.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( DSS_CRON_HOOK ) ) {
			wp_schedule_event( (int) ( ceil( time() / HOUR_IN_SECONDS ) * HOUR_IN_SECONDS ), 'hourly', DSS_CRON_HOOK );
		}
	}

	/**
	 * Hourly run.
	 */
	public static function run() {
		if ( get_transient( 'dss_cron_lock' ) ) {
			return;
		}
		set_transient( 'dss_cron_lock', 1, 10 * MINUTE_IN_SECONDS );
		update_option( 'dss_last_run', time(), false );

		try {
			DSS_Queue::reset_stale();
			DSS_Queue::mark_missed();
			self::maybe_post();
			DSS_Queue::fill();
			self::write_captions();
			self::maybe_send_reminder();
		} finally {
			delete_transient( 'dss_cron_lock' );
		}
	}

	/**
	 * Send today's post if it has been approved and the posting time has arrived.
	 * Nothing that is not approved is ever sent.
	 */
	private static function maybe_post() {
		$settings = dss_get_settings();
		if ( current_datetime()->format( 'H:i' ) < $settings['post_time'] ) {
			return;
		}

		$row = DSS_Queue::get_for_date( dss_today() );
		if ( ! $row ) {
			return;
		}
		// A post that reached one network but not the other is tried again
		// each hour for the rest of the day. It was approved, and only the
		// network that did not get it is sent to.
		$half_sent = 'failed' === $row->status && ( '' !== $row->fb_post_id || '' !== $row->ig_post_id );
		if ( 'approved' !== $row->status && ! $half_sent ) {
			return;
		}
		if ( $half_sent ) {
			DSS_Publisher::publish_row( $row );
			return; // the first failure has already been emailed
		}

		$result = DSS_Publisher::publish_row( $row );
		if ( is_wp_error( $result ) ) {
			wp_mail(
				dss_notify_email(),
				sprintf( '[%s] Today\'s social post did not go out', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				"Today's social post could not be sent.\n\nReason: " . $result->get_error_message() . "\n\nYou can retry it here:\n" . dss_schedule_url() . "\n"
			);
		}
	}

	/**
	 * Write captions for newly proposed posts (a few per run).
	 */
	/**
	 * After the schedule is rebuilt: write the posts a few at a time, a
	 * minute apart, until every day has one (or is flagged as needing a
	 * location).
	 */
	public static function burst() {
		$settings = dss_get_settings();
		if ( '' === $settings['openai_key'] || get_transient( 'dss_burst_lock' ) ) {
			return;
		}
		set_transient( 'dss_burst_lock', 1, 2 * MINUTE_IN_SECONDS );
		$stop = time() + 40;
		foreach ( DSS_Queue::needing_caption( 8 ) as $row ) {
			$result = DSS_AI::write_for_row( $row );
			if ( is_wp_error( $result ) && 'dss_needs_info' !== $result->get_error_code() ) {
				break; // the AI is unavailable: the hourly run carries on later
			}
			if ( time() > $stop ) {
				break;
			}
		}
		delete_transient( 'dss_burst_lock' );
		if ( DSS_Queue::needing_caption( 1 ) && ! wp_next_scheduled( 'dss_captions_burst' ) ) {
			wp_schedule_single_event( time() + 45, 'dss_captions_burst' );
		}
	}

	private static function write_captions() {
		$settings = dss_get_settings();
		if ( '' === $settings['openai_key'] ) {
			return;
		}
		foreach ( DSS_Queue::needing_caption( 3 ) as $row ) {
			$result = DSS_AI::write_for_row( $row );
			if ( is_wp_error( $result ) && 'dss_needs_info' !== $result->get_error_code() ) {
				break;
			}
		}
	}

	/**
	 * Weekly reminder: Sundays at 20:00 site time. If the site was not visited
	 * at that moment, it goes out on the next run instead of being lost.
	 */
	private static function maybe_send_reminder() {
		$settings = dss_get_settings();
		if ( ! $settings['email_enabled'] ) {
			return;
		}

		$now = current_datetime();
		$due = $now->setTime( 20, 0, 0 )->modify( '-' . (int) $now->format( 'w' ) . ' days' );
		if ( $due > $now ) {
			$due = $due->modify( '-7 days' );
		}

		if ( (int) get_option( 'dss_last_email_ts', 0 ) >= $due->getTimestamp() ) {
			return;
		}
		update_option( 'dss_last_email_ts', time(), false );

		$week_end = $now->modify( '+7 days' )->format( 'Y-m-d' );
		$waiting  = 0;
		$approved = 0;
		$failed   = 0;
		$lines    = array();

		foreach ( DSS_Queue::get_schedule() as $row ) {
			if ( $row->share_date > $week_end ) {
				continue;
			}
			if ( 'draft' === $row->status ) {
				$waiting++;
			} elseif ( 'approved' === $row->status ) {
				$approved++;
			} elseif ( 'failed' === $row->status ) {
				$failed++;
			}
			$lines[] = sprintf(
				'%s - %s - %s',
				dss_date_label( $row->share_date ),
				get_the_title( (int) $row->attachment_id ),
				DSS_Admin_Labels::status( $row->status )
			);
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = "Time to check this week's social posts for {$site}.\n\n";

		if ( empty( $lines ) ) {
			$body .= "Nothing is lined up. Tick \"Use on social sharing\" on some images in the Media Library to get started.\n\n";
		} else {
			$body .= sprintf( "Next 7 days: %d waiting for your approval, %d approved", $waiting, $approved );
			$body .= $failed ? sprintf( ", %d failed.\n\n", $failed ) : ".\n\n";
			$body .= "Posts only go out once you have approved them.\n\n";
			$body .= implode( "\n", $lines ) . "\n\n";
		}

		$body .= "Log in to review, edit and approve:\n" . dss_schedule_url() . "\n";

		wp_mail(
			dss_notify_email(),
			sprintf( '[%s] Your social posts for the week: %d to approve', $site, $waiting ),
			$body
		);
	}
}

/**
 * Status wording, shared by the admin screens and emails.
 */
class DSS_Admin_Labels {

	/**
	 * Human label for a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status( $status ) {
		$labels = array(
			'draft'    => __( 'Needs approval', 'daily-social-share' ),
			'approved' => __( 'Approved', 'daily-social-share' ),
			'posting'  => __( 'Sending', 'daily-social-share' ),
			'posted'   => __( 'Posted', 'daily-social-share' ),
			'failed'   => __( 'Failed', 'daily-social-share' ),
			'missed'   => __( 'Missed', 'daily-social-share' ),
			'skipped'  => __( 'Skipped', 'daily-social-share' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}
}
