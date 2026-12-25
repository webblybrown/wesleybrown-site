<?php
/**
 * Admin screens: the schedule and the settings.
 */

defined( 'ABSPATH' ) || exit;

class DSS_Admin {

	/**
	 * Page hook suffixes.
	 *
	 * @var array
	 */
	private static $hooks = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'update_option_dss_settings', array( __CLASS__, 'settings_updated' ), 10, 2 );
		add_action( 'admin_post_dss_rebuild', array( __CLASS__, 'handle_rebuild' ) );
		add_action( 'add_option_dss_settings', array( __CLASS__, 'settings_added' ), 10, 2 );

		foreach ( array( 'save_caption', 'set_status', 'generate', 'skip', 'set_date', 'reorder', 'post_now', 'approve_all', 'check_connection', 'make_permanent' ) as $action ) {
			add_action( 'wp_ajax_dss_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		self::$hooks['schedule'] = add_menu_page(
			__( 'Social Share', 'daily-social-share' ),
			__( 'Social Share', 'daily-social-share' ),
			'manage_options',
			'dss-schedule',
			array( __CLASS__, 'render_schedule' ),
			'dashicons-share',
			26
		);
		add_submenu_page( 'dss-schedule', __( 'Schedule', 'daily-social-share' ), __( 'Schedule', 'daily-social-share' ), 'manage_options', 'dss-schedule', array( __CLASS__, 'render_schedule' ) );
		self::$hooks['settings'] = add_submenu_page( 'dss-schedule', __( 'Social Share Settings', 'daily-social-share' ), __( 'Settings', 'daily-social-share' ), 'manage_options', 'dss-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Scripts and styles.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( $hook ) {
		$is_schedule = isset( self::$hooks['schedule'] ) && $hook === self::$hooks['schedule'];
		$is_settings = isset( self::$hooks['settings'] ) && $hook === self::$hooks['settings'];

		if ( ! $is_schedule && ! $is_settings && 'upload.php' !== $hook ) {
			return;
		}

		$deps = array( 'jquery' );
		if ( $is_schedule ) {
			$deps[] = 'jquery-ui-sortable';
			$deps[] = 'jquery-touch-punch';
		}

		$settings = dss_get_settings();
		wp_enqueue_style( 'dss-admin', DSS_URL . 'assets/admin.css', array(), DSS_VERSION );
		wp_enqueue_script( 'dss-admin', DSS_URL . 'assets/admin.js', $deps, DSS_VERSION, true );
		wp_localize_script(
			'dss-admin',
			'dssData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'dss_admin' ),
				'hasKey'  => '' !== $settings['openai_key'],
				'i18n'    => array(
					'error'       => __( 'Something went wrong. Please try again.', 'daily-social-share' ),
					'saving'      => __( 'Saving…', 'daily-social-share' ),
					'saved'       => __( 'Saved', 'daily-social-share' ),
					'writing'     => __( 'Writing the post…', 'daily-social-share' ),
					'approve'     => __( 'Approve', 'daily-social-share' ),
					'unapprove'   => __( 'Unapprove', 'daily-social-share' ),
					'confirmSkip' => __( 'Swap this for the next image in the rotation?', 'daily-social-share' ),
					'confirmPost' => __( 'Post this to Facebook / Instagram right now?', 'daily-social-share' ),
					'confirmPostDraft' => __( 'This post is not approved yet. Approve it and post it to Facebook / Instagram right now?', 'daily-social-share' ),
					'confirmAll'  => __( 'Approve every post below that has text?', 'daily-social-share' ),
					'checking'    => __( 'Checking…', 'daily-social-share' ),
					'working'     => __( 'Working…', 'daily-social-share' ),
					'pickOne'     => __( 'Tick at least one of Facebook or Instagram.', 'daily-social-share' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Schedule screen
	 * ------------------------------------------------------------------- */

	/**
	 * The schedule: the next 14 days of proposed posts.
	 */
	public static function render_schedule() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		DSS_Queue::reset_stale();
		DSS_Queue::mark_missed();
		DSS_Queue::fill();

		$settings = dss_get_settings();
		$rows     = DSS_Queue::get_schedule();
		$pool     = count( DSS_Queue::shareable_ids() );
		$networks = array();
		if ( $settings['fb_enabled'] ) {
			$networks[] = 'Facebook';
		}
		if ( $settings['ig_enabled'] ) {
			$networks[] = 'Instagram';
		}
		?>
		<div class="wrap dss-wrap">
			<h1><?php esc_html_e( 'Social Share schedule', 'daily-social-share' ); ?> <span class="dss-version">v<?php echo esc_html( DSS_VERSION ); ?></span></h1>

			<?php if ( '' === $settings['openai_key'] ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'No OpenAI key is saved, so posts will not be written for you.', 'daily-social-share' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=dss-settings' ) ); ?>"><?php esc_html_e( 'Add it in Settings', 'daily-social-share' ); ?></a>
				</p></div>
			<?php endif; ?>

			<?php if ( '' === $settings['meta_token'] || '' === $settings['fb_page_id'] ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'Facebook / Instagram is not connected yet, so nothing can be posted.', 'daily-social-share' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=dss-settings' ) ); ?>"><?php esc_html_e( 'Connect it in Settings', 'daily-social-share' ); ?></a>
				</p></div>
			<?php endif; ?>

			<?php if ( '' === trim( $settings['footer'] ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'No website or social links are set, so posts go out without them.', 'daily-social-share' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=dss-settings' ) ); ?>"><?php esc_html_e( 'Fill in "Add to every post" in Settings', 'daily-social-share' ); ?></a>
				</p></div>
			<?php endif; ?>

			<?php self::render_status( $settings ); ?>

			<p class="dss-summary">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: image count, 2: time, 3: networks */
						__( '%1$d images in the rotation. One approved post goes out each day at %2$s to %3$s. Anything not approved is never posted.', 'daily-social-share' ),
						$pool,
						$settings['post_time'],
						$networks ? implode( ' + ', $networks ) : __( 'nowhere (both networks are off)', 'daily-social-share' )
					)
				);
				?>
			</p>

			<?php if ( empty( $rows ) ) : ?>
				<div class="dss-empty">
					<p><strong><?php esc_html_e( 'No images are ticked for social sharing yet.', 'daily-social-share' ); ?></strong></p>
					<p><?php esc_html_e( 'Open the Media Library, click an image and tick "Use on social sharing" (or use the Social column / bulk actions in list view). Then come back here.', 'daily-social-share' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'upload.php?mode=list' ) ); ?>"><?php esc_html_e( 'Open the Media Library', 'daily-social-share' ); ?></a></p>
				</div>
			<?php else : ?>
				<p class="dss-toolbar">
					<button type="button" class="button button-primary" id="dss-approve-all"><?php esc_html_e( 'Approve all', 'daily-social-share' ); ?></button>
					<span class="description"><?php esc_html_e( 'Drag the handle or use the arrows to reorder. Changing a date to one that is taken swaps the two posts.', 'daily-social-share' ); ?></span>
				</p>
				<div id="dss-list">
					<?php
					foreach ( $rows as $row ) {
						self::render_card( $row, $settings );
					}
					?>
				</div>
			<?php endif; ?>
			<?php self::render_recent(); ?>
		</div>
		<?php
	}

	/**
	 * "Is automatic posting working?" panel: when the hourly check last ran,
	 * whether the token is about to expire, and what to do about either.
	 *
	 * @param array $settings Settings.
	 */
	private static function render_status( $settings ) {
		$last     = (int) get_option( 'dss_last_run', 0 );
		$next     = wp_next_scheduled( DSS_CRON_HOOK );
		$stale    = ! $last || ( time() - $last ) > 2 * HOUR_IN_SECONDS;
		$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$token    = self::token_text( get_option( 'dss_token_info' ) );
		$checked  = is_array( get_option( 'dss_token_info' ) );
		$cron_url = site_url( 'wp-cron.php?doing_wp_cron' );
		?>
		<div class="dss-status<?php echo ( $stale || $token[1] ) ? ' has-problem' : ''; ?>">
			<h2><?php esc_html_e( 'Automatic posting', 'daily-social-share' ); ?></h2>
			<ul>
				<li>
					<?php
					/* translators: 1: time now, 2: timezone, 3: posting time */
					echo esc_html( sprintf( __( 'Site time is %1$s (%2$s). Approved posts go out at %3$s.', 'daily-social-share' ), wp_date( 'H:i' ), wp_timezone_string(), $settings['post_time'] ) );
					?>
				</li>
				<li class="<?php echo $stale ? 'is-bad' : 'is-good'; ?>">
					<?php
					if ( ! $last ) {
						esc_html_e( 'The hourly check has never run.', 'daily-social-share' );
					} else {
						/* translators: %s: time ago */
						echo esc_html( sprintf( __( 'The hourly check last ran %s ago.', 'daily-social-share' ), human_time_diff( $last, time() ) ) );
					}
					if ( $next ) {
						echo ' ';
						/* translators: %s: time */
						echo esc_html( sprintf( __( 'Next due at %s.', 'daily-social-share' ), wp_date( 'H:i', $next ) ) );
					}
					?>
				</li>
				<li class="<?php echo $token[1] ? 'is-bad' : ( $checked ? 'is-good' : '' ); ?>">
					<?php echo esc_html( $checked ? $token[0] : __( 'Token: not checked yet. Press "Check connection" in Settings.', 'daily-social-share' ) ); ?>
				</li>
			</ul>
			<?php if ( $stale || $disabled ) : ?>
				<p>
					<strong><?php esc_html_e( 'The hourly check is not running on time, so scheduled posts are not going out.', 'daily-social-share' ); ?></strong>
					<?php esc_html_e( 'WordPress only runs scheduled jobs when a page is loaded without the cache, which on a cached site can be rare. Fix it once: in your hosting control panel, add a scheduled task (cron job) that loads this address every 15 minutes:', 'daily-social-share' ); ?>
				</p>
				<p><code><?php echo esc_html( $cron_url ); ?></code></p>
				<p class="description"><?php esc_html_e( 'If the control panel asks for a command instead of an address, use:', 'daily-social-share' ); ?> <code>wget -q -O /dev/null "<?php echo esc_html( $cron_url ); ?>"</code></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Buttons to pass a post that has gone out on to your own Facebook
	 * profile. Facebook does not let an app post to a personal profile, so
	 * this opens Facebook's share window with the Page's post in it: you
	 * press Post.
	 *
	 * @param object $row Schedule row.
	 * @return string
	 */
	private static function own_share( $row ) {
		if ( empty( $row->fb_post_id ) ) {
			return '';
		}
		$post  = 'https://www.facebook.com/' . rawurlencode( (string) $row->fb_post_id );
		$share = 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $post );
		return '<div class="dss-own-share">'
			. '<a class="button button-primary" href="' . esc_url( $share ) . '" target="_blank" rel="noopener">' . esc_html__( 'Share to my own Facebook', 'daily-social-share' ) . '</a> '
			. '<a class="button" href="' . esc_url( $post ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the Page post', 'daily-social-share' ) . '</a>'
			. '</div>';
	}

	/**
	 * The last few posts that went out, each with the share buttons.
	 */
	private static function render_recent() {
		$rows = DSS_Queue::get_recent( 7 );
		if ( empty( $rows ) ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Recently sent', 'daily-social-share' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Facebook does not allow posting to a personal profile automatically. "Share to my own Facebook" opens Facebook with the Page post ready to share: choose your profile and press Post.', 'daily-social-share' ) . '</p>';
		echo '<ul class="dss-recent">';
		foreach ( $rows as $row ) {
			$thumb = wp_get_attachment_image( (int) $row->attachment_id, 'thumbnail', false, array( 'alt' => '' ) );
			echo '<li>' . $thumb . '<div><strong>' . esc_html( wp_date( 'l j F', strtotime( $row->share_date . ' 12:00:00' ) ) ) . '</strong> ' . esc_html( get_the_title( (int) $row->attachment_id ) ) . self::own_share( $row ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</ul>';
	}

	/**
	 * One post on the schedule.
	 *
	 * @param object $row      Schedule row.
	 * @param array  $settings Settings.
	 */
	private static function render_card( $row, $settings ) {
		$editable = DSS_Queue::is_editable( $row );
		$id       = (int) $row->attachment_id;
		$title    = get_the_title( $id );
		$classes  = 'dss-card status-' . $row->status . ( $editable ? ' is-editable' : '' ) . ( $editable && '' !== (string) get_post_meta( $id, '_dss_needs_info', true ) ? ' needs-info' : '' );
		$flagged  = '' !== (string) get_post_meta( $id, '_dss_needs_info', true );
		// A day waiting on a location is not retried every time the page opens.
		$needs    = ( $editable && 'draft' === $row->status && '' === $row->caption && ! $flagged ) ? '1' : '0';
		$warnings = $editable ? self::warnings( $id, $settings ) : array();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" data-id="<?php echo (int) $row->id; ?>" data-status="<?php echo esc_attr( $row->status ); ?>" data-date="<?php echo esc_attr( $row->share_date ); ?>" data-needs-caption="<?php echo esc_attr( $needs ); ?>">

			<div class="dss-move">
				<?php if ( $editable ) : ?>
					<button type="button" class="dss-up" aria-label="<?php esc_attr_e( 'Move earlier', 'daily-social-share' ); ?>"><span class="dashicons dashicons-arrow-up-alt2"></span></button>
					<span class="dss-handle dashicons dashicons-menu" title="<?php esc_attr_e( 'Drag to reorder', 'daily-social-share' ); ?>"></span>
					<button type="button" class="dss-down" aria-label="<?php esc_attr_e( 'Move later', 'daily-social-share' ); ?>"><span class="dashicons dashicons-arrow-down-alt2"></span></button>
				<?php endif; ?>
			</div>

			<div class="dss-image">
				<?php echo wp_get_attachment_image( $id, 'medium' ); ?>
			</div>

			<div class="dss-body">
				<div class="dss-head">
					<strong class="dss-day"><?php echo esc_html( dss_date_label( $row->share_date ) ); ?></strong>
					<?php if ( $editable ) : ?>
						<input type="date" class="dss-date" value="<?php echo esc_attr( $row->share_date ); ?>" min="<?php echo esc_attr( dss_today() ); ?>" aria-label="<?php esc_attr_e( 'Post date', 'daily-social-share' ); ?>" />
					<?php endif; ?>
					<span class="dss-badge"><?php echo esc_html( DSS_Admin_Labels::status( $row->status ) ); ?></span>
				</div>

				<p class="dss-title">
					<?php esc_html_e( 'Image title:', 'daily-social-share' ); ?>
					<strong><?php echo esc_html( '' !== $title ? $title : __( '(no title)', 'daily-social-share' ) ); ?></strong>
					<?php if ( $editable && current_user_can( 'edit_post', $id ) ) : ?>
						<a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php esc_html_e( 'Edit image', 'daily-social-share' ); ?></a>
					<?php endif; ?>
				</p>

				<textarea class="dss-caption" rows="6" <?php disabled( ! $editable ); ?> aria-label="<?php esc_attr_e( 'Post text', 'daily-social-share' ); ?>"><?php echo esc_textarea( $row->caption ); ?></textarea>

				<?php if ( $editable ) : ?>
					<label class="dss-notes-label">
						<span><?php esc_html_e( 'Your notes: where this is, when, and anything you know about it', 'daily-social-share' ); ?></span>
						<textarea class="dss-notes" rows="2" placeholder="<?php esc_attr_e( 'e.g. York Hotel, Morecambe, Lancashire. Closed in the 2000s, visited 2014. Then press Rewrite.', 'daily-social-share' ); ?>"><?php echo esc_textarea( (string) get_post_meta( $id, '_dss_notes', true ) ); ?></textarea>
						<span class="dss-notes-help"><?php esc_html_e( 'Rewrite uses these first. With notes, it also gives the photograph its real title, alt text and file name.', 'daily-social-share' ); ?></span>
					</label>
				<?php endif; ?>

				<?php if ( 'failed' === $row->status && '' !== $row->error_message ) : ?>
					<p class="dss-error"><?php echo esc_html( $row->error_message ); ?></p>
				<?php endif; ?>

				<?php foreach ( $warnings as $warning ) : ?>
					<p class="dss-warning"><?php echo esc_html( $warning ); ?></p>
				<?php endforeach; ?>

				<?php echo self::own_share( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

				<?php if ( $editable ) : ?>
					<div class="dss-actions">
						<button type="button" class="button button-primary dss-approve"><?php echo 'approved' === $row->status ? esc_html__( 'Unapprove', 'daily-social-share' ) : esc_html__( 'Approve', 'daily-social-share' ); ?></button>
						<button type="button" class="button dss-regenerate"><?php esc_html_e( 'Rewrite', 'daily-social-share' ); ?></button>
						<button type="button" class="button dss-skip"><?php esc_html_e( 'Different image', 'daily-social-share' ); ?></button>
						<button type="button" class="button dss-post-now"><?php echo 'failed' === $row->status ? esc_html__( 'Retry now', 'daily-social-share' ) : esc_html__( 'Post now', 'daily-social-share' ); ?></button>
						<span class="dss-msg" aria-live="polite"></span>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/** The "Rebuild the whole schedule" button. */
	public static function handle_rebuild() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'daily-social-share' ) );
		}
		check_admin_referer( 'dss_rebuild' );
		DSS_Queue::rebuild();
		wp_safe_redirect( dss_schedule_url() );
		exit;
	}

	/**
	 * Things Instagram will reject, flagged before the day.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $settings      Settings.
	 * @return string[]
	 */
	private static function warnings( $attachment_id, $settings ) {
		$warnings = array();

		$missing = (string) get_post_meta( $attachment_id, '_dss_needs_info', true );
		if ( '' !== $missing ) {
			/* translators: %s: what is missing */
			$warnings[] = sprintf( __( 'NEEDS YOU: no post was written because I could not tell where this is. Needed: %s. Use "Edit image" to put the place in the title or description, then press Rewrite. Or swap it for another photograph.', 'daily-social-share' ), $missing );
		}

		if ( 'ignore' !== $settings['title_mode'] && DSS_AI::title_is_filename( $attachment_id ) ) {
			$warnings[] = __( 'This image title looks like a file name, so it is left out of the post. Use "Edit image" to give it a proper title, then press Rewrite.', 'daily-social-share' );
		}

		if ( ! $settings['ig_enabled'] ) {
			return $warnings;
		}

		if ( 'image/jpeg' !== get_post_mime_type( $attachment_id ) ) {
			$warnings[] = __( 'Instagram only accepts JPEG images, so this one will fail there.', 'daily-social-share' );
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			$ratio = $meta['width'] / $meta['height'];
			if ( $ratio < 0.8 || $ratio > 1.91 ) {
				$warnings[] = 'crop' === $settings['ig_fit']
					? __( 'This shape is outside what Instagram accepts, so Instagram gets a version cropped to fit. Facebook gets the whole photograph.', 'daily-social-share' )
					: __( 'This shape is outside what Instagram accepts, so Instagram gets the whole photograph with borders added. Facebook gets it as it is.', 'daily-social-share' );
			}
		}
		return $warnings;
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------- */

	/**
	 * Security check for every schedule request.
	 */
	private static function guard() {
		check_ajax_referer( 'dss_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'daily-social-share' ) ), 403 );
		}
	}

	/**
	 * The editable row named in the request, or an error response.
	 *
	 * @return object
	 */
	private static function editable_row() {
		$row = DSS_Queue::get( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! DSS_Queue::is_editable( $row ) ) {
			wp_send_json_error( array( 'message' => __( 'That post can no longer be changed. Reload the page.', 'daily-social-share' ) ) );
		}
		return $row;
	}

	/**
	 * Save edited post text.
	 */
	public static function ajax_save_caption() {
		self::guard();
		$row     = self::editable_row();
		$caption = isset( $_POST['caption'] ) ? sanitize_textarea_field( wp_unslash( $_POST['caption'] ) ) : '';
		DSS_Queue::update( $row->id, array( 'caption' => $caption ) );
		wp_send_json_success();
	}

	/**
	 * Approve / unapprove.
	 */
	public static function ajax_set_status() {
		self::guard();
		$row    = self::editable_row();
		$status = ( isset( $_POST['status'] ) && 'approved' === $_POST['status'] ) ? 'approved' : 'draft';

		if ( 'approved' === $status && '' === trim( $row->caption ) ) {
			wp_send_json_error( array( 'message' => __( 'Add some text before approving.', 'daily-social-share' ) ) );
		}

		DSS_Queue::update(
			$row->id,
			array(
				'status'        => $status,
				'error_message' => '',
			)
		);
		wp_send_json_success(
			array(
				'status' => $status,
				'label'  => DSS_Admin_Labels::status( $status ),
			)
		);
	}

	/**
	 * (Re)write the post with OpenAI. Always lands as "needs approval".
	 */
	public static function ajax_generate() {
		self::guard();
		$row   = self::editable_row();
		$photo = (int) $row->attachment_id;
		$notes = null;
		if ( isset( $_POST['notes'] ) && current_user_can( 'edit_post', $photo ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard()
			$notes = sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( '' === $notes ) {
				delete_post_meta( $photo, '_dss_notes' );
			} else {
				update_post_meta( $photo, '_dss_notes', $notes );
			}
		}
		$caption = DSS_AI::write_for_row( $row );
		if ( is_wp_error( $caption ) ) {
			wp_send_json_error( array( 'message' => $caption->get_error_message() ) );
		}
		// Written from his own notes: the photograph takes its real name too.
		$named = ( null !== $notes && '' !== $notes ) ? DSS_AI::apply_image_names( $photo ) : array();
		wp_send_json_success(
			array(
				'title'   => get_the_title( $photo ),
				'named'   => $named,
				'caption' => $caption,
				'status'  => 'draft',
				'label'   => DSS_Admin_Labels::status( 'draft' ),
			)
		);
	}

	/**
	 * Swap this slot for the next image in the rotation.
	 */
	public static function ajax_skip() {
		self::guard();
		$row = self::editable_row();
		DSS_Queue::update( $row->id, array( 'status' => 'skipped' ) );
		DSS_Queue::fill();
		wp_send_json_success();
	}

	/**
	 * Change a post's date.
	 */
	public static function ajax_set_date() {
		self::guard();
		$row    = self::editable_row();
		$result = DSS_Queue::set_date( $row->id, isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		DSS_Queue::fill();
		wp_send_json_success();
	}

	/**
	 * Reorder.
	 */
	public static function ajax_reorder() {
		self::guard();
		$ids   = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( $_POST['ids'] ) ) : array();
		$dates = array();
		foreach ( DSS_Queue::reorder( $ids ) as $id => $date ) {
			$dates[ $id ] = array(
				'date'  => $date,
				'label' => dss_date_label( $date ),
			);
		}
		wp_send_json_success( array( 'dates' => $dates ) );
	}

	/**
	 * Post an approved item immediately.
	 */
	public static function ajax_post_now() {
		self::guard();
		$row = self::editable_row();
		if ( '' === trim( $row->caption ) ) {
			wp_send_json_error( array( 'message' => __( 'Add some text before posting.', 'daily-social-share' ) ) );
		}
		if ( 'draft' === $row->status ) {
			// Pressing "Post now" and confirming is the approval.
			DSS_Queue::update( $row->id, array( 'status' => 'approved' ) );
		}

		// It becomes today's post and its old day gets a new image. If something
		// has already gone out today, this simply goes out as an extra post.
		if ( is_wp_error( DSS_Queue::set_date( $row->id, dss_today() ) ) ) {
			DSS_Queue::update( $row->id, array( 'share_date' => dss_today() ) );
		}

		$result = DSS_Publisher::publish_row( DSS_Queue::get( $row->id ) );
		DSS_Queue::fill();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success();
	}

	/**
	 * Approve everything that has text.
	 */
	public static function ajax_approve_all() {
		self::guard();
		wp_send_json_success( array( 'count' => DSS_Queue::approve_all() ) );
	}

	/**
	 * Test the Facebook / Instagram connection.
	 */
	/**
	 * Plain-English description of when the saved token runs out.
	 *
	 * @param array|WP_Error $info Result of DSS_Publisher::token_info().
	 * @return array [ text, is a problem ]
	 */
	public static function token_text( $info ) {
		if ( is_wp_error( $info ) || ! is_array( $info ) ) {
			return array( __( 'Token: could not be checked.', 'daily-social-share' ), false );
		}
		if ( empty( $info['valid'] ) ) {
			return array( __( 'Token: EXPIRED or no longer valid. Paste a fresh one, save, then press "Make the token permanent".', 'daily-social-share' ), true );
		}
		if ( empty( $info['expires_at'] ) ) {
			return array( __( 'Token: permanent (does not expire).', 'daily-social-share' ), false );
		}
		$left = $info['expires_at'] - time();
		if ( $left < 3 * DAY_IN_SECONDS ) {
			/* translators: %s: time remaining */
			return array( sprintf( __( 'Token: TEMPORARY, it stops working in %s. Press "Make the token permanent" before then.', 'daily-social-share' ), human_time_diff( time(), $info['expires_at'] ) ), true );
		}
		/* translators: %s: date */
		return array( sprintf( __( 'Token: works until %s.', 'daily-social-share' ), wp_date( 'j M Y', $info['expires_at'] ) ), false );
	}

	/**
	 * Swap the short-lived token for the permanent Page token.
	 */
	public static function ajax_make_permanent() {
		self::guard();
		$result = DSS_Publisher::make_permanent();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		$text = self::token_text( DSS_Publisher::token_info() );
		wp_send_json_success(
			array(
				'message' => __( 'Done. The permanent Page token is now saved.', 'daily-social-share' ) . ' ' . $text[0],
				'warn'    => $text[1],
			)
		);
	}

	public static function ajax_check_connection() {
		self::guard();
		$result = DSS_Publisher::check_connection();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$message = sprintf(
			/* translators: %s: Facebook Page name */
			__( 'Connected to the Facebook Page "%s".', 'daily-social-share' ),
			$result['page']
		);

		if ( '' !== $result['ig_id'] ) {
			$settings = dss_get_settings();
			if ( $settings['ig_user_id'] !== $result['ig_id'] || $settings['ig_username'] !== $result['ig_username'] ) {
				$settings['ig_user_id']  = $result['ig_id'];
				$settings['ig_username'] = $result['ig_username'];
				update_option( 'dss_settings', $settings, false );
			}
			$message .= ' ' . sprintf(
				/* translators: 1: Instagram username, 2: Instagram ID */
				__( 'Linked Instagram account: @%1$s (ID %2$s, saved).', 'daily-social-share' ),
				$result['ig_username'],
				$result['ig_id']
			);
		} else {
			$message .= ' ' . __( 'No Instagram professional account is linked to this Page (or the token lacks Instagram permissions).', 'daily-social-share' );
		}

		$current = dss_get_settings();
		if ( ! $current['fb_enabled'] ) {
			// Not posting to Facebook directly, so its posting permission does not matter.
			$result['missing']    = array_values( array_diff( $result['missing'], array( 'pages_manage_posts' ) ) );
			$result['page_token'] = true;
		}

		$warn = false;
		if ( ! empty( $result['missing'] ) ) {
			$warn     = true;
			$message .= ' ' . sprintf(
				/* translators: %s: permission names */
				__( 'PROBLEM: the token is missing these permissions: %s. In the Graph API Explorer add them, press Generate Access Token, and paste the new token here.', 'daily-social-share' ),
				implode( ', ', $result['missing'] )
			);
		} elseif ( ! $result['page_token'] ) {
			$warn     = true;
			$message .= ' ' . __( 'PROBLEM: Facebook would not hand over a Page token, so posting to the Page will fail. Check you have full control of the Page and that the token includes pages_show_list and pages_manage_posts.', 'daily-social-share' );
		} else {
			$message .= ' ' . __( 'Ready to post.', 'daily-social-share' );
		}

		$token    = self::token_text( DSS_Publisher::token_info() );
		$message .= ' ' . $token[0];
		$warn     = $warn || $token[1];

		wp_send_json_success(
			array(
				'message' => $message,
				'warn'    => $warn,
				'ig_id'   => $result['ig_id'],
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/**
	 * Register the option.
	 */
	public static function register_settings() {
		register_setting(
			'dss_settings_group',
			'dss_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Clean the settings form. Blank key/token fields keep the saved value.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$old   = dss_get_settings();
		$out   = $old;
		$input = is_array( $input ) ? $input : array();

		foreach ( array( 'openai_key', 'meta_token', 'fb_app_secret' ) as $secret ) {
			if ( isset( $input[ $secret ] ) && '' !== trim( (string) $input[ $secret ] ) ) {
				$out[ $secret ] = sanitize_text_field( trim( (string) $input[ $secret ] ) );
			}
		}

		foreach ( array( 'use_vision', 'fb_enabled', 'ig_enabled', 'email_enabled' ) as $flag ) {
			$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		$model               = isset( $input['openai_model'] ) ? sanitize_text_field( $input['openai_model'] ) : '';
		$out['openai_model'] = '' !== $model ? $model : $old['openai_model'];

		$fit           = isset( $input['ig_fit'] ) ? sanitize_key( $input['ig_fit'] ) : '';
		$out['ig_fit'] = in_array( $fit, array( 'border_dark', 'border_white', 'crop' ), true ) ? $fit : 'border_dark';

		$mode              = isset( $input['title_mode'] ) ? sanitize_key( $input['title_mode'] ) : '';
		$out['title_mode'] = in_array( $mode, array( 'subject', 'first_line', 'ignore' ), true ) ? $mode : 'subject';

		$out['brand_voice']   = isset( $input['brand_voice'] ) ? sanitize_textarea_field( $input['brand_voice'] ) : '';
		$out['footer']        = isset( $input['footer'] ) ? trim( sanitize_textarea_field( $input['footer'] ) ) : '';
		$out['hashtag_count'] = isset( $input['hashtag_count'] ) ? max( 0, min( 30, (int) $input['hashtag_count'] ) ) : $old['hashtag_count'];
		$out['days_ahead']    = isset( $input['days_ahead'] ) ? max( 1, min( 60, (int) $input['days_ahead'] ) ) : $old['days_ahead'];

		$out['fb_app_id']  = isset( $input['fb_app_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $input['fb_app_id'] ) : $old['fb_app_id'];
		$out['fb_page_id'] = isset( $input['fb_page_id'] ) ? preg_replace( '/[^0-9A-Za-z._-]/', '', (string) $input['fb_page_id'] ) : '';
		$out['ig_user_id'] = isset( $input['ig_user_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $input['ig_user_id'] ) : '';

		$version              = isset( $input['graph_version'] ) ? trim( (string) $input['graph_version'] ) : '';
		$out['graph_version'] = preg_match( '/^v\d+\.\d+$/', $version ) ? $version : $old['graph_version'];

		$time             = isset( $input['post_time'] ) ? trim( (string) $input['post_time'] ) : '';
		$out['post_time'] = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : $old['post_time'];

		$email           = isset( $input['email_to'] ) ? sanitize_email( $input['email_to'] ) : '';
		$out['email_to'] = is_email( $email ) ? $email : '';

		return $out;
	}

	/**
	 * Settings changed: refresh the links in the unsent posts.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 */
	public static function settings_updated( $old, $new ) {
		$old_footer = is_array( $old ) && isset( $old['footer'] ) ? $old['footer'] : ( is_array( $old ) && isset( $old['footer_fb'] ) ? $old['footer_fb'] : '' );
		$new_footer = is_array( $new ) && isset( $new['footer'] ) ? $new['footer'] : '';
		DSS_Queue::apply_footer( $old_footer, $new_footer );
	}

	/**
	 * Settings saved for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 */
	public static function settings_added( $option, $value ) {
		self::settings_updated( array(), $value );
	}

	/**
	 * Settings screen.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = dss_get_settings();
		$n = 'dss_settings';
		?>
		<div class="wrap dss-wrap">
			<h1><?php esc_html_e( 'Social Share settings', 'daily-social-share' ); ?> <span class="dss-version">v<?php echo esc_html( DSS_VERSION ); ?></span></h1>
			<?php settings_errors(); ?>

			<?php
			list( $dss_ticked, $dss_all ) = DSS_Media::counts();
			$dss_last = get_option( 'dss_flag_good_last', null );
			?>
			<div class="notice notice-info inline" style="margin:12px 0;padding:12px 14px">
				<p style="margin:0 0 8px">
					<strong><?php echo esc_html( number_format_i18n( $dss_ticked ) ); ?></strong>
					<?php
					/* translators: %s: number of photographs */
					echo esc_html( sprintf( __( 'of your %s photographs are set to be shared.', 'daily-social-share' ), number_format_i18n( $dss_all ) ) );
					if ( isset( $_GET['dss_flagged'] ) && null !== $dss_last ) { // phpcs:ignore WordPress.Security.NonceVerification
						/* translators: %s: number of photographs */
						echo ' ' . esc_html( sprintf( __( '%s were just added.', 'daily-social-share' ), number_format_i18n( (int) $dss_last ) ) );
					}
					?>
				</p>
				<p style="margin:0 0 8px"><?php esc_html_e( 'Every full-size photograph (1,600 pixels or more) with a proper title is ticked automatically, including new ones once they are titled. Photographs you untick stay unticked, and ones on private pages are never ticked. Being ticked only means a photograph can be proposed: nothing is posted until you approve it.', 'daily-social-share' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<?php wp_nonce_field( 'dss_flag_good' ); ?>
					<input type="hidden" name="action" value="dss_flag_good" />
					<button class="button"><?php esc_html_e( 'Check for more to tick now', 'daily-social-share' ); ?></button>
				</form>
				<a class="button" href="<?php echo esc_url( admin_url( 'upload.php?mode=list&dss_filter=1' ) ); ?>"><?php esc_html_e( 'See them in Media', 'daily-social-share' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Throw away every planned post that has not gone out, including approved ones, and plan the days again?', 'daily-social-share' ) ); ?>')">
					<?php wp_nonce_field( 'dss_rebuild' ); ?>
					<input type="hidden" name="action" value="dss_rebuild" />
					<button class="button"><?php esc_html_e( 'Rebuild the whole schedule', 'daily-social-share' ); ?></button>
				</form>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'dss_settings_group' ); ?>

				<h2><?php esc_html_e( 'Posting', 'daily-social-share' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dss-post-time"><?php esc_html_e( 'Post at', 'daily-social-share' ); ?></label></th>
						<td>
							<input type="time" id="dss-post-time" name="<?php echo esc_attr( $n ); ?>[post_time]" value="<?php echo esc_attr( $s['post_time'] ); ?>" />
							<p class="description">
								<?php
								/* translators: %s: timezone name */
								echo esc_html( sprintf( __( 'Site time (%s). The check runs on the hour, so use a whole hour.', 'daily-social-share' ), wp_timezone_string() ) );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-days"><?php esc_html_e( 'Days to plan ahead', 'daily-social-share' ); ?></label></th>
						<td><input type="number" id="dss-days" min="1" max="60" class="small-text" name="<?php echo esc_attr( $n ); ?>[days_ahead]" value="<?php echo esc_attr( $s['days_ahead'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Post to', 'daily-social-share' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[fb_enabled]" value="1" <?php checked( $s['fb_enabled'] ); ?> /> Facebook</label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[ig_enabled]" value="1" <?php checked( $s['ig_enabled'] ); ?> /> Instagram</label>
							<p class="description"><?php esc_html_e( 'Every post goes to each network ticked here.', 'daily-social-share' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-ig-fit"><?php esc_html_e( 'Tall and very wide photographs on Instagram', 'daily-social-share' ); ?></label></th>
						<td>
							<select id="dss-ig-fit" name="<?php echo esc_attr( $n ); ?>[ig_fit]">
								<option value="border_dark" <?php selected( $s['ig_fit'], 'border_dark' ); ?>><?php esc_html_e( 'Keep the whole photograph, with dark borders', 'daily-social-share' ); ?></option>
								<option value="border_white" <?php selected( $s['ig_fit'], 'border_white' ); ?>><?php esc_html_e( 'Keep the whole photograph, with white borders', 'daily-social-share' ); ?></option>
								<option value="crop" <?php selected( $s['ig_fit'], 'crop' ); ?>><?php esc_html_e( 'Crop the photograph to fit (trims the edges evenly)', 'daily-social-share' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Instagram only takes shapes between 4:5 upright and 1.91:1 wide. A photograph outside that (most portrait shots are 2:3) is fitted this way for Instagram only. Facebook and your website always get the original.', 'daily-social-share' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Writing the posts (OpenAI)', 'daily-social-share' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dss-openai-key"><?php esc_html_e( 'OpenAI API key', 'daily-social-share' ); ?></label></th>
						<td>
							<input type="password" id="dss-openai-key" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( $n ); ?>[openai_key]" value="" placeholder="<?php echo '' !== $s['openai_key'] ? esc_attr__( 'Saved. Leave blank to keep it.', 'daily-social-share' ) : 'sk-…'; ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-model"><?php esc_html_e( 'Model', 'daily-social-share' ); ?></label></th>
						<td>
							<input type="text" id="dss-model" class="regular-text" name="<?php echo esc_attr( $n ); ?>[openai_model]" value="<?php echo esc_attr( $s['openai_model'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Any OpenAI chat model your key can use. Pick one that accepts images if "Show the image to the AI" is ticked.', 'daily-social-share' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Image title', 'daily-social-share' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[title_mode]" value="subject" <?php checked( $s['title_mode'], 'subject' ); ?> /> <?php esc_html_e( 'Write the post around the image title (the title appears in the text)', 'daily-social-share' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[title_mode]" value="first_line" <?php checked( $s['title_mode'], 'first_line' ); ?> /> <?php esc_html_e( 'Put the image title as the first line, word for word, then the AI text', 'daily-social-share' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[title_mode]" value="ignore" <?php checked( $s['title_mode'], 'ignore' ); ?> /> <?php esc_html_e( 'Do not use the title', 'daily-social-share' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Image', 'daily-social-share' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[use_vision]" value="1" <?php checked( $s['use_vision'] ); ?> /> <?php esc_html_e( 'Show the image to the AI, so it can describe what is in it', 'daily-social-share' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-voice"><?php esc_html_e( 'House style', 'daily-social-share' ); ?></label></th>
						<td>
							<textarea id="dss-voice" class="large-text" rows="4" name="<?php echo esc_attr( $n ); ?>[brand_voice]" placeholder="<?php esc_attr_e( 'e.g. We are a family-run wedding photographer in Devon. Friendly, never salesy. Always end with "Link in bio".', 'daily-social-share' ); ?>"><?php echo esc_textarea( $s['brand_voice'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Who you are, how you like to sound, and any hashtags or phrases to always or never use.', 'daily-social-share' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-tags"><?php esc_html_e( 'Hashtags per post', 'daily-social-share' ); ?></label></th>
						<td><input type="number" id="dss-tags" min="0" max="30" class="small-text" name="<?php echo esc_attr( $n ); ?>[hashtag_count]" value="<?php echo esc_attr( $s['hashtag_count'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Facebook and Instagram', 'daily-social-share' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="dss-page-id"><?php esc_html_e( 'Facebook Page ID', 'daily-social-share' ); ?></label></th>
						<td><input type="text" id="dss-page-id" class="regular-text" name="<?php echo esc_attr( $n ); ?>[fb_page_id]" value="<?php echo esc_attr( $s['fb_page_id'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-token"><?php esc_html_e( 'Page access token', 'daily-social-share' ); ?></label></th>
						<td>
							<input type="password" id="dss-token" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( $n ); ?>[meta_token]" value="" placeholder="<?php echo '' !== $s['meta_token'] ? esc_attr__( 'Saved. Leave blank to keep it.', 'daily-social-share' ) : ''; ?>" />
							<p class="description"><?php esc_html_e( 'Needs: pages_show_list, pages_read_engagement, pages_manage_posts, instagram_basic, instagram_content_publish. See readme.txt in the plugin folder for the steps.', 'daily-social-share' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-ig-id"><?php esc_html_e( 'Instagram account ID', 'daily-social-share' ); ?></label></th>
						<td>
							<input type="text" id="dss-ig-id" class="regular-text" name="<?php echo esc_attr( $n ); ?>[ig_user_id]" value="<?php echo esc_attr( $s['ig_user_id'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank: save the Page ID and token, then press "Check connection" and it is filled in for you.', 'daily-social-share' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Keep the connection working', 'daily-social-share' ); ?></th>
						<td>
							<p class="description" style="max-width:640px;margin-top:0"><?php esc_html_e( 'A token copied from the Graph API Explorer stops working after an hour or two, so scheduled posts fail later. Enter your app\'s ID and secret (developers.facebook.com > your app > App settings > Basic), save, then press the button to swap the token for one that does not expire.', 'daily-social-share' ); ?></p>
							<p>
								<label for="dss-app-id"><?php esc_html_e( 'App ID', 'daily-social-share' ); ?></label><br />
								<input type="text" id="dss-app-id" class="regular-text" name="<?php echo esc_attr( $n ); ?>[fb_app_id]" value="<?php echo esc_attr( $s['fb_app_id'] ); ?>" />
							</p>
							<p>
								<label for="dss-app-secret"><?php esc_html_e( 'App secret', 'daily-social-share' ); ?></label><br />
								<input type="password" id="dss-app-secret" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( $n ); ?>[fb_app_secret]" value="" placeholder="<?php echo '' !== $s['fb_app_secret'] ? esc_attr__( 'Saved. Leave blank to keep it.', 'daily-social-share' ) : ''; ?>" />
							</p>
							<p>
								<button type="button" class="button button-primary" id="dss-make-permanent"><?php esc_html_e( 'Make the token permanent', 'daily-social-share' ); ?></button>
								<span id="dss-permanent-result" aria-live="polite"></span>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-graph"><?php esc_html_e( 'Graph API version', 'daily-social-share' ); ?></label></th>
						<td><input type="text" id="dss-graph" class="small-text" name="<?php echo esc_attr( $n ); ?>[graph_version]" value="<?php echo esc_attr( $s['graph_version'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Test', 'daily-social-share' ); ?></th>
						<td>
							<button type="button" class="button" id="dss-check-connection"><?php esc_html_e( 'Check connection', 'daily-social-share' ); ?></button>
							<span id="dss-check-result" aria-live="polite"></span>
							<p class="description"><?php esc_html_e( 'Uses the saved values, so save changes first.', 'daily-social-share' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Weekly reminder', 'daily-social-share' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Email', 'daily-social-share' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[email_enabled]" value="1" <?php checked( $s['email_enabled'] ); ?> /> <?php esc_html_e( 'Email me every Sunday at 8pm to log in and approve the week', 'daily-social-share' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="dss-email"><?php esc_html_e( 'Send to', 'daily-social-share' ); ?></label></th>
						<td><input type="email" id="dss-email" class="regular-text" name="<?php echo esc_attr( $n ); ?>[email_to]" value="<?php echo esc_attr( $s['email_to'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" /></td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
