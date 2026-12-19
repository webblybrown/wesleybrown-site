<?php
/**
 * Quick Rename: edit the title, alt text and FILE NAME of photographs already
 * in the Media Library, many at a time.
 *
 * Renaming a file renames every size of it on disk, updates WordPress's
 * records, corrects the address anywhere it appears in posts and pages, and
 * remembers the old address so that links and search results that still use
 * it are sent to the new one.
 */

defined( 'ABSPATH' ) || exit;

class WBT_Rename {

	const PER_PAGE = 24;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_file' ), 1 );
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'name_on_upload' ) );

		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'media_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( __CLASS__, 'bulk_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'wp_ajax_wbt_rename_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_wbt_rename_suggest', array( __CLASS__, 'ajax_suggest' ) );
	}

	/**
	 * Screen address.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'wbt-quick-rename' ), $args ), admin_url( 'upload.php' ) );
	}

	/**
	 * Menu: Media > Quick Rename.
	 */
	public static function menu() {
		add_media_page( __( 'Quick Rename', 'wb-gallery' ), __( 'Quick Rename', 'wb-gallery' ), 'upload_files', 'wbt-quick-rename', array( __CLASS__, 'render' ) );
	}

	/**
	 * Scripts.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( $hook ) {
		if ( 'media_page_wbt-quick-rename' !== $hook ) {
			return;
		}
		$base = get_template_directory_uri() . '/assets/';
		wp_enqueue_style( 'wbt-rename', $base . 'rename.css', array(), WBT_VERSION );
		wp_enqueue_script( 'wbt-rename', $base . 'rename.js', array(), WBT_VERSION, true );
		wp_localize_script(
			'wbt-rename',
			'wbtRename',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wbt_rename' ),
				'hasAi'   => class_exists( 'WBT_Quickpost' ) && '' !== WBT_Quickpost::api_key(),
			)
		);
	}

	/**
	 * "Quick rename" link under each image in the Media Library list.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Attachment.
	 * @return array
	 */
	public static function row_action( $actions, $post ) {
		if ( wp_attachment_is_image( $post->ID ) && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['wbt_rename'] = '<a href="' . esc_url( self::url( array( 'ids' => $post->ID ) ) ) . '">' . esc_html__( 'Quick rename', 'wb-gallery' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Bulk action in the Media Library list.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_action( $actions ) {
		$actions['wbt_rename'] = __( 'Quick rename', 'wb-gallery' );
		return $actions;
	}

	/**
	 * Bulk action: open the selected images in Quick Rename.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $ids      Attachment IDs.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( 'wbt_rename' !== $action ) {
			return $redirect;
		}
		return self::url( array( 'ids' => implode( ',', array_map( 'absint', (array) $ids ) ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Renaming a file
	 * ------------------------------------------------------------------- */

	/**
	 * Rename an attachment's file and every size made from it.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $name New file name, without the extension.
	 * @return string|WP_Error The new file name.
	 */
	public static function rename_file( $id, $name ) {
		global $wpdb;

		$file = get_attached_file( $id, true );
		$meta = wp_get_attachment_metadata( $id, true );
		if ( ! $file || ! file_exists( $file ) ) {
			return new WP_Error( 'wbt_rename', __( 'The file is missing from the server, so it cannot be renamed.', 'wb-gallery' ) );
		}
		$meta = is_array( $meta ) ? $meta : array();

		$dir    = trailingslashit( dirname( $file ) );
		$ext    = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$main   = pathinfo( $file, PATHINFO_FILENAME );
		// Large uploads are stored as "name-scaled.jpg" with the original kept beside them.
		$scaled = ! empty( $meta['original_image'] ) && '-scaled' === substr( $main, -7 );
		$old    = $scaled ? substr( $main, 0, -7 ) : $main;

		$new = trim( substr( sanitize_title( $name ), 0, 110 ), '-' );
		if ( '' === $new ) {
			return new WP_Error( 'wbt_rename', __( 'Type a file name using letters or numbers.', 'wb-gallery' ) );
		}
		if ( $new === $old ) {
			return wp_basename( $file );
		}

		// If another file already has that name, WordPress's usual -1, -2 is added.
		$new = pathinfo( wp_unique_filename( $dir, $new . '.' . $ext ), PATHINFO_FILENAME );

		// Every file that belongs to this image: old name => new name.
		$moves = array( wp_basename( $file ) => $new . ( $scaled ? '-scaled' : '' ) . '.' . $ext );
		if ( ! empty( $meta['original_image'] ) ) {
			$moves[ $meta['original_image'] ] = $new . '.' . strtolower( pathinfo( $meta['original_image'], PATHINFO_EXTENSION ) );
		}
		$sizes = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();
		foreach ( $sizes as $key => $size ) {
			if ( empty( $size['file'] ) || 0 !== strpos( $size['file'], $old ) ) {
				continue;
			}
			$moves[ $size['file'] ]        = $new . substr( $size['file'], strlen( $old ) );
			$sizes[ $key ]['file']         = $moves[ $size['file'] ];
		}

		foreach ( $moves as $from => $to ) {
			if ( file_exists( $dir . $to ) ) {
				return new WP_Error( 'wbt_rename', __( 'A file with that name already exists. Try a slightly different name.', 'wb-gallery' ) );
			}
		}

		$moved = array();
		foreach ( $moves as $from => $to ) {
			if ( ! file_exists( $dir . $from ) ) {
				continue; // A size that was never made, or was removed.
			}
			if ( ! @rename( $dir . $from, $dir . $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
				foreach ( $moved as $undo_from => $undo_to ) {
					@rename( $dir . $undo_to, $dir . $undo_from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
				}
				return new WP_Error( 'wbt_rename', __( 'The server would not rename the file (a permissions problem). Nothing was changed.', 'wb-gallery' ) );
			}
			$moved[ $from ] = $to;
		}

		// WordPress's own records.
		$uploads  = wp_get_upload_dir();
		$relative = ltrim( str_replace( trailingslashit( $uploads['basedir'] ), '', $dir ), '/' );
		update_attached_file( $id, $dir . $moves[ wp_basename( $file ) ] );
		if ( ! empty( $meta ) ) {
			$meta['file'] = $relative . $moves[ wp_basename( $file ) ];
			if ( $sizes ) {
				$meta['sizes'] = $sizes;
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$meta['original_image'] = $moves[ $meta['original_image'] ];
			}
			wp_update_attachment_metadata( $id, $meta );
		}

		// Posts and pages that mention the old address, and a note of it for redirects.
		$base = trailingslashit( $uploads['baseurl'] ) . $relative;
		foreach ( $moved as $from => $to ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
					$base . $from,
					$base . $to,
					'%' . $wpdb->esc_like( $relative . $from ) . '%'
				)
			);
			add_post_meta( $id, '_wbt_old_file', $relative . $from . '|' . $relative . $to );
		}

		clean_post_cache( $id );
		return $moves[ wp_basename( $file ) ];
	}

	/**
	 * An address that used to be an image, before it was renamed: send the
	 * visitor (or search engine) to where the image is now.
	 */
	public static function redirect_old_file() {
		if ( ! is_404() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		global $wpdb;

		$uploads = wp_get_upload_dir();
		$base    = (string) wp_parse_url( trailingslashit( $uploads['baseurl'] ), PHP_URL_PATH );
		$path    = rawurldecode( (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) );
		if ( '' === $base || 0 !== strpos( $path, $base ) ) {
			return;
		}

		$old   = substr( $path, strlen( $base ) );
		$found = '';
		// Follow the trail in case the image was renamed more than once.
		for ( $i = 0; $i < 5; $i++ ) {
			$row = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wbt_old_file' AND meta_value LIKE %s ORDER BY meta_id DESC LIMIT 1", $wpdb->esc_like( $old . '|' ) . '%' ) );
			if ( ! $row ) {
				break;
			}
			$found = substr( $row, strlen( $old ) + 1 );
			$old   = $found;
		}

		if ( '' !== $found && file_exists( trailingslashit( $uploads['basedir'] ) . $found ) ) {
			wp_safe_redirect( trailingslashit( $uploads['baseurl'] ) . $found, 301 );
			exit;
		}
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------- */

	/**
	 * The image named in the request, or an error response.
	 *
	 * @return int
	 */
	private static function guard() {
		check_ajax_referer( 'wbt_rename', 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) || ! wp_attachment_is_image( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change that image.', 'wb-gallery' ) ), 403 );
		}
		return $id;
	}

	/**
	 * Save a row: title, alt text and file name.
	 */
	public static function ajax_save() {
		$id    = self::guard();
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$alt   = isset( $_POST['alt'] ) ? sanitize_text_field( wp_unslash( $_POST['alt'] ) ) : '';
		$name  = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';

		$file = wp_basename( (string) get_attached_file( $id, true ) );
		if ( '' !== trim( $name ) ) {
			$renamed = self::rename_file( $id, $name );
			if ( is_wp_error( $renamed ) ) {
				wp_send_json_error( array( 'message' => $renamed->get_error_message() ) );
			}
			$file = $renamed;
		}

		$post = array(
			'ID'         => $id,
			'post_title' => $title,
		);
		// The caption follows the title unless a different caption was written by hand.
		$old_title = get_the_title( $id );
		$caption   = (string) get_post_field( 'post_excerpt', $id );
		if ( '' === $caption || $caption === $old_title ) {
			$post['post_excerpt'] = $title;
		}
		wp_update_post( $post );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );

		wp_send_json_success(
			array(
				'file' => preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', $file ),
				'full' => $file,
			)
		);
	}

	/**
	 * Ask the AI to look at the photograph and suggest names. Nothing is saved.
	 */
	public static function ajax_suggest() {
		$id = self::guard();
		if ( ! class_exists( 'WBT_Quickpost' ) || '' === WBT_Quickpost::api_key() ) {
			wp_send_json_error( array( 'message' => __( 'No OpenAI key is saved.', 'wb-gallery' ) ) );
		}

		$context = isset( $_POST['context'] ) ? sanitize_text_field( wp_unslash( $_POST['context'] ) ) : '';
		$file    = get_attached_file( $id );
		$meta    = wp_get_attachment_metadata( $id );
		// The "large" copy is plenty for the AI and much quicker to send.
		if ( $file && is_array( $meta ) && ! empty( $meta['sizes']['large']['file'] ) && file_exists( trailingslashit( dirname( $file ) ) . $meta['sizes']['large']['file'] ) ) {
			$file = trailingslashit( dirname( $file ) ) . $meta['sizes']['large']['file'];
		}
		if ( ! $file || ! file_exists( $file ) ) {
			wp_send_json_error( array( 'message' => __( 'The file is missing from the server.', 'wb-gallery' ) ) );
		}

		// Work on a copy so the real file is never touched.
		$copy = wp_tempnam( 'wbt-rename' );
		if ( ! $copy || ! copy( $file, $copy ) ) {
			wp_send_json_error( array( 'message' => __( 'The photograph could not be read.', 'wb-gallery' ) ) );
		}
		$given = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$seen  = WBT_Quickpost::describe( $copy, $context, '', $given );
		wp_delete_file( $copy );

		if ( is_wp_error( $seen ) ) {
			wp_send_json_error( array( 'message' => $seen->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'title' => '' !== $given ? $given : $seen['title'],
				'alt'   => $seen['alt'],
				'file'  => trim( substr( sanitize_title( '' !== $given ? $given : $seen['title'] ), 0, 90 ), '-' ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Screen
	 * ------------------------------------------------------------------- */

	/**
	 * The Quick Rename screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification
		$show   = isset( $_GET['show'] ) && 'all' === $_GET['show'] ? 'all' : 'poor';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$picked = isset( $_GET['ids'] ) ? array_values( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ) ) ) : array();
		// phpcs:enable

		$where = "post_type = 'attachment' AND post_mime_type LIKE 'image/%'";
		$args  = array();
		if ( $picked ) {
			$where .= ' AND ID IN (' . implode( ',', $picked ) . ')';
		} else {
			if ( 'poor' === $show ) {
				// Titles that are really file names: camera numbers, "watermarked-...", "default", underscores.
				$where .= " AND ( post_title = '' OR post_title REGEXP '_|[0-9]{4}|^(img|dsc|dscf|dscn|pxl|wb|wes|watermarked|default|untitled|image)' )";
			}
			if ( '' !== $search ) {
				$where .= ' AND post_title LIKE %s';
				$args[] = '%' . $wpdb->esc_like( $search ) . '%';
			}
		}

		$count_sql = "SELECT COUNT(*) FROM {$wpdb->posts} WHERE {$where}";
		$rows_sql  = "SELECT ID FROM {$wpdb->posts} WHERE {$where} ORDER BY post_date DESC LIMIT %d OFFSET %d";
		// phpcs:disable WordPress.DB.PreparedSQL
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) );
		$ids   = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $rows_sql, array_merge( $args, array( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ) ) ) ) );
		// phpcs:enable
		$pages = (int) ceil( $total / self::PER_PAGE );
		_prime_post_caches( $ids, false, true );

		$keep = array_filter(
			array(
				'show' => $picked ? '' : $show,
				's'    => $search,
				'ids'  => $picked ? implode( ',', $picked ) : '',
			)
		);
		?>
		<div class="wrap wbt-rn">
			<h1><?php esc_html_e( 'Quick Rename', 'wb-gallery' ); ?> <span class="wbt-rn-version">v<?php echo esc_html( WBT_VERSION ); ?></span></h1>
			<p class="wbt-rn-lead"><?php esc_html_e( 'Give photographs a proper title, description and file name without opening each one. Renaming a file renames every size of it, fixes the address wherever it is used in posts and pages, and forwards the old address to the new one.', 'wb-gallery' ); ?></p>

			<?php if ( $picked ) : ?>
				<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'Show the whole library', 'wb-gallery' ); ?></a></p>
			<?php else : ?>
				<form class="wbt-rn-filter" method="get" action="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>">
					<input type="hidden" name="page" value="wbt-quick-rename" />
					<input type="hidden" name="show" value="<?php echo esc_attr( $show ); ?>" />
					<ul class="subsubsub">
						<li><a href="<?php echo esc_url( self::url( array( 'show' => 'poor' ) ) ); ?>"<?php echo 'poor' === $show ? ' class="current"' : ''; ?>><?php esc_html_e( 'Need a better name', 'wb-gallery' ); ?></a> |</li>
						<li><a href="<?php echo esc_url( self::url( array( 'show' => 'all' ) ) ); ?>"<?php echo 'all' === $show ? ' class="current"' : ''; ?>><?php esc_html_e( 'All photographs', 'wb-gallery' ); ?></a></li>
					</ul>
					<p class="search-box">
						<label class="screen-reader-text" for="wbt-rn-search"><?php esc_html_e( 'Search titles', 'wb-gallery' ); ?></label>
						<input type="search" id="wbt-rn-search" name="s" value="<?php echo esc_attr( $search ); ?>" />
						<button type="submit" class="button"><?php esc_html_e( 'Search titles', 'wb-gallery' ); ?></button>
					</p>
				</form>
			<?php endif; ?>

			<div class="wbt-rn-bar">
				<label for="wbt-rn-context"><?php esc_html_e( 'What are these photographs of? (helps the suggestions name the place)', 'wb-gallery' ); ?></label>
				<input type="text" id="wbt-rn-context" placeholder="<?php esc_attr_e( 'e.g. Broadmoor Hospital, Berkshire. Leave empty if the page is a mix.', 'wb-gallery' ); ?>" />
				<p class="wbt-rn-auto"><label><input type="checkbox" id="wbt-rn-auto" checked /> <?php esc_html_e( 'When I change a title, rename the file and rewrite the description to match, then save', 'wb-gallery' ); ?></label></p>
				<div class="wbt-rn-bar-buttons">
					<button type="button" class="button" id="wbt-rn-suggest-all"><?php esc_html_e( 'Suggest names for all shown', 'wb-gallery' ); ?></button>
					<button type="button" class="button button-primary" id="wbt-rn-save-all"><?php esc_html_e( 'Save all changes', 'wb-gallery' ); ?></button>
					<span class="wbt-rn-status" aria-live="polite">
						<?php
						/* translators: %s: number of photographs */
						echo esc_html( sprintf( _n( '%s photograph', '%s photographs', $total, 'wb-gallery' ), number_format_i18n( $total ) ) );
						?>
					</span>
				</div>
			</div>

			<?php if ( empty( $ids ) ) : ?>
				<p class="wbt-rn-none"><?php echo 'poor' === $show && '' === $search ? esc_html__( 'Every photograph has a real title. Choose "All photographs" to edit any of them.', 'wb-gallery' ) : esc_html__( 'No photographs match.', 'wb-gallery' ); ?></p>
			<?php endif; ?>

			<div class="wbt-rn-rows">
				<?php
				foreach ( $ids as $id ) {
					$file  = (string) get_attached_file( $id, true );
					$thumb = wp_get_attachment_image_src( $id, 'medium' );
					$full  = wp_get_attachment_url( $id );
					$stem  = preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) );
					$ext   = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
					?>
					<div class="wbt-rn-row" data-id="<?php echo (int) $id; ?>">
						<a class="wbt-rn-thumb" href="<?php echo esc_url( (string) $full ); ?>" target="_blank" rel="noopener">
							<?php if ( $thumb ) : ?>
								<img src="<?php echo esc_url( $thumb[0] ); ?>" alt="" loading="lazy" />
							<?php endif; ?>
						</a>
						<div class="wbt-rn-fields">
							<label><span><?php esc_html_e( 'Title', 'wb-gallery' ); ?></span>
								<input type="text" data-field="title" value="<?php echo esc_attr( get_the_title( $id ) ); ?>" />
							</label>
							<label><span><?php esc_html_e( 'Description (alt text)', 'wb-gallery' ); ?></span>
								<input type="text" data-field="alt" value="<?php echo esc_attr( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ); ?>" />
							</label>
							<label><span><?php esc_html_e( 'File name', 'wb-gallery' ); ?></span>
								<span class="wbt-rn-file"><input type="text" data-field="file" value="<?php echo esc_attr( $stem ); ?>" spellcheck="false" autocapitalize="off" /><em>.<?php echo esc_html( $ext ); ?></em></span>
							</label>
						</div>
						<div class="wbt-rn-actions">
							<button type="button" class="button wbt-rn-suggest"><?php esc_html_e( 'Suggest', 'wb-gallery' ); ?></button>
							<button type="button" class="button button-primary wbt-rn-save"><?php esc_html_e( 'Save', 'wb-gallery' ); ?></button>
							<span class="wbt-rn-note" aria-live="polite"></span>
						</div>
					</div>
					<?php
				}
				?>
			</div>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%', self::url( $keep ) ),
								'format'    => '',
								'current'   => $paged,
								'total'     => $pages,
								'prev_text' => '&lsaquo;',
								'next_text' => '&rsaquo;',
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------- Clues for naming a file ---------- */

	/**
	 * The words in a file or folder name that say something, with camera
	 * numbers, export leftovers and sizes taken out. "IMG_4032 copy" gives '',
	 * "Browning Barracks mess hall-2 edit" gives "Browning Barracks mess hall".
	 *
	 * @param string $name File name (with or without extension) or folder name.
	 * @return string
	 */
	public static function meaningful_words( $name ) {
		$name = preg_replace( '/\.(jpe?g|png|webp|heic|tiff?|dng|cr[23]|nef|arw|raf)$/i', '', (string) $name );
		$name = preg_replace( '/[_\-.+]+/', ' ', $name );
		$keep = array();
		foreach ( preg_split( '/\s+/', trim( $name ) ) as $word ) {
			$low = strtolower( $word );
			if ( '' === $low ) {
				continue;
			}
			// Camera and phone prefixes, export leftovers, sizes, hashes, bare numbers.
			if ( preg_match( '/^(img|dsc[fn]?|dscn|mg|pxl|gopr|dji|p\d{7}|wb|mvimg|photo|image|picture|pic|scan|untitled|default|file)\d*$/', $low )
				|| preg_match( '/^(copy|edit(ed)?|final|export(ed)?|web|small|large|full|hires|lowres|hdr|stack(ed)?|pano|enhanced|nr|watermark(ed)?|scaled|jpe?g|lr|ps|v\d+|x\d+|\d+x\d+|\d+px)$/', $low )
				|| preg_match( '/^\d{5,}$/', $low )
				|| ( strlen( $low ) >= 8 && preg_match( '/^[0-9a-f]+$/', $low ) )
				|| ( preg_match( '/\d/', $low ) && preg_match( '/^[a-z]{1,4}\d{3,}[a-z]?$/', $low ) ) ) {
				continue;
			}
			$keep[] = $word;
		}
		// A number between words is part of the name ("Portra 400 pier"); one at
		// either end is a sequence number or a date.
		while ( $keep && preg_match( '/^\d+$/', end( $keep ) ) ) {
			array_pop( $keep );
		}
		while ( $keep && preg_match( '/^\d+$/', reset( $keep ) ) ) {
			array_shift( $keep );
		}
		return count( $keep ) && strlen( implode( '', $keep ) ) >= 3 ? implode( ' ', $keep ) : '';
	}

	/**
	 * A folder name worth naming photographs after, or '' for the folders
	 * every export ends up in ("Export", "JPEG", "Downloads", "100APPLE").
	 *
	 * @param string $path Folder path or name, e.g. "2019/Browning Barracks/Export".
	 * @return string
	 */
	public static function folder_subject( $path ) {
		$parts = array_reverse( array_filter( preg_split( '#[/\\\\]+#', (string) $path ) ) );
		foreach ( array_slice( $parts, 0, 3 ) as $part ) {
			$low = strtolower( trim( $part ) );
			if ( preg_match( '/^(exports?|exported|jpe?gs?|web|final|finals|edits?|edited|processed|output|lightroom|photos?|pictures|images|downloads?|desktop|documents|dcim|camera roll|new folder|untitled folder|temp|tmp|raw|to upload|uploads?|icloud drive|on my ipad|\d{3}[a-z_]{4,5}|\d{4}|\d{4}[-_ ]\d{2}([-_ ]\d{2})?)$/', $low ) ) {
				continue;
			}
			$words = self::meaningful_words( $part );
			if ( '' !== $words ) {
				return $words;
			}
		}
		return '';
	}

	/**
	 * Everything that came with a photograph that helps name it: its folder,
	 * the words in its own file name, and the title, caption and keywords
	 * saved inside it (Lightroom writes these on export).
	 *
	 * @param string $path     File on disk.
	 * @param string $original Its original file name.
	 * @param string $folder   The folder it came from, if the browser said.
	 * @return array [ folder, name, title, caption, keywords ]
	 */
	public static function clues( $path, $original, $folder = '' ) {
		$clues = array(
			'folder'   => self::folder_subject( $folder ),
			'name'     => self::meaningful_words( $original ),
			'title'    => '',
			'caption'  => '',
			'keywords' => '',
		);
		if ( ! function_exists( 'wp_read_image_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$inside = @wp_read_image_metadata( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( is_array( $inside ) ) {
			// Cameras write their own name or the file name as the "title": not a clue.
			$title = isset( $inside['title'] ) ? self::meaningful_words( trim( (string) $inside['title'] ) ) : '';
			$clues['title'] = '' !== $title ? sanitize_text_field( trim( (string) $inside['title'] ) ) : '';
			$caption        = isset( $inside['caption'] ) ? sanitize_text_field( trim( (string) $inside['caption'] ) ) : '';
			if ( '' !== $caption && ! preg_match( '/^(olympus|sony|canon|nikon|fujifilm|samsung|digital camera|processed with|created with)/i', $caption ) ) {
				$clues['caption'] = substr( $caption, 0, 300 );
			}
			if ( ! empty( $inside['keywords'] ) && is_array( $inside['keywords'] ) ) {
				$clues['keywords'] = sanitize_text_field( implode( ', ', array_slice( $inside['keywords'], 0, 15 ) ) );
			}
		}
		return $clues;
	}

	/**
	 * A file name from several parts, without saying a word twice:
	 * ( "Browning Barracks", "Aldershot", "Barracks mess hall" ) gives
	 * "browning-barracks-aldershot-mess-hall".
	 *
	 * @param string[] $parts Parts, most important first.
	 * @param int      $max   Longest name.
	 * @return string
	 */
	public static function join_name( $parts, $max = 90 ) {
		$seen = array();
		$out  = array();
		foreach ( $parts as $part ) {
			foreach ( explode( '-', sanitize_title( (string) $part ) ) as $word ) {
				if ( '' === $word || isset( $seen[ $word ] ) ) {
					continue;
				}
				$seen[ $word ] = true;
				$out[]         = $word;
			}
		}
		return trim( substr( implode( '-', $out ), 0, $max ), '-' );
	}

	/**
	 * Any image uploaded to the Media Library under a camera number
	 * ("IMG_4032.jpg") is renamed after the title saved inside it, when it has
	 * one. Files that already have a proper name are left alone.
	 *
	 * @param array $file The upload.
	 * @return array
	 */
	public static function name_on_upload( $file ) {
		if ( empty( $file['name'] ) || empty( $file['tmp_name'] ) || empty( $file['type'] ) || 0 !== strpos( (string) $file['type'], 'image/' ) ) {
			return $file;
		}
		if ( '' !== self::meaningful_words( $file['name'] ) ) {
			return $file;
		}
		$clues = self::clues( $file['tmp_name'], $file['name'] );
		$name  = self::join_name( array( $clues['title'] ) );
		$ext   = strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( strlen( $name ) >= 4 && '' !== $ext ) {
			$file['name'] = $name . '.' . ( 'jpeg' === $ext ? 'jpg' : $ext );
		}
		return $file;
	}
}
