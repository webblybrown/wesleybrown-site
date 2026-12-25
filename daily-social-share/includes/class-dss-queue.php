<?php
/**
 * The schedule: one row per planned/sent post, plus the image rotation.
 *
 * Statuses:
 *   draft    - proposed, waiting for approval (never posted)
 *   approved - approved by a person, will post on its date
 *   posting  - being sent right now
 *   posted   - sent
 *   failed   - sending failed (stays on the schedule so it can be retried)
 *   missed   - its date passed without it being approved/sent
 *   skipped  - the user asked for a different image
 */

defined( 'ABSPATH' ) || exit;

class DSS_Queue {

	const VISIBLE  = "'draft','approved','failed','posting','posted'";
	const EDITABLE = "'draft','approved','failed'";

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'dss_queue';
	}

	/**
	 * Create / upgrade the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attachment_id bigint(20) unsigned NOT NULL,
			share_date date NOT NULL,
			caption longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'draft',
			fb_post_id varchar(100) NOT NULL DEFAULT '',
			ig_post_id varchar(100) NOT NULL DEFAULT '',
			networks varchar(20) NOT NULL DEFAULT '',
			error_message text NOT NULL,
			posted_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY share_date (share_date),
			KEY status (status),
			KEY attachment_id (attachment_id)
		) {$charset};"
		);

		update_option( 'dss_db_version', DSS_VERSION, false );
	}

	/**
	 * One row.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	/**
	 * Where posts go: the networks switched on in Settings.
	 *
	 * @param object $row      Schedule row.
	 * @param array  $settings Settings.
	 * @return string[] Any of 'fb', 'ig'.
	 */
	public static function row_networks( $row, $settings ) {
		$enabled = array();
		if ( $settings['fb_enabled'] ) {
			$enabled[] = 'fb';
		}
		if ( $settings['ig_enabled'] ) {
			$enabled[] = 'ig';
		}
		return $enabled;
	}

	/**
	 * Posts that reached every network still switched on are finished, even if
	 * a network that has since been switched off failed.
	 */
	public static function settle_sent() {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'posted', error_message = '', posted_at = %s, updated_at = %s WHERE status = 'failed' AND ig_post_id <> ''",
				current_time( 'mysql', true ),
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Is this row still editable (not sent, not in progress)?
	 *
	 * @param object|null $row Row.
	 * @return bool
	 */
	public static function is_editable( $row ) {
		return $row && in_array( $row->status, array( 'draft', 'approved', 'failed' ), true );
	}

	/**
	 * The most recent posts that reached Facebook, newest first.
	 *
	 * @param int $limit How many.
	 * @return array
	 */
	public static function get_recent( $limit = 7 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . " WHERE fb_post_id <> '' ORDER BY share_date DESC, id DESC LIMIT %d",
				(int) $limit
			)
		);
	}

	/**
	 * Everything on the schedule from today onwards.
	 *
	 * @return array
	 */
	public static function get_schedule() {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE share_date >= %s AND status IN (' . self::VISIBLE . ') ORDER BY share_date ASC, id ASC',
				dss_today()
			)
		);
	}

	/**
	 * The live row for a date, if any.
	 *
	 * @param string $date       Y-m-d.
	 * @param int    $exclude_id Row to ignore.
	 * @return object|null
	 */
	public static function get_for_date( $date, $exclude_id = 0 ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE share_date = %s AND id <> %d AND status IN (' . self::VISIBLE . ') ORDER BY id ASC LIMIT 1',
				$date,
				$exclude_id
			)
		);
	}

	/**
	 * Update a row.
	 *
	 * @param int   $id   Row ID.
	 * @param array $data Columns.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql', true );
		$wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * IDs of every image ticked for social sharing, oldest upload first.
	 *
	 * @return int[]
	 */
	public static function shareable_ids() {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => DSS_META_SHARE,
				'meta_value'     => '1',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Top the schedule up so every day in the window has a proposed post.
	 * Images are picked least-recently-used first, so the library rotates.
	 *
	 * @return int Number of rows created.
	 */
	public static function fill() {
		global $wpdb;

		$settings = dss_get_settings();
		$days     = max( 1, min( 60, (int) $settings['days_ahead'] ) );
		$ids      = self::shareable_ids();
		if ( empty( $ids ) ) {
			return 0;
		}
		// Photographs that have never been used are all equally due: take
		// them in no particular order, so the days draw on the whole
		// catalogue and not one upload after the next.
		shuffle( $ids );

		$table = self::table();
		$today = dss_today();

		$taken = array_flip(
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT share_date FROM {$table} WHERE share_date >= %s AND status IN (" . self::VISIBLE . ')',
					$today
				)
			)
		);

		// When was each image last used (or planned, skipped or missed)?
		$last_use = array();
		foreach ( $wpdb->get_results( "SELECT attachment_id, MAX(share_date) AS last_date FROM {$table} GROUP BY attachment_id" ) as $r ) {
			$last_use[ (int) $r->attachment_id ] = $r->last_date;
		}

		$start   = new DateTimeImmutable( $today, wp_timezone() );
		$now     = current_time( 'mysql', true );
		$created = 0;

		for ( $i = 0; $i < $days; $i++ ) {
			$date = $start->modify( "+{$i} days" )->format( 'Y-m-d' );
			if ( isset( $taken[ $date ] ) ) {
				continue;
			}

			$pick     = 0;
			$pick_key = null;
			foreach ( $ids as $id ) {
				$key = isset( $last_use[ $id ] ) ? $last_use[ $id ] : '0000-00-00';
				if ( null === $pick_key || $key < $pick_key ) {
					$pick     = $id;
					$pick_key = $key;
				}
			}
			if ( ! $pick ) {
				break;
			}

			$wpdb->insert(
				$table,
				array(
					'attachment_id' => $pick,
					'share_date'    => $date,
					'caption'       => '',
					'status'        => 'draft',
					'error_message' => '',
					'created_at'    => $now,
					'updated_at'    => $now,
				)
			);

			if ( ! isset( $last_use[ $pick ] ) || $date > $last_use[ $pick ] ) {
				$last_use[ $pick ] = $date;
			}
			$created++;
		}

		self::bring_in_new( $ids );

		return $created;
	}

	/**
	 * Newly ticked images should not wait for the end of the schedule. Each one
	 * takes the place of an unapproved post whose image already appears earlier
	 * in the schedule (a repeat). Approved and sent posts are never touched.
	 *
	 * @param int[] $ids Every image ticked for sharing.
	 */
	private static function bring_in_new( array $ids ) {
		global $wpdb;

		$used = array_map( 'intval', $wpdb->get_col( 'SELECT DISTINCT attachment_id FROM ' . self::table() ) );
		$new  = array_values( array_diff( $ids, $used ) );
		if ( empty( $new ) ) {
			return;
		}

		$seen = array();
		foreach ( self::get_schedule() as $row ) {
			$attachment_id = (int) $row->attachment_id;

			if ( 'draft' === $row->status && isset( $seen[ $attachment_id ] ) ) {
				$attachment_id = array_shift( $new );
				self::update(
					$row->id,
					array(
						'attachment_id' => $attachment_id,
						'caption'       => '',
						'error_message' => '',
					)
				);
			}

			$seen[ $attachment_id ] = true;
			if ( empty( $new ) ) {
				break;
			}
		}
	}

	/**
	 * Anything unsent whose date has passed drops off the schedule.
	 */
	public static function mark_missed() {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'missed', updated_at = %s WHERE share_date < %s AND status IN ('draft','approved','failed','posting')",
				current_time( 'mysql', true ),
				dss_today()
			)
		);
	}

	/**
	 * A send that was interrupted is flagged as failed so it can be looked at.
	 */
	public static function reset_stale() {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'failed', error_message = %s WHERE status = 'posting' AND updated_at < %s",
				__( 'Posting was interrupted. Check Facebook and Instagram before retrying.', 'daily-social-share' ),
				gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS )
			)
		);
	}

	/**
	 * Atomically take a row for sending, so it can never be sent twice.
	 *
	 * @param int $id Row ID.
	 * @return bool
	 */
	public static function claim( $id ) {
		global $wpdb;
		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'posting', updated_at = %s WHERE id = %d AND status IN ('approved','failed')",
				current_time( 'mysql', true ),
				$id
			)
		);
		return 1 === (int) $changed;
	}

	/**
	 * Approve every proposed post that already has a caption.
	 *
	 * @return int Rows approved.
	 */
	public static function approve_all() {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET status = 'approved', updated_at = %s WHERE share_date >= %s AND status = 'draft' AND caption <> ''",
				current_time( 'mysql', true ),
				dss_today()
			)
		);
	}

	/**
	 * Proposed posts that still need a caption written.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function needing_caption( $limit = 3 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT q.* FROM ' . self::table() . " q LEFT JOIN {$wpdb->postmeta} n ON n.post_id = q.attachment_id AND n.meta_key = '_dss_needs_info' WHERE q.share_date >= %s AND q.status = 'draft' AND q.caption = '' AND n.meta_id IS NULL ORDER BY q.share_date ASC LIMIT %d",
				dss_today(),
				$limit
			)
		);
	}

	/**
	 * Throw away every planned post that has not gone out (approved ones
	 * too) and plan the days again from the whole catalogue. Everything
	 * comes back as "needs approval".
	 *
	 * @return int Days planned.
	 */
	public static function rebuild() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE share_date >= %s AND status IN (' . self::EDITABLE . ')', dss_today() ) );
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_dss_needs_info'" );
		$made = self::fill();
		if ( ! wp_next_scheduled( 'dss_captions_burst' ) ) {
			wp_schedule_single_event( time() + 5, 'dss_captions_burst' );
		}
		return $made;
	}

	/**
	 * Posts for photographs that were removed as repeat copies are handed to
	 * the copy that was kept, so the rotation still knows it has been used.
	 */
	public static function follow_removed_copies() {
		global $wpdb;
		$list = WP_CONTENT_DIR . '/wbt-removed-copies/list.csv';
		if ( ! is_readable( $list ) ) {
			return;
		}
		foreach ( file( $list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
			if ( preg_match( '/^(\d+),.*,kept:(\d+),/', $line, $m ) ) {
				$wpdb->update( self::table(), array( 'attachment_id' => (int) $m[2] ), array( 'attachment_id' => (int) $m[1] ) );
			}
		}
	}

	/**
	 * Put the editable posts in a new order. The dates stay where they are;
	 * the posts move between them.
	 *
	 * @param int[] $ordered_ids Row IDs in the wanted order.
	 * @return array id => Y-m-d
	 */
	public static function reorder( array $ordered_ids ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, share_date FROM ' . self::table() . ' WHERE share_date >= %s AND status IN (' . self::EDITABLE . ') ORDER BY share_date ASC',
				dss_today()
			),
			OBJECT_K
		);

		$valid = array();
		foreach ( $ordered_ids as $id ) {
			$id = (int) $id;
			if ( isset( $rows[ $id ] ) && ! in_array( $id, $valid, true ) ) {
				$valid[] = $id;
			}
		}

		$dates = array();
		foreach ( $valid as $id ) {
			$dates[] = $rows[ $id ]->share_date;
		}
		sort( $dates );

		$result = array();
		foreach ( $valid as $index => $id ) {
			if ( $rows[ $id ]->share_date !== $dates[ $index ] ) {
				self::update( $id, array( 'share_date' => $dates[ $index ] ) );
			}
			$result[ $id ] = $dates[ $index ];
		}
		return $result;
	}

	/**
	 * Move a post to another date. If that date already has a post, the two swap.
	 *
	 * @param int    $id   Row ID.
	 * @param string $date Y-m-d.
	 * @return true|WP_Error
	 */
	public static function set_date( $id, $date ) {
		$row = self::get( $id );
		if ( ! self::is_editable( $row ) ) {
			return new WP_Error( 'dss_locked', __( 'That post can no longer be changed.', 'daily-social-share' ) );
		}

		$parts = explode( '-', $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
			return new WP_Error( 'dss_date', __( 'That is not a valid date.', 'daily-social-share' ) );
		}
		if ( $date < dss_today() ) {
			return new WP_Error( 'dss_date', __( 'Pick today or a later date.', 'daily-social-share' ) );
		}
		if ( $date === $row->share_date ) {
			return true;
		}

		$other = self::get_for_date( $date, $row->id );
		if ( $other ) {
			if ( ! self::is_editable( $other ) ) {
				return new WP_Error( 'dss_date', __( 'A post has already gone out on that date.', 'daily-social-share' ) );
			}
			self::update( $other->id, array( 'share_date' => $row->share_date ) );
		}

		self::update( $row->id, array( 'share_date' => $date ) );
		return true;
	}

	/**
	 * Put the "every post" links into the unsent posts that already have text
	 * (swapping out the previous links if they were changed in Settings).
	 *
	 * @param string $old Previous links text.
	 * @param string $new New links text.
	 */
	public static function apply_footer( $old, $new ) {
		global $wpdb;

		$old = trim( str_replace( "\r\n", "\n", (string) $old ) );
		$new = trim( str_replace( "\r\n", "\n", (string) $new ) );
		if ( $old === $new ) {
			return;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, caption FROM ' . self::table() . " WHERE share_date >= %s AND caption <> '' AND status IN (" . self::EDITABLE . ')',
				dss_today()
			)
		);

		foreach ( $rows as $row ) {
			$original = str_replace( "\r\n", "\n", $row->caption );
			$caption  = $original;

			if ( '' !== $old ) {
				$caption = trim( str_replace( array( "\n\n" . $old, $old ), '', $caption ) );
			}
			if ( '' !== $new && false === strpos( $caption, $new ) ) {
				$caption = DSS_Publisher::with_footer( $caption, $new );
			}
			if ( $caption !== $original ) {
				self::update( $row->id, array( 'caption' => $caption ) );
			}
		}
	}

	/**
	 * Take unsent posts for an image off the schedule (image unticked or deleted).
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function remove_pending_for_attachment( $attachment_id ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . self::table() . ' WHERE attachment_id = %d AND status IN (' . self::EDITABLE . ')',
				$attachment_id
			)
		);
	}
}
