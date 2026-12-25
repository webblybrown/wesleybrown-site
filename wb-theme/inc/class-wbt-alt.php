<?php
/**
 * Galleries > Alt text: writes a description for every photograph that has
 * none, one at a time, by showing the photograph to the AI. Each one can be
 * corrected on the spot.
 */

defined( 'ABSPATH' ) || exit;

class WBT_Alt {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'wp_ajax_wbt_alt_next', array( __CLASS__, 'ajax_next' ) );
		add_action( 'wp_ajax_wbt_alt_ids', array( __CLASS__, 'ajax_ids' ) );
		add_action( 'wp_ajax_wbt_alt_save', array( __CLASS__, 'ajax_save' ) );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=wbg_gallery', __( 'Alt text', 'wb-gallery' ), __( 'Alt text', 'wb-gallery' ), 'upload_files', 'wbt-alt', array( __CLASS__, 'render' ) );
	}

	/**
	 * Photographs with no alt text that have not been tried and skipped.
	 *
	 * @param int $limit How many ids to return.
	 * @return array ids, total
	 */
	public static function missing( $limit = 1 ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp' ),
				'posts_per_page' => $limit,
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'AND',
					array(
						'relation' => 'OR',
						array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ),
						array( 'key' => '_wp_attachment_image_alt', 'value' => '' ),
					),
					array( 'key' => '_wbt_alt_skip', 'compare' => 'NOT EXISTS' ),
				),
			)
		);
		return array( array_map( 'intval', $query->posts ), (int) $query->found_posts );
	}

	/**
	 * Where a photograph is from, read out of a title or file name such as
	 * "Browning_Barracks_Aldershot_Abandoned_Military_Urbex_36 copy". Camera
	 * names like IMG_1234 give nothing.
	 *
	 * @param int $id Attachment.
	 * @return string
	 */
	public static function hint( $id ) {
		foreach ( array( get_the_title( $id ), pathinfo( (string) get_attached_file( $id ), PATHINFO_FILENAME ) ) as $text ) {
			$text = preg_replace( '/-scaled$|copy|urbex|watermarked|wesleybrown|\bco\b|\buk\b/i', ' ', (string) $text );
			$text = preg_replace( '/[_\-|]+/', ' ', $text );
			$text = preg_replace( '/\b[a-z]{0,4}\d+[a-z]*\b|\b(img|dsc|dscf|dscn|pxl|wes|wb|hdr|default|stack|edit|final|watermarked)\b/i', ' ', $text );
			$text = trim( preg_replace( '/\s+/', ' ', $text ) );
			if ( strlen( $text ) >= 6 && preg_match( '/[a-z]{4,}/i', $text ) ) {
				return $text;
			}
		}
		return '';
	}

	/** Every photograph still waiting, for the page to work through. */
	public static function ajax_ids() {
		self::guard();
		list( $ids, $left ) = self::missing( 3000 );
		wp_send_json_success( array( 'ids' => $ids, 'left' => $left ) );
	}

	private static function guard() {
		check_ajax_referer( 'wbt_alt', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'wb-gallery' ) ), 403 );
		}
	}

	/** Describe the next photograph and save its alt text. */
	public static function ajax_next() {
		self::guard();
		// The page hands out the photographs, several at a time.
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			wp_send_json_success( array( 'id' => $id, 'skipped' => __( 'Not a photograph.', 'wb-gallery' ) ) );
		}
		$have = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$path = get_attached_file( $id );
		$title = function_exists( 'wbg_nice_title' ) ? wbg_nice_title( $id ) : '';
		// The site's own name, left as a title by a watermarking tool, is not
		// what the photograph is of.
		if ( preg_match( '/wesleybrown|watermark|\.co\.uk/i', $title ) ) {
			$title = '';
		}
		$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );
		$row   = array(
			'id'    => $id,
			'thumb' => $thumb ? $thumb : '',
			'title' => get_the_title( $id ),
			'edit'  => get_edit_post_link( $id, 'raw' ),
		);
		if ( '' !== $have ) {
			wp_send_json_success( $row + array( 'alt' => $have ) );
		}

		$result = ( $path && is_file( $path ) )
			? WBT_Quickpost::describe( $path, '' === $title ? self::hint( $id ) : '', '', $title )
			: new WP_Error( 'wbt_alt', __( 'The file is missing.', 'wb-gallery' ) );

		if ( is_wp_error( $result ) || empty( $result['alt'] ) ) {
			$why = is_wp_error( $result ) ? $result->get_error_message() : __( 'The AI gave no description.', 'wb-gallery' );
			// A photograph whose file is missing or cannot be opened is set
			// aside so the run carries on. Anything else (no key, the AI
			// refusing or being busy) stops the run without skipping anything.
			$unreadable = ! $path || ! is_file( $path ) || ( is_wp_error( $result ) && ( 'wbt_ai' !== $result->get_error_code() || false !== strpos( $why, 'prepared' ) ) );
			if ( $unreadable ) {
				update_post_meta( $id, '_wbt_alt_skip', time() );
				wp_send_json_success( $row + array( 'skipped' => $why ) );
			}
			wp_send_json_error( array( 'message' => $why ) );
		}

		update_post_meta( $id, '_wp_attachment_image_alt', $result['alt'] );
		wp_send_json_success( $row + array( 'alt' => $result['alt'] ) );
	}

	/** A correction typed into the list. */
	public static function ajax_save() {
		self::guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That photograph cannot be changed.', 'wb-gallery' ) ) );
		}
		$alt = isset( $_POST['alt'] ) ? sanitize_text_field( wp_unslash( $_POST['alt'] ) ) : '';
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		wp_send_json_success( array( 'alt' => $alt ) );
	}

	public static function render() {
		list( , $left ) = self::missing( 1 );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Alt text', 'wb-gallery' ); ?></h1>
			<p style="max-width:720px"><?php esc_html_e( 'Alt text is the short description of a photograph that search engines and screen readers read. This writes one for every photograph that has none, by showing each photograph to the AI. A photograph\'s own title is trusted for the names of places. Correct any description in the list and it saves when you leave the box.', 'wb-gallery' ); ?></p>
			<p><strong id="wbt-alt-left"><?php echo esc_html( number_format_i18n( $left ) ); ?></strong> <?php esc_html_e( 'photographs have no alt text.', 'wb-gallery' ); ?></p>
			<p>
				<button type="button" class="button button-primary" id="wbt-alt-go"<?php disabled( 0, $left ); ?>><?php esc_html_e( 'Write the missing alt text', 'wb-gallery' ); ?></button>
				<button type="button" class="button" id="wbt-alt-stop" hidden><?php esc_html_e( 'Stop', 'wb-gallery' ); ?></button>
				<span id="wbt-alt-say" style="margin-left:10px"></span>
			</p>
			<p class="description"><?php esc_html_e( 'Keep this page open while it runs. Six photographs are worked on at a time. It uses your OpenAI key, one request per photograph, and you can stop and carry on later.', 'wb-gallery' ); ?></p>
			<table class="widefat striped" style="max-width:1000px;margin-top:16px" hidden id="wbt-alt-table">
				<thead><tr><th style="width:90px"></th><th><?php esc_html_e( 'Photograph', 'wb-gallery' ); ?></th><th><?php esc_html_e( 'Alt text', 'wb-gallery' ); ?></th></tr></thead>
				<tbody id="wbt-alt-list"></tbody>
			</table>
		</div>
		<script>
		(function () {
			var url = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'wbt_alt' ) ); ?>;
			var go = document.getElementById('wbt-alt-go');
			var stop = document.getElementById('wbt-alt-stop');
			var say = document.getElementById('wbt-alt-say');
			var left = document.getElementById('wbt-alt-left');
			var list = document.getElementById('wbt-alt-list');
			var table = document.getElementById('wbt-alt-table');
			var running = false;
			var done = 0;

			function post(data) {
				var body = new URLSearchParams(data);
				body.append('nonce', nonce);
				return fetch(url, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
			}

			function row(item) {
				var tr = document.createElement('tr');
				var a = document.createElement('td');
				var b = document.createElement('td');
				var c = document.createElement('td');
				if (item.thumb) {
					var img = document.createElement('img');
					img.src = item.thumb;
					img.alt = '';
					img.style.cssText = 'width:72px;height:72px;object-fit:cover;display:block';
					a.appendChild(img);
				}
				var link = document.createElement('a');
				link.href = item.edit || '#';
				link.target = '_blank';
				link.textContent = item.title || ('#' + item.id);
				b.appendChild(link);
				if (item.skipped) {
					c.textContent = 'Skipped: ' + item.skipped;
				} else {
					var box = document.createElement('textarea');
					box.rows = 2;
					box.style.width = '100%';
					box.value = item.alt;
					box.addEventListener('change', function () {
						box.style.opacity = '0.5';
						post({ action: 'wbt_alt_save', id: item.id, alt: box.value }).then(function () { box.style.opacity = ''; });
					});
					c.appendChild(box);
				}
				tr.appendChild(a); tr.appendChild(b); tr.appendChild(c);
				list.insertBefore(tr, list.firstChild);
				// The page stays light however long the run is.
				while (list.children.length > 200) { list.removeChild(list.lastChild); }
			}

			function finish(text) {
				running = false;
				go.disabled = false;
				stop.hidden = true;
				say.textContent = text;
			}

			var queue = [];
			var active = 0;
			var failed = '';
			var WORKERS = 6;

			function ended() {
				if (active > 0) { return; }
				if (failed) { finish(failed + ' ' + done + ' written. Press the button to carry on.'); return; }
				if (!queue.length && running) { left.textContent = '0'; finish('All done: ' + done + ' written.'); go.disabled = true; return; }
				finish('Stopped after ' + done + '.');
			}

			// One photograph, tried twice before the whole run is halted.
			function one(id, again) {
				return post({ action: 'wbt_alt_next', id: id }).then(function (reply) {
					if (!reply || !reply.success) {
						throw new Error((reply && reply.data && reply.data.message) ? reply.data.message : 'Something went wrong.');
					}
					return reply.data;
				}).catch(function (error) {
					if (again) { throw error; }
					return new Promise(function (resolve) { setTimeout(resolve, 5000); }).then(function () { return one(id, true); });
				});
			}

			function worker() {
				if (!running || failed || !queue.length) { ended(); return; }
				var id = queue.shift();
				active++;
				one(id, false).then(function (item) {
					done++;
					left.textContent = (queue.length + active - 1).toLocaleString();
					say.textContent = done + ' written so far…';
					row(item);
				}).catch(function (error) {
					failed = error.message || 'The connection dropped.';
					queue.unshift(id);
				}).then(function () {
					active--;
					worker();
				});
			}

			go.addEventListener('click', function () {
				running = true;
				failed = '';
				go.disabled = true;
				stop.hidden = false;
				table.hidden = false;
				say.textContent = 'Finding the photographs…';
				post({ action: 'wbt_alt_ids' }).then(function (reply) {
					queue = (reply && reply.success) ? reply.data.ids : [];
					if (!queue.length) { finish('Nothing left to write.'); return; }
					left.textContent = queue.length.toLocaleString();
					for (var i = 0; i < WORKERS; i++) { worker(); }
				}).catch(function () { finish('Could not get the list. Try again.'); });
			});
			stop.addEventListener('click', function () { running = false; say.textContent = 'Finishing the ones in progress…'; });
		})();
		</script>
		<?php
	}
}
