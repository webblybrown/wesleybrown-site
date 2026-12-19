<?php
/**
 * Admin: import from Envira Gallery, settings, admin scripts.
 */

defined( 'ABSPATH' ) || exit;

class WBG_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_wbg_import', array( __CLASS__, 'handle_import' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$parent = 'edit.php?post_type=' . WBG_TYPE;
		add_submenu_page( $parent, __( 'Import from Envira', 'wb-gallery' ), __( 'Import from Envira', 'wb-gallery' ), 'manage_options', 'wbg-import', array( __CLASS__, 'render_import' ) );
		add_submenu_page( $parent, __( 'Gallery and theme settings', 'wb-gallery' ), __( 'Settings', 'wb-gallery' ), 'manage_options', 'wbg-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Admin scripts: gallery editor and the media library star.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( $hook ) {
		$screen     = get_current_screen();
		$is_gallery = $screen && WBG_TYPE === $screen->post_type && in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_gallery && 'upload.php' !== $hook ) {
			return;
		}

		$deps = array( 'jquery' );
		if ( $is_gallery ) {
			wp_enqueue_media();
			$deps[] = 'jquery-ui-sortable';
			$deps[] = 'jquery-touch-punch';
		}

		wp_enqueue_style( 'wbg-admin', WBG_URL . 'assets/admin.css', array(), WBG_VERSION );
		wp_enqueue_script( 'wbg-admin', WBG_URL . 'assets/admin.js', $deps, WBG_VERSION, true );
		wp_localize_script(
			'wbg-admin',
			'wbgData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wbg_admin' ),
				'i18n'    => array(
					'choose' => __( 'Choose images', 'wb-gallery' ),
					'add'    => __( 'Add to gallery', 'wb-gallery' ),
					'images' => __( 'images', 'wb-gallery' ),
					'remove' => __( 'Remove from gallery', 'wb-gallery' ),
					'star'   => __( 'Show in the home page slider', 'wb-gallery' ),
					'error'  => __( 'Something went wrong. Please try again.', 'wb-gallery' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Import from Envira
	 * ------------------------------------------------------------------- */

	/**
	 * Envira's galleries, read straight from the database so this works whether
	 * or not Envira is still switched on.
	 *
	 * @return array
	 */
	private static function envira_galleries() {
		global $wpdb;
		return $wpdb->get_results( "SELECT ID, post_title, post_name FROM {$wpdb->posts} WHERE post_type = 'envira' AND post_status IN ('publish','draft','private') ORDER BY ID ASC" );
	}

	/**
	 * An Envira gallery's images in the order Envira shows them.
	 *
	 * @param array $data Envira's stored gallery data.
	 * @return array [ int[] ids, string description of the order ]
	 */
	private static function ordered_ids( $data ) {
		$items = isset( $data['gallery'] ) && is_array( $data['gallery'] ) ? $data['gallery'] : array();
		_prime_post_caches( array_map( 'absint', array_keys( $items ) ), false, false );

		$rows = array();
		foreach ( $items as $id => $item ) {
			$id   = absint( $id );
			$item = is_array( $item ) ? $item : array();
			if ( ! $id || 'attachment' !== get_post_type( $id ) || ( isset( $item['status'] ) && 'pending' === $item['status'] ) ) {
				continue;
			}
			$rows[] = array(
				'id'    => $id,
				'title' => isset( $item['title'] ) ? (string) $item['title'] : '',
				'date'  => (string) get_post_field( 'post_date', $id ),
				'src'   => isset( $item['src'] ) ? (string) $item['src'] : '',
			);
		}

		// Envira can sort a gallery automatically instead of using the arranged order.
		$config = isset( $data['config'] ) && is_array( $data['config'] ) ? $data['config'] : array();
		$sort   = '';
		foreach ( array( 'sort_order', 'random' ) as $key ) {
			if ( isset( $config[ $key ] ) && ! is_array( $config[ $key ] ) && '' === $sort ) {
				$sort = strtolower( (string) $config[ $key ] );
			}
		}
		$desc  = isset( $config['sorting_direction'] ) && 'DESC' === strtoupper( (string) $config['sorting_direction'] );
		$field = array(
			'title'        => 'title',
			'src'          => 'src',
			'date'         => 'date',
			'publish_date' => 'date',
		);
		$order = __( 'as arranged in Envira', 'wb-gallery' );

		if ( isset( $field[ $sort ] ) ) {
			$by = $field[ $sort ];
			usort(
				$rows,
				static function ( $a, $b ) use ( $by, $desc ) {
					$cmp = strnatcasecmp( $a[ $by ], $b[ $by ] );
					return $desc ? -$cmp : $cmp;
				}
			);
			/* translators: 1: field, 2: direction */
			$order = sprintf( __( 'sorted by %1$s, %2$s (as Envira was set to)', 'wb-gallery' ), $by, $desc ? __( 'descending', 'wb-gallery' ) : __( 'ascending', 'wb-gallery' ) );
		} elseif ( in_array( $sort, array( '1', 'rand', 'random' ), true ) ) {
			$order = __( 'Envira was shuffling this gallery; kept the stored order', 'wb-gallery' );
		}

		return array( wp_list_pluck( $rows, 'id' ), $order );
	}

	/**
	 * The page an Envira gallery lives on: the page that embeds it, or failing
	 * that a page with the same name as the gallery.
	 *
	 * @param object $envira Envira gallery row (ID, post_title, post_name).
	 * @return int Page ID or 0.
	 */
	private static function detect_page( $envira ) {
		global $wpdb;
		$pattern = 'envira-gallery.{0,40}id=[^0-9]{0,4}' . (int) $envira->ID . '[^0-9]';

		$page_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content REGEXP %s ORDER BY ID ASC LIMIT 1", $pattern ) );
		if ( ! $page_id ) {
			$page_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_status = 'publish' AND p.post_type = 'page' AND m.meta_key = '_elementor_data' AND m.meta_value REGEXP %s ORDER BY p.ID ASC LIMIT 1", $pattern ) );
		}
		if ( ! $page_id ) {
			foreach ( array_unique( array( sanitize_title( $envira->post_title ), (string) $envira->post_name ) ) as $slug ) {
				$page = '' !== $slug ? get_page_by_path( $slug ) : null;
				if ( $page && 'publish' === $page->post_status ) {
					$page_id = (int) $page->ID;
					break;
				}
			}
		}
		return $page_id;
	}

	/**
	 * Copy every Envira gallery into WB Gallery. Envira's own data is only read,
	 * never changed. Running it again refreshes the copies from Envira.
	 *
	 * @return array Report rows.
	 */
	private static function import_all() {
		$report  = array();
		$claimed = array();

		foreach ( self::envira_galleries() as $envira ) {
			$data = get_post_meta( $envira->ID, '_eg_gallery_data', true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			list( $ids, $order ) = self::ordered_ids( $data );
			if ( empty( $ids ) ) {
				continue;
			}

			$existing = get_posts(
				array(
					'post_type'      => WBG_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_wbg_envira_id',
					'meta_value'     => (string) $envira->ID,
				)
			);

			if ( $existing ) {
				$gallery_id = (int) $existing[0];
			} else {
				$gallery_id = wp_insert_post(
					array(
						'post_type'   => WBG_TYPE,
						'post_status' => 'publish',
						/* translators: %d: gallery number */
						'post_title'  => '' !== trim( $envira->post_title ) ? $envira->post_title : sprintf( __( 'Gallery %d', 'wb-gallery' ), $envira->ID ),
					)
				);
				if ( ! $gallery_id || is_wp_error( $gallery_id ) ) {
					continue;
				}
				update_post_meta( $gallery_id, '_wbg_envira_id', (string) $envira->ID );
				update_post_meta( $gallery_id, '_wbg_envira_slug', (string) $envira->post_name );
			}

			update_post_meta( $gallery_id, WBG_META_IMAGES, $ids );

			if ( ! (int) get_post_meta( $gallery_id, '_wbg_page_id', true ) ) {
				$page_id = self::detect_page( $envira );
				// A page can only show one gallery: first come, first served.
				if ( $page_id && ! WBG_Galleries::for_page( $page_id ) && ! isset( $claimed[ $page_id ] ) ) {
					update_post_meta( $gallery_id, '_wbg_page_id', $page_id );
					$claimed[ $page_id ] = true;
				}
			}
			$url = WBG_Galleries::page_url( $gallery_id );
			do_action( 'wbg_gallery_imported', $gallery_id );

			$report[] = array(
				'id'    => $gallery_id,
				'title' => get_the_title( $gallery_id ),
				'count' => count( $ids ),
				'order' => $order,
				'url'   => $url,
				'new'   => empty( $existing ),
			);
		}

		return $report;
	}

	/**
	 * Import button handler.
	 */
	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wb-gallery' ) );
		}
		check_admin_referer( 'wbg_import' );
		set_transient( 'wbg_import_report_' . get_current_user_id(), self::import_all(), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . WBG_TYPE . '&page=wbg-import&done=1' ) );
		exit;
	}

	/**
	 * Import screen.
	 */
	public static function render_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$found  = self::envira_galleries();
		$report = get_transient( 'wbg_import_report_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import from Envira Gallery', 'wb-gallery' ); ?> <span style="font-size:13px;color:#646970">v<?php echo esc_html( WBG_VERSION ); ?></span></h1>

			<?php if ( isset( $_GET['done'] ) && is_array( $report ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p><strong>
					<?php
					/* translators: %d: number of galleries */
					echo esc_html( sprintf( _n( '%d gallery imported.', '%d galleries imported.', count( $report ), 'wb-gallery' ), count( $report ) ) );
					?>
				</strong></p></div>
				<table class="widefat striped" style="max-width:1100px">
					<thead><tr>
						<th><?php esc_html_e( 'Gallery', 'wb-gallery' ); ?></th>
						<th><?php esc_html_e( 'Images', 'wb-gallery' ); ?></th>
						<th><?php esc_html_e( 'Order', 'wb-gallery' ); ?></th>
						<th><?php esc_html_e( 'Shown on page', 'wb-gallery' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $report as $row ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( get_edit_post_link( $row['id'] ) ); ?>"><?php echo esc_html( $row['title'] ); ?></a><?php echo $row['new'] ? '' : ' ' . esc_html__( '(refreshed)', 'wb-gallery' ); ?></td>
							<td><?php echo (int) $row['count']; ?></td>
							<td><?php echo esc_html( $row['order'] ); ?></td>
							<td><?php echo '' !== $row['url'] ? '<a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['url'] ) . '</a>' : esc_html__( 'No matching page found. Open the gallery and choose one under "Show on this page".', 'wb-gallery' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<br />
			<?php endif; ?>

			<?php if ( empty( $found ) ) : ?>
				<p><?php esc_html_e( 'No Envira galleries were found on this site.', 'wb-gallery' ); ?></p>
			<?php else : ?>
				<p style="max-width:760px">
					<?php
					/* translators: %d: number of galleries */
					echo esc_html( sprintf( _n( 'Found %d Envira gallery.', 'Found %d Envira galleries.', count( $found ), 'wb-gallery' ), count( $found ) ) );
					echo ' ';
					esc_html_e( 'Importing copies each one into WB Gallery with its images in the same order. Envira and its galleries are not changed, and no images are moved or duplicated.', 'wb-gallery' );
					?>
				</p>
				<p style="max-width:760px"><?php esc_html_e( 'Running the import again refreshes the copies from Envira, replacing any reordering you have done in WB Gallery since.', 'wb-gallery' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="wbg_import" />
					<?php wp_nonce_field( 'wbg_import' ); ?>
					<?php submit_button( __( 'Import all Envira galleries', 'wb-gallery' ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/**
	 * Register the option.
	 */
	public static function register_settings() {
		register_setting(
			'wbg_settings_group',
			'wbg_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Clean the settings form.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$d     = wbg_default_settings();
		$num   = static function ( $key, $min, $max ) use ( $input, $d ) {
			return isset( $input[ $key ] ) ? max( $min, min( $max, (int) $input[ $key ] ) ) : $d[ $key ];
		};
		return array(
			'gallery_layout' => ( isset( $input['gallery_layout'] ) && in_array( $input['gallery_layout'], array( 'masonry', 'rows', 'grid' ), true ) ) ? $input['gallery_layout'] : 'masonry',
			'thumb_size'     => ( isset( $input['thumb_size'] ) && in_array( $input['thumb_size'], array( 'small', 'medium', 'large' ), true ) ) ? $input['thumb_size'] : 'medium',
			'gap'            => $num( 'gap', 0, 40 ),
			'show_titles'    => empty( $input['show_titles'] ) ? 0 : 1,
			'slider_count'   => $num( 'slider_count', 1, 30 ),
			'slider_seconds' => $num( 'slider_seconds', 2, 30 ),
			'slider_order'   => ( isset( $input['slider_order'] ) && 'newest' === $input['slider_order'] ) ? 'newest' : 'random',
			'slider_height'  => $num( 'slider_height', 30, 100 ),
			'slider_titles'  => empty( $input['slider_titles'] ) ? 0 : 1,
			'home_latest'    => empty( $input['home_latest'] ) ? 0 : 1,
			'latest_days'    => isset( $input['latest_days'] ) ? max( 1, min( 3650, absint( $input['latest_days'] ) ) ) : 30,
			'latest_date'    => isset( $input['latest_date'] ) && in_array( $input['latest_date'], array( 'taken', 'added', 'none' ), true ) ? $input['latest_date'] : 'taken',
			'instagram_url'  => isset( $input['instagram_url'] ) ? sanitize_text_field( trim( (string) $input['instagram_url'] ) ) : '',
			'facebook_url'   => isset( $input['facebook_url'] ) ? sanitize_text_field( trim( (string) $input['facebook_url'] ) ) : '',
			'follow_band'    => empty( $input['follow_band'] ) ? 0 : 1,
			'follow_header'  => empty( $input['follow_header'] ) ? 0 : 1,
			'follow_text'    => isset( $input['follow_text'] ) ? sanitize_text_field( $input['follow_text'] ) : '',
			'home_tiles'     => empty( $input['home_tiles'] ) ? 0 : 1,
			'home_posts'     => empty( $input['home_posts'] ) ? 0 : 1,
			'footer_text'    => isset( $input['footer_text'] ) ? sanitize_text_field( $input['footer_text'] ) : '',
			'home_heading'     => isset( $input['home_heading'] ) ? sanitize_text_field( $input['home_heading'] ) : '',
			'home_intro'       => isset( $input['home_intro'] ) ? sanitize_textarea_field( $input['home_intro'] ) : '',
			'footer_statement' => isset( $input['footer_statement'] ) ? sanitize_text_field( $input['footer_statement'] ) : '',
			'footer_cta'       => isset( $input['footer_cta'] ) ? sanitize_text_field( $input['footer_cta'] ) : '',
			'contact_intro'    => isset( $input['contact_intro'] ) ? sanitize_textarea_field( $input['contact_intro'] ) : '',
			'contact_email'    => ( isset( $input['contact_email'] ) && is_email( $input['contact_email'] ) ) ? sanitize_email( $input['contact_email'] ) : '',
			'contact_show'     => empty( $input['contact_show'] ) ? 0 : 1,
			'contact_shortcode' => isset( $input['contact_shortcode'] ) ? sanitize_text_field( $input['contact_shortcode'] ) : '',
			'openai_key'       => ( isset( $input['openai_key'] ) && '' !== trim( (string) $input['openai_key'] ) ) ? sanitize_text_field( trim( (string) $input['openai_key'] ) ) : ( function_exists( 'wbg_get_settings' ) ? (string) wbg_get_settings()['openai_key'] : '' ),
			'openai_model'     => isset( $input['openai_model'] ) ? sanitize_text_field( $input['openai_model'] ) : '',
		);
	}

	/**
	 * Settings screen.
	 */
	public static function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = wbg_get_settings();
		$n = 'wbg_settings';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Gallery and theme settings', 'wb-gallery' ); ?> <span style="font-size:13px;color:#646970">v<?php echo esc_html( WBG_VERSION ); ?></span></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'wbg_settings_group' ); ?>

				<h2><?php esc_html_e( 'Galleries', 'wb-gallery' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Layout', 'wb-gallery' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[gallery_layout]" value="masonry" <?php checked( $s['gallery_layout'], 'masonry' ); ?> /> <?php esc_html_e( 'Columns: every photo whole, packed into columns', 'wb-gallery' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[gallery_layout]" value="rows" <?php checked( $s['gallery_layout'], 'rows' ); ?> /> <?php esc_html_e( 'Rows: every photo whole, in rows of equal height', 'wb-gallery' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[gallery_layout]" value="grid" <?php checked( $s['gallery_layout'], 'grid' ); ?> /> <?php esc_html_e( 'Grid: square thumbnails, the most photos on screen', 'wb-gallery' ); ?></label>
							<p class="description"><?php esc_html_e( 'This is what visitors see first. They can switch between the three on the gallery page.', 'wb-gallery' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-thumb"><?php esc_html_e( 'Thumbnail size', 'wb-gallery' ); ?></label></th>
						<td>
							<select id="wbg-thumb" name="<?php echo esc_attr( $n ); ?>[thumb_size]">
								<option value="small" <?php selected( $s['thumb_size'], 'small' ); ?>><?php esc_html_e( 'Small (more photos on screen)', 'wb-gallery' ); ?></option>
								<option value="medium" <?php selected( $s['thumb_size'], 'medium' ); ?>><?php esc_html_e( 'Medium', 'wb-gallery' ); ?></option>
								<option value="large" <?php selected( $s['thumb_size'], 'large' ); ?>><?php esc_html_e( 'Large', 'wb-gallery' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-gap"><?php esc_html_e( 'Gap between images', 'wb-gallery' ); ?></label></th>
						<td><input type="number" id="wbg-gap" class="small-text" min="0" max="40" name="<?php echo esc_attr( $n ); ?>[gap]" value="<?php echo esc_attr( $s['gap'] ); ?>" /> px</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Titles', 'wb-gallery' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_titles]" value="1" <?php checked( $s['show_titles'] ); ?> /> <?php esc_html_e( 'Show the image title when hovering a thumbnail', 'wb-gallery' ); ?></label>
						<p class="description"><?php esc_html_e( 'Titles that are just file names (like WB_07355 or "default") are never shown.', 'wb-gallery' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Home page slider', 'wb-gallery' ); ?></h2>
				<p><?php esc_html_e( 'Shortcode:', 'wb-gallery' ); ?> <code>[wb_slider]</code></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wbg-count"><?php esc_html_e( 'Number of slides', 'wb-gallery' ); ?></label></th>
						<td><input type="number" id="wbg-count" class="small-text" min="1" max="30" name="<?php echo esc_attr( $n ); ?>[slider_count]" value="<?php echo esc_attr( $s['slider_count'] ); ?>" />
						<p class="description"><?php esc_html_e( 'If you have more favourites than this, a different selection is shown each time.', 'wb-gallery' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Which favourites', 'wb-gallery' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[slider_order]" value="random" <?php checked( $s['slider_order'], 'random' ); ?> /> <?php esc_html_e( 'A random selection, in random order', 'wb-gallery' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[slider_order]" value="newest" <?php checked( $s['slider_order'], 'newest' ); ?> /> <?php esc_html_e( 'The most recently uploaded, newest first', 'wb-gallery' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-secs"><?php esc_html_e( 'Seconds per slide', 'wb-gallery' ); ?></label></th>
						<td><input type="number" id="wbg-secs" class="small-text" min="2" max="30" name="<?php echo esc_attr( $n ); ?>[slider_seconds]" value="<?php echo esc_attr( $s['slider_seconds'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-height"><?php esc_html_e( 'Height', 'wb-gallery' ); ?></label></th>
						<td><input type="number" id="wbg-height" class="small-text" min="30" max="100" name="<?php echo esc_attr( $n ); ?>[slider_height]" value="<?php echo esc_attr( $s['slider_height'] ); ?>" /> <?php esc_html_e( '% of the screen height (100 = full screen)', 'wb-gallery' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Captions', 'wb-gallery' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[slider_titles]" value="1" <?php checked( $s['slider_titles'] ); ?> /> <?php esc_html_e( 'Show the image title on each slide', 'wb-gallery' ); ?></label>
						<p class="description"><?php esc_html_e( 'Shown small in the corner, with a link to the gallery the image is in.', 'wb-gallery' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Wording', 'wb-gallery' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Leave a box empty to use the wording shown in grey.', 'wb-gallery' ); ?></p>
				<?php $wbt_texts = function_exists( 'wbt_default_texts' ) ? wbt_default_texts() : array(); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wbg-heading"><?php esc_html_e( 'Home page headline', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-heading" class="large-text" name="<?php echo esc_attr( $n ); ?>[home_heading]" value="<?php echo esc_attr( $s['home_heading'] ); ?>" placeholder="<?php echo esc_attr( isset( $wbt_texts['home_heading'] ) ? $wbt_texts['home_heading'] : '' ); ?>" />
						<p class="description"><?php esc_html_e( 'The main heading search engines read. Each comma starts a new line.', 'wb-gallery' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-intro-text"><?php esc_html_e( 'Home page introduction', 'wb-gallery' ); ?></label></th>
						<td><textarea id="wbg-intro-text" class="large-text" rows="3" name="<?php echo esc_attr( $n ); ?>[home_intro]" placeholder="<?php echo esc_attr( isset( $wbt_texts['home_intro'] ) ? $wbt_texts['home_intro'] : '' ); ?>"><?php echo esc_textarea( $s['home_intro'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-statement"><?php esc_html_e( 'Footer statement', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-statement" class="large-text" name="<?php echo esc_attr( $n ); ?>[footer_statement]" value="<?php echo esc_attr( $s['footer_statement'] ); ?>" placeholder="<?php echo esc_attr( isset( $wbt_texts['footer_statement'] ) ? $wbt_texts['footer_statement'] : '' ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-footer"><?php esc_html_e( 'Copyright line', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-footer" class="large-text" name="<?php echo esc_attr( $n ); ?>[footer_text]" value="<?php echo esc_attr( $s['footer_text'] ); ?>" placeholder="<?php echo esc_attr( isset( $wbt_texts['footer_text'] ) ? $wbt_texts['footer_text'] : '' ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-cta"><?php esc_html_e( 'Footer invitation', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-cta" class="large-text" name="<?php echo esc_attr( $n ); ?>[footer_cta]" value="<?php echo esc_attr( $s['footer_cta'] ); ?>" placeholder="<?php echo esc_attr( isset( $wbt_texts['footer_cta'] ) ? $wbt_texts['footer_cta'] : '' ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Home page sections', 'wb-gallery' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[home_latest]" value="1" <?php checked( $s['home_latest'] ); ?> /> <?php esc_html_e( 'Just added: a scrolling line of the 20 newest photographs', 'wb-gallery' ); ?></label><br />
							<label style="margin-left:24px"><?php esc_html_e( 'Date on each:', 'wb-gallery' ); ?>
								<select name="<?php echo esc_attr( $n ); ?>[latest_date]">
									<option value="taken" <?php selected( $s['latest_date'], 'taken' ); ?>><?php esc_html_e( 'Month and year taken (or added, if the file has no date)', 'wb-gallery' ); ?></option>
									<option value="added" <?php selected( $s['latest_date'], 'added' ); ?>><?php esc_html_e( 'Month and year added to the site', 'wb-gallery' ); ?></option>
									<option value="none" <?php selected( $s['latest_date'], 'none' ); ?>><?php esc_html_e( 'No date', 'wb-gallery' ); ?></option>
								</select>
							</label><br />
							<label style="margin-left:24px"><?php esc_html_e( 'Only photographs taken in the last', 'wb-gallery' ); ?>
								<input type="number" min="1" max="3650" step="1" style="width:80px" name="<?php echo esc_attr( $n ); ?>[latest_days]" value="<?php echo esc_attr( $s['latest_days'] ); ?>" />
								<?php esc_html_e( 'days, going by the date the camera saved in the file. A file with no date in it goes by the day it was added.', 'wb-gallery' ); ?>
							</label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[home_tiles]" value="1" <?php checked( $s['home_tiles'] ); ?> /> <?php esc_html_e( 'Galleries', 'wb-gallery' ); ?></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[home_posts]" value="1" <?php checked( $s['home_posts'] ); ?> /> <?php esc_html_e( 'Latest explores (blog posts)', 'wb-gallery' ); ?></label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Instagram and Facebook', 'wb-gallery' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Shown in the header, in a large "Follow" band above the footer on every page, in the footer and on the contact page.', 'wb-gallery' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wbg-instagram"><?php esc_html_e( 'Instagram', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-instagram" class="regular-text" name="<?php echo esc_attr( $n ); ?>[instagram_url]" value="<?php echo esc_attr( $s['instagram_url'] ); ?>" placeholder="@yourname" />
						<p class="description"><?php esc_html_e( 'Your @name or the full address. Left empty, the name saved in the Social Share plugin is used.', 'wb-gallery' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-facebook"><?php esc_html_e( 'Facebook page', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-facebook" class="regular-text" name="<?php echo esc_attr( $n ); ?>[facebook_url]" value="<?php echo esc_attr( $s['facebook_url'] ); ?>" placeholder="https://www.facebook.com/yourpage" />
						<p class="description"><?php esc_html_e( 'The address of your page: open it in a browser and copy the address.', 'wb-gallery' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Where', 'wb-gallery' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[follow_header]" value="1" <?php checked( $s['follow_header'] ); ?> /> <?php esc_html_e( 'In the header, beside the menu', 'wb-gallery' ); ?></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[follow_band]" value="1" <?php checked( $s['follow_band'] ); ?> /> <?php esc_html_e( 'Large "Follow" band above the footer', 'wb-gallery' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-follow-text"><?php esc_html_e( 'Line in the Follow band', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-follow-text" class="large-text" name="<?php echo esc_attr( $n ); ?>[follow_text]" value="<?php echo esc_attr( $s['follow_text'] ); ?>" placeholder="<?php echo esc_attr( isset( $wbt_texts['follow_text'] ) ? $wbt_texts['follow_text'] : '' ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Quick Post (AI writing)', 'wb-gallery' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Quick Post uses OpenAI to name photographs and draft posts. If the Social Share plugin already has a key saved, leave these empty and that key is used.', 'wb-gallery' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wbg-ai-key"><?php esc_html_e( 'OpenAI API key', 'wb-gallery' ); ?></label></th>
						<td><input type="password" id="wbg-ai-key" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( $n ); ?>[openai_key]" value="" placeholder="<?php echo '' !== $s['openai_key'] ? esc_attr__( 'Saved. Leave blank to keep it.', 'wb-gallery' ) : esc_attr__( 'Empty: uses the Social Share key', 'wb-gallery' ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-ai-model"><?php esc_html_e( 'Model', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-ai-model" class="regular-text" name="<?php echo esc_attr( $n ); ?>[openai_model]" value="<?php echo esc_attr( $s['openai_model'] ); ?>" placeholder="<?php esc_attr_e( 'Empty: same as Social Share', 'wb-gallery' ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Contact page', 'wb-gallery' ); ?></h2>
				<p class="description"><?php esc_html_e( 'The page with the address /contact/ uses the theme\'s contact layout automatically. Any other page can use it by choosing the "Contact" template.', 'wb-gallery' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="wbg-contact-intro"><?php esc_html_e( 'Introduction', 'wb-gallery' ); ?></label></th>
						<td><textarea id="wbg-contact-intro" class="large-text" rows="3" name="<?php echo esc_attr( $n ); ?>[contact_intro]" placeholder="<?php echo esc_attr( isset( $wbt_texts['contact_intro'] ) ? $wbt_texts['contact_intro'] : '' ); ?>"><?php echo esc_textarea( $s['contact_intro'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-contact-email"><?php esc_html_e( 'Send messages to', 'wb-gallery' ); ?></label></th>
						<td>
							<input type="email" id="wbg-contact-email" class="regular-text" name="<?php echo esc_attr( $n ); ?>[contact_email]" value="<?php echo esc_attr( $s['contact_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" /><br />
							<label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[contact_show]" value="1" <?php checked( $s['contact_show'] ); ?> /> <?php esc_html_e( 'Also show this address on the contact page', 'wb-gallery' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wbg-contact-sc"><?php esc_html_e( 'Use another form instead', 'wb-gallery' ); ?></label></th>
						<td><input type="text" id="wbg-contact-sc" class="regular-text" name="<?php echo esc_attr( $n ); ?>[contact_shortcode]" value="<?php echo esc_attr( $s['contact_shortcode'] ); ?>" placeholder="[wpforms id=&quot;123&quot;]" />
						<p class="description"><?php esc_html_e( 'Leave empty to use the theme\'s own form. To keep your WPForms form, paste its shortcode here.', 'wb-gallery' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
