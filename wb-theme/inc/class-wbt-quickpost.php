<?php
/**
 * Quick Post: drop in photographs, say what you know, get a draft post.
 *
 * Each photograph is looked at by the AI, given a descriptive file name,
 * title and alt text, and uploaded under that name. The notes are then
 * turned into a draft post with the photographs in it. Nothing is published:
 * the draft waits for you to read, correct and publish.
 */

defined( 'ABSPATH' ) || exit;

class WBT_Quickpost {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		foreach ( array( 'read', 'upload', 'describe', 'update', 'remove', 'compose', 'more', 'write', 'ideas', 'fix', 'transcribe', 'drafts', 'load', 'dates', 'rename' ) as $action ) {
			add_action( 'wp_ajax_wbt_qp_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_menu_page( __( 'Quick Post', 'wb-gallery' ), __( 'Quick Post', 'wb-gallery' ), 'publish_posts', 'wbt-quick-post', array( __CLASS__, 'render' ), 'dashicons-camera', 5 );
	}

	/**
	 * Scripts.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_wbt-quick-post' !== $hook ) {
			return;
		}
		$base = get_template_directory_uri() . '/assets/';
		wp_enqueue_media();
		wp_enqueue_style( 'wbt-quickpost', $base . 'quickpost.css', array(), WBT_VERSION );
		if ( function_exists( 'wbt_font_css' ) ) {
			wp_add_inline_style( 'wbt-quickpost', wbt_font_css() );
		}
		wp_enqueue_script( 'wbt-quickpost', $base . 'quickpost.js', array(), WBT_VERSION, true );
		wp_localize_script(
			'wbt-quickpost',
			'wbtQuick',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wbt_quick' ),
				'maxSize' => wp_max_upload_size(),
				'hasAi'   => '' !== self::api_key(),
				'draft'   => isset( $_GET['draft'] ) ? absint( $_GET['draft'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification
			)
		);
	}

	/**
	 * The OpenAI key: the theme's own, or the one saved in the Social Share plugin.
	 *
	 * @return string
	 */
	public static function api_key() {
		$own = trim( (string) wbt_setting( 'openai_key', '' ) );
		if ( '' !== $own ) {
			return $own;
		}
		$social = get_option( 'dss_settings', array() );
		return is_array( $social ) && ! empty( $social['openai_key'] ) ? (string) $social['openai_key'] : '';
	}

	/**
	 * The OpenAI model to use.
	 *
	 * @return string
	 */
	private static function model() {
		$own = trim( (string) wbt_setting( 'openai_model', '' ) );
		if ( '' !== $own ) {
			return $own;
		}
		$social = get_option( 'dss_settings', array() );
		return is_array( $social ) && ! empty( $social['openai_model'] ) ? (string) $social['openai_model'] : 'gpt-5.6';
	}

	/**
	 * Ask OpenAI for a JSON answer.
	 *
	 * @param string $system  Instructions.
	 * @param string $user    The request.
	 * @param string $image   Optional image as a data: URL.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error
	 */
	private static function ask( $system, $user, $image = '', $timeout = 60 ) {
		$key = self::api_key();
		if ( '' === $key ) {
			return new WP_Error( 'wbt_ai', __( 'No OpenAI key is saved.', 'wb-gallery' ) );
		}

		$content = $user;
		if ( '' !== $image ) {
			$content = array(
				array(
					'type' => 'text',
					'text' => $user,
				),
				array(
					'type'      => 'image_url',
					'image_url' => array( 'url' => $image ),
				),
			);
		}

		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'           => self::model(),
						'messages'        => array(
							array(
								'role'    => 'system',
								'content' => $system,
							),
							array(
								'role'    => 'user',
								'content' => $content,
							),
						),
						'response_format' => array( 'type' => 'json_object' ),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'wbt_ai', 'OpenAI: ' . $response->get_error_message() );
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			return new WP_Error( 'wbt_ai', 'OpenAI: ' . ( is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code ) );
		}
		$text = isset( $body['choices'][0]['message']['content'] ) ? $body['choices'][0]['message']['content'] : '';
		$json = is_string( $text ) ? json_decode( $text, true ) : null;
		return is_array( $json ) ? $json : new WP_Error( 'wbt_ai', __( 'OpenAI replied in a format that could not be read.', 'wb-gallery' ) );
	}

	/**
	 * Security check for every request.
	 */
	private static function guard() {
		check_ajax_referer( 'wbt_quick', 'nonce' );
		if ( ! current_user_can( 'publish_posts' ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'wb-gallery' ) ), 403 );
		}
	}

	/**
	 * A posted text field.
	 *
	 * @param string $key  Field.
	 * @param bool   $long Multi-line?
	 * @return string
	 */
	private static function field( $key, $long = false ) {
		if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return '';
		}
		$value = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		return $long ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Work out the place, location and date from the prompt, so they do not
	 * have to be typed separately.
	 */
	public static function ajax_read() {
		self::guard();
		$prompt = self::field( 'notes', true );
		if ( '' === $prompt ) {
			wp_send_json_error( array( 'message' => __( 'Write a line or two about the photographs first.', 'wb-gallery' ) ) );
		}
		$result = self::ask(
			'From a photographer\'s note about a set of photographs, pick out the details below. Use only what the note says; leave a field as an empty string if the note does not say. '
			. 'Reply with JSON only: {"place": "the name of the place or subject photographed, as people would search for it, e.g. Browning Barracks", "location": "town, county or country, e.g. Aldershot, Hampshire", "visited": "when he went, e.g. August 2026"}',
			$prompt,
			'',
			45
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'place'    => isset( $result['place'] ) ? sanitize_text_field( (string) $result['place'] ) : '',
				'location' => isset( $result['location'] ) ? sanitize_text_field( (string) $result['location'] ) : '',
				'visited'  => isset( $result['visited'] ) ? sanitize_text_field( (string) $result['visited'] ) : '',
			)
		);
	}

	/**
	 * The clues that came with a file, as a sentence for the AI.
	 *
	 * @param array $clues From WBT_Rename::clues().
	 * @return string
	 */
	private static function clue_line( $clues ) {
		$labels = array(
			'folder'   => 'the folder it was in was called',
			'name'     => 'its original file name said',
			'title'    => 'the title saved inside it is',
			'caption'  => 'the caption saved inside it is',
			'keywords' => 'its keywords are',
		);
		$parts = array();
		foreach ( $labels as $key => $label ) {
			if ( is_array( $clues ) && ! empty( $clues[ $key ] ) ) {
				$parts[] = $label . ' "' . str_replace( '"', '', (string) $clues[ $key ] ) . '"';
			}
		}
		return $parts ? 'The photographer left these clues with the file: ' . implode( '; ', $parts ) . '. Trust them for the names of places, buildings, rooms and things, and use those names in the title and file-name words when they fit what you can see; ignore any that plainly do not. ' : '';
	}

	/**
	 * Have the AI look at a photograph and describe it.
	 *
	 * @param string $path     Image file.
	 * @param string $place    What / where the set is of.
	 * @param string $location Town, county, country.
	 * @param string $given    A title he has already chosen: the description is written to match it.
	 * @return array|WP_Error [ title, alt, words ]
	 */
	public static function describe( $path, $place, $location, $given = '', $clues = array() ) {
		// A small copy is enough for the AI and keeps the request quick.
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$editor->resize( 1000, 1000, false );
		$editor->set_quality( 72 );
		$small = $editor->save( $path . '-ai.jpg', 'image/jpeg' );
		if ( is_wp_error( $small ) || empty( $small['path'] ) ) {
			return new WP_Error( 'wbt_ai', __( 'The photograph could not be prepared for the AI.', 'wb-gallery' ) );
		}
		$data = base64_encode( (string) file_get_contents( $small['path'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions,WordPress.WP.AlternativeFunctions
		wp_delete_file( $small['path'] );

		$subject = trim( $place . ( '' !== $location ? ', ' . $location : '' ) );
		$system  = "You name and describe photographs for a photographer's website so that search engines and screen readers understand them. "
			. ( '' !== $subject ? "The photograph is from this set: \"{$subject}\". " : 'You have not been told where it was taken, so do not name a place unless a sign in the picture states it. ' )
			. ( '' !== $given ? 'The photographer has titled this photograph "' . $given . '". Trust that title for the names of places and things, return it unchanged as "title", and write the "alt" so it agrees with it. ' : '' )
			. self::clue_line( $clues )
			. 'Describe only what is visibly in the picture; never invent names, dates or facts. '
			. 'Reply with JSON only: {"title": "...", "alt": "...", "words": "..."}. '
			. '"title": a natural caption of 4 to 9 words that says what this particular photograph shows and names the place, e.g. "Collapsed ward corridor at Example Hospital". Title case is not required; no full stop. '
			. '"alt": one plain sentence of 10 to 20 words describing the picture for someone who cannot see it, naming the place once if you know it. If you do not know the place, leave it out rather than writing "unidentified". A watermark or website address on the photograph is not a place and is never mentioned. Do not start with "Photo of" or "Image of". '
			. '"words": 2 to 5 lower-case words for the file name that say what is distinctive in this picture (e.g. "ward corridor peeling paint"), without the place name. '
			. 'Write in British English.';

		$result = self::ask( $system, 'Describe this photograph.', 'data:image/jpeg;base64,' . $data, 60 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'title' => isset( $result['title'] ) ? sanitize_text_field( (string) $result['title'] ) : '',
			'alt'   => isset( $result['alt'] ) ? sanitize_text_field( (string) $result['alt'] ) : '',
			'words' => isset( $result['words'] ) ? sanitize_text_field( (string) $result['words'] ) : '',
		);
	}

	/**
	 * Upload one photograph under a search-friendly file name.
	 */
	public static function ajax_upload() {
		self::guard();

		if ( empty( $_FILES['photo'] ) || ! empty( $_FILES['photo']['error'] ) || empty( $_FILES['photo']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$code = isset( $_FILES['photo']['error'] ) ? (int) $_FILES['photo']['error'] : -1; // phpcs:ignore WordPress.Security.NonceVerification
			$why  = in_array( $code, array( 1, 2 ), true )
				/* translators: %s: size limit */
				? sprintf( __( 'it is larger than this server accepts (%s)', 'wb-gallery' ), size_format( wp_max_upload_size() ) )
				: ( 3 === $code ? __( 'the upload was cut off part-way', 'wb-gallery' ) : ( in_array( $code, array( 6, 7 ), true ) ? __( 'the server could not store it (a hosting problem: no temporary folder or no permission to write)', 'wb-gallery' ) : __( 'the server received no file', 'wb-gallery' ) ) );
			/* translators: 1: reason, 2: error number */
			wp_send_json_error( array( 'message' => sprintf( __( 'The file did not arrive: %1$s. (Upload error %2$d)', 'wb-gallery' ), $why, $code ) ) );
		}
		$file = $_FILES['photo']; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$type = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( $file['name'] ) );
		if ( empty( $type['ext'] ) || ! in_array( $type['ext'], array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'The server does not recognise this as a JPEG, PNG or WebP photograph. If it came from an iPhone or iPad it may be a HEIC file: export it as a JPEG first.', 'wb-gallery' ) ) );
		}

		$place    = self::field( 'place' );
		$location = self::field( 'location' );
		$number   = isset( $_POST['number'] ) ? absint( $_POST['number'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$subject  = trim( $place . ( '' !== $location ? ', ' . $location : '' ) );

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Everything that came with the file: the folder it was in, the words in
		// its own name, and the title, caption and keywords saved inside it.
		$clues = class_exists( 'WBT_Rename' )
			? WBT_Rename::clues( $file['tmp_name'], $file['name'], self::field( 'folder' ) )
			: array( 'folder' => '', 'name' => '', 'title' => '', 'caption' => '', 'keywords' => '' );

		// No place worked out from what was written: the folder name stands in.
		if ( '' === $subject && '' !== $clues['folder'] ) {
			$place   = $clues['folder'];
			$subject = $place;
		}

		// What is particular to this photograph: its embedded title, else its own name.
		$own   = '' !== $clues['title'] ? $clues['title'] : $clues['name'];
		$title = '' !== $clues['title'] ? $clues['title'] : ( '' !== $own ? ucfirst( $own ) . ( '' !== $subject ? ', ' . $subject : '' ) : ( '' !== $subject ? $subject : pathinfo( $file['name'], PATHINFO_FILENAME ) ) );
		$alt   = '' !== $clues['caption'] ? $clues['caption'] : ( '' !== $own ? $title : $subject );
		$note  = '';

		// Uploaded straight away under the best name the clues give
		// (place-location-what-it-is, or place-location-01 with nothing to go on).
		// The AI then looks at it and renames it in a separate step, so a slow or
		// failed AI reply can never stop a photograph uploading.
		$slug = class_exists( 'WBT_Rename' ) ? WBT_Rename::join_name( array( $place, $location, $own ), 86 ) : sanitize_title( trim( $place . ' ' . $location ) );
		if ( '' === $own || '' === $slug ) {
			$slug = ( '' !== $slug ? $slug : 'photograph' ) . '-' . sprintf( '%02d', $number );
		}

		$id = media_handle_sideload(
			array(
				'name'     => $slug . '.' . ( 'jpeg' === $type['ext'] ? 'jpg' : $type['ext'] ),
				'tmp_name' => $file['tmp_name'],
				'type'     => $type['type'],
				'error'    => 0,
				'size'     => (int) $file['size'],
			),
			0,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ) );
		}

		// Caption and description as well as alt text: search engines read all three.
		wp_update_post(
			array(
				'ID'           => $id,
				'post_excerpt' => $title,
				'post_content' => $alt,
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $id, '_wbt_quick', '1' );
		if ( array_filter( $clues ) ) {
			update_post_meta( $id, '_wbt_clues', $clues );
		}

		$thumb = wp_get_attachment_image_src( $id, 'medium' );
		wp_send_json_success(
			array(
				'id'    => (int) $id,
				'title' => get_the_title( $id ),
				'alt'   => $alt,
				'file'  => wp_basename( (string) get_attached_file( $id ) ),
				'thumb' => $thumb ? $thumb[0] : '',
				'note'  => $note,
			)
		);
	}

	/**
	 * Step two for each photograph: the AI looks at it, writes its title and
	 * description, and the file is renamed to say what it shows.
	 */
	public static function ajax_describe() {
		self::guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! wp_attachment_is_image( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That photograph cannot be changed here.', 'wb-gallery' ) ) );
		}

		$place    = self::field( 'place' );
		$location = self::field( 'location' );

		$file = get_attached_file( $id );
		$meta = wp_get_attachment_metadata( $id );
		// The "large" copy is plenty for the AI and much quicker to send.
		if ( $file && is_array( $meta ) && ! empty( $meta['sizes']['large']['file'] ) && file_exists( trailingslashit( dirname( $file ) ) . $meta['sizes']['large']['file'] ) ) {
			$file = trailingslashit( dirname( $file ) ) . $meta['sizes']['large']['file'];
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$copy = ( $file && file_exists( $file ) ) ? wp_tempnam( 'wbt-quick' ) : '';
		if ( ! $copy || ! copy( $file, $copy ) ) {
			wp_send_json_error( array( 'message' => __( 'The photograph could not be read back from the server.', 'wb-gallery' ) ) );
		}
		$clues = get_post_meta( $id, '_wbt_clues', true );
		$seen  = self::describe( $copy, $place, $location, '', is_array( $clues ) ? $clues : array() );
		wp_delete_file( $copy );
		if ( is_wp_error( $seen ) ) {
			wp_send_json_error( array( 'message' => $seen->get_error_message() ) );
		}

		$title = '' !== $seen['title'] ? $seen['title'] : get_the_title( $id );
		$alt   = '' !== $seen['alt'] ? $seen['alt'] : (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_title'   => $title,
				'post_excerpt' => $title,
				'post_content' => $alt,
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );

		// place + what is in the picture + location, e.g. example-hospital-ward-corridor-peeling-paint-anytown.jpg
		$note = '';
		if ( '' !== $seen['words'] && class_exists( 'WBT_Rename' ) ) {
			$renamed = WBT_Rename::rename_file( $id, trim( $place . ' ' . $seen['words'] . ' ' . $location ) );
			if ( is_wp_error( $renamed ) ) {
				$note = $renamed->get_error_message();
			}
		}

		$thumb = wp_get_attachment_image_src( $id, 'medium' );
		wp_send_json_success(
			array(
				'title' => $title,
				'alt'   => $alt,
				'file'  => wp_basename( (string) get_attached_file( $id ) ),
				'thumb' => $thumb ? $thumb[0] : '',
				'note'  => $note,
			)
		);
	}

	/**
	 * Save a corrected title or alt text.
	 */
	public static function ajax_update() {
		self::guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! wp_attachment_is_image( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'That photograph cannot be changed.', 'wb-gallery' ) ) );
		}
		wp_update_post(
			array(
				'ID'           => $id,
				'post_title'   => self::field( 'title' ),
				'post_excerpt' => self::field( 'title' ),
				'post_content' => self::field( 'alt' ),
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', self::field( 'alt' ) );
		wp_send_json_success();
	}

	/**
	 * Rename a photograph's file from its title as it is now (after the title
	 * has been corrected, say).
	 */
	public static function ajax_rename() {
		self::guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! wp_attachment_is_image( $id ) || ! class_exists( 'WBT_Rename' ) ) {
			wp_send_json_error( array( 'message' => __( 'That photograph cannot be renamed here.', 'wb-gallery' ) ) );
		}
		$title = trim( (string) get_the_title( $id ) );
		// The title, plus where it is when the title does not already say.
		$name = WBT_Rename::join_name( array( $title, self::field( 'location' ) ), 90 );
		if ( strlen( $name ) < 3 ) {
			wp_send_json_error( array( 'message' => __( 'Give the photograph a title first.', 'wb-gallery' ) ) );
		}
		$before  = wp_basename( (string) get_attached_file( $id ) );
		$same    = pathinfo( $before, PATHINFO_FILENAME ) === $name;
		$renamed = $same ? $before : WBT_Rename::rename_file( $id, $name );
		if ( is_wp_error( $renamed ) ) {
			wp_send_json_error( array( 'message' => $renamed->get_error_message() ) );
		}
		$thumb = wp_get_attachment_image_src( $id, 'medium' );
		wp_send_json_success(
			array(
				'file'  => wp_basename( (string) get_attached_file( $id ) ),
				'thumb' => $thumb ? $thumb[0] : '',
				'same'  => $same,
			)
		);
	}

	/**
	 * Take a photograph back out (deletes it from the Media Library). Only
	 * photographs added through Quick Post can be removed this way.
	 */
	public static function ajax_remove() {
		self::guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id || ! current_user_can( 'delete_post', $id ) || '1' !== get_post_meta( $id, '_wbt_quick', true ) ) {
			wp_send_json_error( array( 'message' => __( 'That photograph cannot be removed here.', 'wb-gallery' ) ) );
		}
		wp_delete_attachment( $id, true );
		wp_send_json_success();
	}

	/**
	 * Gutenberg paragraph block.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function paragraph( $text ) {
		return "<!-- wp:paragraph -->\n<p>" . esc_html( $text ) . "</p>\n<!-- /wp:paragraph -->\n\n";
	}

	/**
	 * The rules every piece of AI writing follows.
	 *
	 * @param bool $fill May it add background from its own knowledge?
	 * @return string
	 */
	private static function writer_rules( $fill ) {
		return 'You turn a photographer\'s rough notes into a blog post for his own website. He is ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ', a British urban explorer, traveller and photographer, and the post is published under his name, so write in the first person as him. '
			. ( $fill
				? 'RULES. His notes are the heart of the post: everything he says he saw, did or felt comes only from them, and you never invent his experiences. You may fill the post out with background about the place from your own knowledge (what it was, who built or used it, when it opened or closed, why it matters), but only facts you are confident are well established; if you are unsure, leave it out. Never invent quotations, statistics or precise dates you are not sure of. List EVERY fact you added that was not in his notes under "added", one per item, so he can check each before publishing. '
				: 'RULES. Use only facts that are in his notes or the details given; never add history, dates, names, distances, access details or events that he did not state. Leave "added" empty. ' )
			. 'Do not give directions for getting into private or secured property beyond what he wrote. '
			. 'Write in plain, natural British English, the way a person describes a day out to a friend: specific, unhurried, no hype, no clichés such as "hidden gem", "stepping back in time" or "nestled". Vary sentence length. No bullet points. Each paragraph is 2 to 5 sentences and makes sense on its own, because he may reorder them. ';
	}

	/**
	 * The details of the set, as text for the AI.
	 *
	 * @param int[] $ids Photograph IDs.
	 * @return string
	 */
	private static function brief( $ids ) {
		$place    = self::field( 'place' );
		$location = self::field( 'location' );
		$visited  = self::field( 'visited' );
		$notes    = self::field( 'notes', true );
		$photos   = array();
		foreach ( $ids as $id ) {
			$photos[] = get_the_title( $id );
		}
		// Several visits: the photographs are listed under the visit they belong to.
		$visits = self::visits();
		if ( $visits ) {
			$lines = '';
			foreach ( $visits as $n => $visit ) {
				$shown = array();
				foreach ( $visit['ids'] as $id ) {
					$shown[] = get_the_title( $id );
				}
				$lines .= "\nVisit " . ( $n + 1 ) . ': ' . $visit['label'] . "\n"
					. ( '' !== $visit['note'] ? 'His notes on this visit: ' . $visit['note'] . "\n" : '' )
					. ( $shown ? "Photographs from this visit show:\n- " . implode( "\n- ", $shown ) . "\n" : "(no photographs from this visit)\n" );
			}
			return "What / where: {$place}\n"
				. ( '' !== $location ? "Location: {$location}\n" : '' )
				. 'He has been ' . count( $visits ) . " times.\n"
				. "\nHis notes on the place as a whole:\n" . ( '' !== $notes ? $notes : '(none given)' ) . "\n"
				. $lines;
		}
		return "What / where: {$place}\n"
			. ( '' !== $location ? "Location: {$location}\n" : '' )
			. ( '' !== $visited ? "Visited: {$visited}\n" : '' )
			. "\nHis notes:\n" . ( '' !== $notes ? $notes : '(none given)' ) . "\n"
			. ( $photos ? "\nThe photographs in the post show:\n- " . implode( "\n- ", $photos ) . "\n" : '' );
	}

	/**
	 * The visits a post is split into, when it covers more than one:
	 * [ [ label, note, ids ] ]. Empty for an ordinary single-visit post.
	 *
	 * @return array
	 */
	private static function visits() {
		$raw = isset( $_POST['visits'] ) ? json_decode( wp_unslash( $_POST['visits'] ), true ) : null; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $raw ) || count( $raw ) < 2 ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $raw, 0, 20 ) as $n => $visit ) {
			if ( ! is_array( $visit ) ) {
				continue;
			}
			$label = isset( $visit['label'] ) ? sanitize_text_field( (string) $visit['label'] ) : '';
			$ids   = isset( $visit['ids'] ) && is_array( $visit['ids'] ) ? array_values( array_filter( array_map( 'absint', $visit['ids'] ), 'wp_attachment_is_image' ) ) : array();
			$out[] = array(
				/* translators: %d: visit number */
				'label' => '' !== $label ? $label : sprintf( __( 'Visit %d', 'wb-gallery' ), $n + 1 ),
				'note'  => isset( $visit['note'] ) ? sanitize_textarea_field( (string) $visit['note'] ) : '',
				'ids'   => $ids,
			);
		}
		return count( $out ) >= 2 ? $out : array();
	}

	/**
	 * AJAX: when each photograph was taken, read from the file, so they can be
	 * sorted into visits.
	 */
	public static function ajax_dates() {
		self::guard();
		$out = array();
		foreach ( self::posted_ids() as $id ) {
			$meta  = wp_get_attachment_metadata( $id );
			$taken = is_array( $meta ) && ! empty( $meta['image_meta']['created_timestamp'] ) ? (int) $meta['image_meta']['created_timestamp'] : 0;
			$out[ $id ] = $taken > 0 ? gmdate( 'Y-m-d', $taken ) : '';
		}
		wp_send_json_success( array( 'dates' => $out ) );
	}

	/**
	 * The photographs named in the request.
	 *
	 * @return int[]
	 */
	private static function posted_ids() {
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		return array_values( array_filter( $ids, 'wp_attachment_is_image' ) );
	}

	/**
	 * A list of short strings from an AI reply.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Most to keep.
	 * @return string[]
	 */
	private static function strings( $value, $max = 20 ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$out[] = sanitize_text_field( (string) $item );
			}
		}
		return array_slice( $out, 0, $max );
	}

	/**
	 * Step 3: write the post as separate pieces (paragraphs, headings and
	 * places for large photographs) for arranging. Nothing is saved yet.
	 */
	public static function ajax_compose() {
		self::guard();

		$place    = self::field( 'place' );
		$location = self::field( 'location' );
		$notes    = self::field( 'notes', true );
		$fill     = ! empty( $_POST['background'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$features = ! empty( $_POST['features'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$ids      = self::posted_ids();

		if ( '' === $place ) {
			wp_send_json_error( array( 'message' => __( 'The place or subject could not be worked out. Open "Details" and fill in "Place or subject".', 'wb-gallery' ) ) );
		}
		if ( empty( $ids ) && '' === $notes ) {
			wp_send_json_error( array( 'message' => __( 'Add some photographs or some notes first.', 'wb-gallery' ) ) );
		}

		$subject = trim( $place . ( '' !== $location ? ', ' . $location : '' ) );
		$out     = array(
			'title'       => $subject,
			'description' => '',
			'focus'       => $place,
			'tags'        => array(),
			'added'       => array(),
			'missing'     => array(),
			'warning'     => '',
			'blocks'      => array(),
			'landscape'   => 0,
		);
		// Large photographs in the text are landscape ones only. One landscape
		// photograph is held back in case it is the lead image.
		$landscape = 0;
		foreach ( $ids as $id ) {
			$size = wp_get_attachment_metadata( $id );
			if ( is_array( $size ) && ! empty( $size['width'] ) && ! empty( $size['height'] ) && $size['width'] / $size['height'] >= 1.2 ) {
				$landscape++;
			}
		}
		$slots  = $features ? max( 0, min( 3, $landscape - 1 ) ) : 0;
		$visits = self::visits();
		$placed = array();
		$gallery_of = static function ( $n ) use ( $visits ) {
			return array(
				'type'  => 'visit',
				'visit' => $n,
				'text'  => $visits[ $n ]['label'],
			);
		};

		$written = null;
		if ( '' !== self::api_key() ) {
			$system = self::writer_rules( $fill )
				. 'If something a reader would expect is not available to you, leave it out and list it under "missing". '
				. ( $visits
					// Several visits make a long read: a full section for each one.
					? ( $fill
						? 'This is a long post. Write a full introduction of 2 or 3 paragraphs, then give EACH visit a substantial section of 3 to 5 paragraphs (roughly 200 to 300 words per visit), and finish with a closing section of 2 paragraphs that looks back across all the visits: what changed between them, which he would repeat, what he would tell someone going for the first time. Aim for at least 1,000 words in total and more when there are four or more visits. Fill each visit out with what its photographs show, place by place, and with well-established background on the places in them; never repeat the same background in two visits. Do not pad with empty sentences. '
						: 'This is a long post. Give EACH visit a full section of 2 to 4 paragraphs, using everything his notes say about it and describing what each of its photographs shows, one after another, and finish with a closing section comparing the visits. Write as fully as the notes and photographs allow, but add no facts of your own. ' )
					: ( $fill ? 'Aim for 400 to 700 words where the place gives you enough to say; do not pad with filler. ' : 'Length follows the notes: short notes make a short post. Do not pad. ' ) )
				. ( $visits ? 'This one post covers ' . count( $visits ) . ' separate visits to the same place, listed in the brief as Visit 1, Visit 2 and so on. After the introduction write exactly one section for each visit, in the order given, and give that section "visit": the visit number. Its heading contains the visit\'s label (for example its month and year) and says what marked that visit out. Write each visit\'s section only from his notes on it and what its own photographs show; say what was different from the other times where the notes allow. The introduction covers the place as a whole and how many times he has been. Other sections, without "visit", may come before or after. ' : '' )
				. 'For search engines: the title starts with or contains the exact place name; the first sentence names the place and where it is; the focus keyword is the phrase someone would type to find this place (usually the place name, with a word such as "abandoned" or "urban exploration" only if the notes support it) and it appears in the title, the first paragraph, the meta description and one heading, used naturally and never repeated for its own sake. Headings describe their section in the words a searcher would use. '
				. 'Reply with JSON only, in this shape: {"title": "post title, under 65 characters, naming the place", "meta_description": "one sentence under 155 characters saying what the post shows", "focus_keyword": "the 2-4 word phrase people would search for", "tags": ["up to 6 short tags"], "intro": ["1-2 opening paragraphs"], "sections": [{"heading": "...", "paragraphs": ["..."]' . ( $visits ? ', "visit": 1' : '' ) . '}], "added": ["each fact you added from your own knowledge"], "missing": ["facts worth adding that you could not supply"]}';

			$written = self::ask( $system, self::brief( $ids ), '', $visits ? 240 : 120 );
			if ( is_wp_error( $written ) ) {
				$out['warning'] = $written->get_error_message();
				$written        = null;
			}
		}

		if ( is_array( $written ) ) {
			$out['title']       = ! empty( $written['title'] ) ? sanitize_text_field( (string) $written['title'] ) : $out['title'];
			$out['description'] = ! empty( $written['meta_description'] ) ? sanitize_text_field( (string) $written['meta_description'] ) : '';
			$out['focus']       = ! empty( $written['focus_keyword'] ) ? sanitize_text_field( (string) $written['focus_keyword'] ) : $out['focus'];
			$out['tags']        = self::strings( isset( $written['tags'] ) ? $written['tags'] : null, 6 );
			$out['added']       = self::strings( isset( $written['added'] ) ? $written['added'] : null );
			$out['missing']     = self::strings( isset( $written['missing'] ) ? $written['missing'] : null );

			foreach ( self::strings( isset( $written['intro'] ) ? $written['intro'] : null ) as $text ) {
				$out['blocks'][] = array(
					'type' => 'p',
					'text' => $text,
				);
			}
			if ( $slots ) {
				$out['blocks'][] = array( 'type' => 'feature' );
				$slots--;
			}
			foreach ( ( ! empty( $written['sections'] ) && is_array( $written['sections'] ) ) ? $written['sections'] : array() as $section ) {
				if ( ! is_array( $section ) ) {
					continue;
				}
				if ( ! empty( $section['heading'] ) ) {
					$out['blocks'][] = array(
						'type' => 'h',
						'text' => sanitize_text_field( (string) $section['heading'] ),
					);
				}
				foreach ( self::strings( isset( $section['paragraphs'] ) ? $section['paragraphs'] : null ) as $text ) {
					$out['blocks'][] = array(
						'type' => 'p',
						'text' => $text,
					);
				}
				// A visit's own photographs follow its section.
				$n = isset( $section['visit'] ) ? (int) $section['visit'] - 1 : -1;
				if ( isset( $visits[ $n ] ) && ! isset( $placed[ $n ] ) && $visits[ $n ]['ids'] ) {
					$out['blocks'][] = $gallery_of( $n );
					$placed[ $n ]    = true;
					continue;
				}
				if ( $slots ) {
					$out['blocks'][] = array( 'type' => 'feature' );
					$slots--;
				}
			}
		} else {
			// No AI: the notes become the paragraphs, as written.
			foreach ( preg_split( '/\n\s*\n/', $notes ) as $text ) {
				if ( '' !== trim( $text ) ) {
					$out['blocks'][] = array(
						'type' => 'p',
						'text' => trim( preg_replace( '/\s+/', ' ', $text ) ),
					);
				}
			}
			if ( $slots ) {
				$out['blocks'][] = array( 'type' => 'feature' );
			}
		}

		// Any visit that did not get a section still gets a heading and its photographs.
		foreach ( $visits as $n => $visit ) {
			if ( isset( $placed[ $n ] ) || empty( $visit['ids'] ) ) {
				continue;
			}
			$out['blocks'][] = array(
				'type' => 'h',
				'text' => $visit['label'],
			);
			if ( '' !== $visit['note'] && ! is_array( $written ) ) {
				$out['blocks'][] = array(
					'type' => 'p',
					'text' => trim( preg_replace( '/\s+/', ' ', $visit['note'] ) ),
				);
			}
			$out['blocks'][] = $gallery_of( $n );
		}

		$out['landscape'] = $landscape;
		wp_send_json_success( $out );
	}

	/**
	 * "Write more": one further section, on a topic if one is given, that
	 * does not repeat what the post already says.
	 */
	public static function ajax_more() {
		self::guard();
		if ( '' === self::api_key() ) {
			wp_send_json_error( array( 'message' => __( 'Writing more needs an OpenAI key.', 'wb-gallery' ) ) );
		}

		$fill  = ! empty( $_POST['background'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$topic = self::field( 'topic' );
		$sofar = self::field( 'sofar', true );

		$system = self::writer_rules( $fill )
			. 'The post below is already written. Write ONE more section for it that adds something new and does not repeat what is there'
			. ( '' !== $topic ? ', on this subject: "' . $topic . '". ' : '. Choose whatever a reader would most want to know next. ' )
			. ( $fill ? '' : 'If his notes hold nothing more to say, reply with an empty "paragraphs" list rather than inventing anything. ' )
			. 'Two or three paragraphs. Reply with JSON only: {"heading": "a heading for the section, in the words a searcher would use", "paragraphs": ["..."], "added": ["each fact you added from your own knowledge"]}';

		$written = self::ask( $system, self::brief( self::posted_ids() ) . "\nThe post so far:\n" . ( '' !== $sofar ? $sofar : '(nothing yet)' ), '', 120 );
		if ( is_wp_error( $written ) ) {
			wp_send_json_error( array( 'message' => $written->get_error_message() ) );
		}

		$blocks     = array();
		$paragraphs = self::strings( isset( $written['paragraphs'] ) ? $written['paragraphs'] : null );
		if ( empty( $paragraphs ) ) {
			wp_send_json_error( array( 'message' => __( 'There was nothing more to say from your notes. Add to the notes in step 1, give it a subject to write about, or tick "Fill in background".', 'wb-gallery' ) ) );
		}
		if ( ! empty( $written['heading'] ) ) {
			$blocks[] = array(
				'type' => 'h',
				'text' => sanitize_text_field( (string) $written['heading'] ),
			);
		}
		foreach ( $paragraphs as $text ) {
			$blocks[] = array(
				'type' => 'p',
				'text' => $text,
			);
		}

		wp_send_json_success(
			array(
				'blocks' => $blocks,
				'added'  => self::strings( isset( $written['added'] ) ? $written['added'] : null ),
			)
		);
	}

	/**
	 * Step 4: save the arranged pieces as a draft post (or update the draft
	 * already saved from this screen). The gallery always goes last.
	 */
	public static function ajax_write() {
		self::guard();

		$place    = self::field( 'place' );
		$location = self::field( 'location' );
		$title    = self::field( 'title' );
		$excerpt  = self::field( 'description' );
		$focus    = self::field( 'focus' );
		$category = isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$gallery  = isset( $_POST['gallery'] ) ? absint( $_POST['gallery'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$cover    = isset( $_POST['cover'] ) ? absint( $_POST['cover'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$existing = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$social   = ! empty( $_POST['social'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$tags     = self::strings( isset( $_POST['tags'] ) ? wp_unslash( $_POST['tags'] ) : null, 8 ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$ids      = self::posted_ids();
		$blocks   = isset( $_POST['blocks'] ) ? json_decode( wp_unslash( $_POST['blocks'] ), true ) : null; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$blocks   = is_array( $blocks ) ? $blocks : array();
		$visits   = self::visits();
		$shown    = array(); // photographs already in a visit's own gallery

		$subject = trim( $place . ( '' !== $location ? ', ' . $location : '' ) );
		if ( '' === $title ) {
			$title = $subject;
		}
		if ( '' === $title ) {
			wp_send_json_error( array( 'message' => __( 'Give the post a title first.', 'wb-gallery' ) ) );
		}

		// The pieces, in the order they were arranged.
		$body  = '';
		$first = '';
		foreach ( $blocks as $block ) {
			$type = is_array( $block ) && isset( $block['type'] ) ? $block['type'] : '';
			$text = is_array( $block ) && isset( $block['text'] ) ? trim( sanitize_textarea_field( (string) $block['text'] ) ) : '';
			if ( 'p' === $type && '' !== $text ) {
				$text  = preg_replace( '/\s+/', ' ', $text );
				$body .= self::paragraph( $text );
				$first = '' === $first ? $text : $first;
			} elseif ( 'h' === $type && '' !== $text ) {
				$body .= "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $text ) . "</h2>\n<!-- /wp:heading -->\n\n";
			} elseif ( 'feature' === $type && count( $ids ) >= 2 ) {
				$body .= "<!-- wp:shortcode -->\n[wb_feature ids=\"" . implode( ',', $ids ) . "\"]\n<!-- /wp:shortcode -->\n\n";
			} elseif ( 'visit' === $type && isset( $block['visit'], $visits[ (int) $block['visit'] ] ) ) {
				// One visit's photographs, where its section is.
				$own = array_values( array_intersect( $visits[ (int) $block['visit'] ]['ids'], $ids ) );
				if ( $own ) {
					$body .= "<!-- wp:shortcode -->\n[wb_gallery ids=\"" . implode( ',', $own ) . "\"]\n<!-- /wp:shortcode -->\n\n";
					$shown = array_merge( $shown, $own );
				}
			}
		}

		// A link to the gallery the photographs were added to: internal links
		// help search engines find and understand both pages.
		$gallery_url = ( $gallery && class_exists( 'WBG_Galleries' ) ) ? WBG_Galleries::page_url( $gallery ) : '';
		if ( '' !== $gallery_url ) {
			$body .= "<!-- wp:paragraph -->\n<p>" . sprintf(
				/* translators: %s: linked gallery name */
				esc_html__( 'More photographs like these are in the %s gallery.', 'wb-gallery' ),
				'<a href="' . esc_url( $gallery_url ) . '">' . esc_html( get_the_title( $gallery ) ) . '</a>'
			) . "</p>\n<!-- /wp:paragraph -->\n\n";
		}

		// The gallery is always the last thing in the post: every photograph, or,
		// when visits have their own galleries, whichever are not in one of those.
		$rest = array_values( array_diff( $ids, $shown ) );
		if ( $rest ) {
			$body .= "<!-- wp:shortcode -->\n[wb_gallery ids=\"" . implode( ',', $rest ) . "\"]\n<!-- /wp:shortcode -->\n\n";
		}

		// What a search engine will see, so anything weak can be fixed before publishing.
		$has    = static function ( $haystack, $needle ) {
			return '' !== $needle && false !== stripos( $haystack, $needle );
		};
		$words  = str_word_count( wp_strip_all_tags( $body ) );
		$checks = array(
			array( __( 'Title names the place', 'wb-gallery' ), '' === $place || $has( $title, $place ), 'title' ),
			/* translators: %d: characters */
			array( sprintf( __( 'Title fits in a search result (%d characters; aim for under 65)', 'wb-gallery' ), strlen( $title ) ), strlen( $title ) <= 65, 'title' ),
			/* translators: %d: characters */
			array( sprintf( __( 'Search description written (%d characters; aim for 80 to 155)', 'wb-gallery' ), strlen( $excerpt ) ), strlen( $excerpt ) >= 80 && strlen( $excerpt ) <= 160, 'description' ),
			array( __( 'First paragraph names the place', 'wb-gallery' ), '' === $place || $has( $first, $place ), 'first' ),
			/* translators: %d: number of photographs */
			array( sprintf( __( 'All %d photographs have descriptive file names, titles and alt text', 'wb-gallery' ), count( $ids ) ), count( $ids ) > 0, 'photos' ),
			array( __( 'Links to one of your galleries', 'wb-gallery' ), '' !== $gallery_url, 'gallery' ),
			/* translators: %d: number of words */
			array( sprintf( __( 'Enough words for search engines to work with (%d; aim for 300 or more)', 'wb-gallery' ), $words ), $words >= 300, 'words' ),
		);

		// Only the check was asked for (a draft just opened): nothing is saved.
		if ( ! empty( $_POST['dry'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_send_json_success( array( 'checks' => $checks ) );
		}

		// A past date back-dates the post (and, below, its new photographs).
		$when = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $when, $ymd ) || ! checkdate( (int) $ymd[2], (int) $ymd[3], (int) $ymd[1] ) || (int) $ymd[1] < 1971 || $when >= current_time( 'Y-m-d' ) ) {
			$when = '';
		}
		$stamp = '' !== $when ? $when . ' 12:00:00' : '';

		$post = array(
			'post_type'     => 'post',
			'post_title'    => $title,
			'post_content'  => $body,
			'post_excerpt'  => $excerpt,
			'post_category' => $category ? array( $category ) : array(),
			'tags_input'    => $tags,
		);

		// Saving again updates the same draft rather than making another.
		$updating = $existing && 'post' === get_post_type( $existing ) && '1' === get_post_meta( $existing, '_wbt_quick', true ) && current_user_can( 'edit_post', $existing ) && 'publish' !== get_post_status( $existing );
		if ( '' !== $stamp ) {
			// Both dates set, so WordPress keeps the date when the draft is published.
			$post['post_date']     = $stamp;
			$post['post_date_gmt'] = get_gmt_from_date( $stamp );
			$post['edit_date']     = true;
		} elseif ( $updating && get_post_meta( $existing, '_wbt_backdated', true ) ) {
			// The date was cleared: back to "dated when it is published".
			$post['post_date']     = current_time( 'mysql' );
			$post['post_date_gmt'] = '0000-00-00 00:00:00';
			$post['edit_date']     = true;
		}
		if ( $updating ) {
			$post['ID'] = $existing;
			$post_id    = wp_update_post( $post, true );
		} else {
			$post['post_status'] = 'draft';
			$post['post_name']   = sanitize_title( '' !== $subject ? $subject : $title );
			$post_id             = wp_insert_post( $post, true );
		}
		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => $post_id->get_error_message() ) );
		}
		update_post_meta( $post_id, '_wbt_quick', '1' );
		// What was typed on step 1, so the draft can be opened in Quick Post again.
		update_post_meta(
			$post_id,
			'_wbt_quick_state',
			array(
				'notes'      => self::field( 'notes', true ),
				'place'      => $place,
				'location'   => $location,
				'visited'    => self::field( 'visited' ),
				'background' => empty( $_POST['background'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification
				'gallery'    => $gallery,
				'focus'      => $focus,
				'tags'       => $tags,
				'visits'     => $visits,
			)
		);
		if ( '' !== $stamp ) {
			update_post_meta( $post_id, '_wbt_backdated', $when );
		} else {
			delete_post_meta( $post_id, '_wbt_backdated' );
		}

		// Photographs uploaded in Quick Post for this post take the same date, so
		// old content does not show as newly added. Ones picked from the Media
		// Library keep the date they already have.
		$fresh   = isset( $_POST['fresh'] ) && is_array( $_POST['fresh'] ) ? array_map( 'absint', wp_unslash( $_POST['fresh'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		$redated = 0;
		if ( '' !== $stamp ) {
			foreach ( array_intersect( $ids, $fresh ) as $id ) {
				if ( '1' !== get_post_meta( $id, '_wbt_quick', true ) || ! current_user_can( 'edit_post', $id ) ) {
					continue;
				}
				wp_update_post(
					array(
						'ID'            => $id,
						'post_date'     => $stamp,
						'post_date_gmt' => get_gmt_from_date( $stamp ),
						'edit_date'     => true,
					)
				);
				++$redated;
			}
		}

		// The featured image: one of the post's photographs, or any other image
		// picked from the Media Library.
		if ( $cover && ( in_array( $cover, $ids, true ) || ( wp_attachment_is_image( $cover ) && current_user_can( 'edit_post', $cover ) ) ) ) {
			set_post_thumbnail( $post_id, $cover );
		} elseif ( $ids ) {
			set_post_thumbnail( $post_id, $ids[0] );
		}
		if ( $ids ) {
			foreach ( $ids as $id ) {
				// Photographs picked from the library stay attached where they were.
				if ( ! (int) get_post_field( 'post_parent', $id ) || '1' === get_post_meta( $id, '_wbt_quick', true ) ) {
					wp_update_post(
						array(
							'ID'          => $id,
							'post_parent' => $post_id,
						)
					);
				}
				if ( $social ) {
					update_post_meta( $id, '_dss_share', '1' );
				}
			}
		}

		// Rank Math reads these for the search result snippet.
		update_post_meta( $post_id, 'rank_math_description', $excerpt );
		if ( '' !== $focus ) {
			update_post_meta( $post_id, 'rank_math_focus_keyword', $focus );
		}

		// New photographs go at the start of the chosen gallery.
		if ( $gallery && $ids && class_exists( 'WBG_Galleries' ) && WBG_TYPE === get_post_type( $gallery ) ) {
			update_post_meta( $gallery, WBG_META_IMAGES, array_values( array_unique( array_merge( $ids, WBG_Galleries::get_images( $gallery ) ) ) ) );
		}

		wp_send_json_success(
			array(
				'post_id' => (int) $post_id,
				'title'   => get_the_title( $post_id ),
				'edit'    => get_edit_post_link( $post_id, 'raw' ),
				'preview' => get_preview_post_link( $post_id ),
				'address' => '/' . get_post_field( 'post_name', $post_id ) . '/',
				'updated' => $updating,
				'dated'   => '' !== $stamp ? wp_date( 'j F Y', strtotime( $stamp . ' UTC' ), new DateTimeZone( 'UTC' ) ) : '',
				'redated' => $redated,
				'checks'  => $checks,
			)
		);
	}

	/**
	 * Make the changes the search engine check asks for: a title that names
	 * the place and fits, a search description of the right length, a first
	 * paragraph that names the place. Facts and voice stay as they are.
	 */
	public static function ajax_fix() {
		self::guard();
		if ( '' === self::api_key() ) {
			wp_send_json_error( array( 'message' => __( 'Making the changes needs an OpenAI key.', 'wb-gallery' ) ) );
		}
		$need  = isset( $_POST['need'] ) && is_array( $_POST['need'] ) ? array_intersect( array_map( 'sanitize_key', wp_unslash( $_POST['need'] ) ), array( 'title', 'description', 'first' ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		$title = self::field( 'title' );
		$desc  = self::field( 'description' );
		$first = self::field( 'first', true );
		$place = self::field( 'place' );
		$where = self::field( 'location' );
		$focus = self::field( 'focus' );
		$sofar = self::field( 'sofar', true );
		if ( empty( $need ) ) {
			wp_send_json_success( array() );
		}

		$ask = array();
		if ( in_array( 'title', $need, true ) ) {
			$ask[] = '"title": the post title, rewritten to be 60 characters or fewer and to name the place' . ( '' !== $place ? ' ("' . $place . '")' : '' ) . '. Keep his wording where you can; no clickbait, no full stop.';
		}
		if ( in_array( 'description', $need, true ) ) {
			$ask[] = '"description": the line shown under the title in a search result: one or two plain sentences, between 120 and 150 characters in total, naming the place and saying what the reader will see. No hype, no "discover" or "explore the".';
		}
		if ( in_array( 'first', $need, true ) ) {
			$ask[] = '"first": the first paragraph, changed as little as possible so that its first sentence names the place' . ( '' !== $place ? ' exactly as "' . $place . '"' : '' ) . '. Same facts, same voice, about the same length.';
		}
		$reply = self::ask(
			'You tidy a blog post by a British urban explorer and photographer so that search engines understand it. Change only what you are asked to, never add a fact that is not already in the post, keep his first-person voice, and write British English. Reply with JSON only, containing exactly these keys: ' . implode( ' ', $ask ),
			'Place: ' . trim( $place . ( '' !== $where ? ', ' . $where : '' ) ) . "\nSearch phrase the post is aimed at: " . $focus . "\nTitle now: " . $title . "\nSearch description now: " . $desc . "\nFirst paragraph now: " . $first . "\n\nThe whole post, for reference:\n" . $sofar,
			'',
			90
		);
		if ( is_wp_error( $reply ) ) {
			wp_send_json_error( array( 'message' => $reply->get_error_message() ) );
		}

		$out = array();
		if ( in_array( 'title', $need, true ) && ! empty( $reply['title'] ) ) {
			$new = rtrim( sanitize_text_field( (string) $reply['title'] ), '. ' );
			if ( '' !== $new && strlen( $new ) <= 65 ) {
				$out['title'] = $new;
			}
		}
		if ( in_array( 'description', $need, true ) && ! empty( $reply['description'] ) ) {
			$new = sanitize_text_field( (string) $reply['description'] );
			if ( strlen( $new ) > 158 ) {
				// Cut at the last whole sentence, or failing that the last whole word.
				$cut = substr( $new, 0, 156 );
				$end = strrpos( $cut, '. ' );
				$new = false !== $end && $end > 80 ? substr( $cut, 0, $end + 1 ) : rtrim( substr( $cut, 0, (int) strrpos( $cut, ' ' ) ), ',;: ' ) . '.';
			}
			if ( strlen( $new ) >= 80 ) {
				$out['description'] = $new;
			}
		}
		if ( in_array( 'first', $need, true ) && ! empty( $reply['first'] ) ) {
			$new = trim( preg_replace( '/\s+/', ' ', sanitize_textarea_field( (string) $reply['first'] ) ) );
			if ( '' !== $new && ( '' === $place || false !== stripos( $new, $place ) ) ) {
				$out['first'] = $new;
			}
		}
		wp_send_json_success( $out );
	}

	/* ---------- Opening a saved draft again ---------- */

	/**
	 * Whether a post is a Quick Post draft this user may reopen here.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function reopenable( $post_id ) {
		return $post_id && 'post' === get_post_type( $post_id ) && '1' === get_post_meta( $post_id, '_wbt_quick', true ) && 'publish' !== get_post_status( $post_id ) && 'trash' !== get_post_status( $post_id ) && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Posts list: "Open in Quick Post" on drafts made here.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_action( $actions, $post ) {
		if ( self::reopenable( $post->ID ) ) {
			$actions['wbt_quick'] = '<a href="' . esc_url( admin_url( 'admin.php?page=wbt-quick-post&draft=' . (int) $post->ID ) ) . '">' . esc_html__( 'Open in Quick Post', 'wb-gallery' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * AJAX: the drafts that can be carried on with.
	 */
	public static function ajax_drafts() {
		self::guard();
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'draft', 'pending', 'future', 'private' ),
				'meta_key'       => '_wbt_quick', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
				'posts_per_page' => 12,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$thumb = get_the_post_thumbnail_url( $post->ID, 'thumbnail' );
			$out[] = array(
				'id'    => (int) $post->ID,
				'title' => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'wb-gallery' ),
				/* translators: %s: how long ago */
				'when'  => sprintf( __( 'saved %s ago', 'wb-gallery' ), human_time_diff( (int) get_post_modified_time( 'U', true, $post ) ) ),
				'thumb' => $thumb ? $thumb : '',
			);
		}
		wp_send_json_success( array( 'drafts' => $out ) );
	}

	/**
	 * AJAX: everything needed to put a saved draft back on the screen.
	 */
	public static function ajax_load() {
		self::guard();
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::reopenable( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That post cannot be opened in Quick Post: only drafts made here, and not yet published, can.', 'wb-gallery' ) ) );
		}
		$post   = get_post( $post_id );
		$state  = get_post_meta( $post_id, '_wbt_quick_state', true );
		$state  = is_array( $state ) ? $state : array();
		$visits = isset( $state['visits'] ) && is_array( $state['visits'] ) && count( $state['visits'] ) >= 2 ? array_values( $state['visits'] ) : array();
		$all    = array();

		$in_galleries = array();
		$in_features  = array();

		// The post back into pieces. The gallery link and the gallery itself are
		// left out: saving puts them back.
		$blocks  = array();
		$ids     = array();
		$foreign = 0;
		$link    = wp_strip_all_tags( sprintf( __( 'More photographs like these are in the %s gallery.', 'wb-gallery' ), '|' ) );
		$link    = trim( (string) strstr( $link, '|', true ) );
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
			$text = trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
			if ( 'core/paragraph' === $name ) {
				if ( '' === $text || ( '' !== $link && 0 === strpos( $text, $link ) && false !== strpos( $html, '<a ' ) ) ) {
					continue;
				}
				$blocks[] = array(
					'type' => 'p',
					'text' => $text,
				);
			} elseif ( 'core/heading' === $name ) {
				if ( '' !== $text ) {
					$blocks[] = array(
						'type' => 'h',
						'text' => $text,
					);
				}
			} elseif ( 'core/shortcode' === $name && preg_match( '/\[(wb_feature|wb_gallery)\b[^\]]*\bids="([\d,\s]+)"/', $html, $m ) ) {
				if ( 'wb_feature' === $m[1] ) {
					$blocks[] = array(
						'type' => 'feature',
						'text' => '',
					);
				}
				$listed = wp_parse_id_list( $m[2] );
				if ( 'wb_gallery' === $m[1] ) {
					// A visit's own gallery is a movable piece; the last gallery is not.
					foreach ( $visits as $n => $visit ) {
						if ( ! empty( $visit['ids'] ) && ! array_diff( $listed, $visit['ids'] ) && ! isset( $all[ 'v' . $n ] ) ) {
							$blocks[]       = array(
								'type'  => 'visit',
								'visit' => $n,
								'text'  => isset( $visit['label'] ) ? (string) $visit['label'] : '',
							);
							$all[ 'v' . $n ] = true;
							break;
						}
					}
				}
				if ( 'wb_gallery' === $m[1] ) {
					$in_galleries = array_merge( $in_galleries, $listed );
				} elseif ( empty( $in_features ) ) {
					$in_features = $listed;
				}
			} elseif ( '' !== $name || '' !== $text ) {
				++$foreign; // something added in the post editor that has no piece here
			}
		}

		$ids = array_values( array_unique( $in_galleries ? $in_galleries : $in_features ) );

		// With visits, every visit's photographs come back, in visit order.
		$visit_of = array();
		if ( $visits ) {
			$every = array();
			foreach ( $visits as $n => $visit ) {
				foreach ( isset( $visit['ids'] ) && is_array( $visit['ids'] ) ? $visit['ids'] : array() as $id ) {
					$every[]               = (int) $id;
					$visit_of[ (int) $id ] = $n;
				}
			}
			$ids = array_values( array_unique( array_merge( $every, $ids ) ) );
		}

		$photos = array();
		foreach ( $ids as $id ) {
			if ( ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$thumb    = wp_get_attachment_image_src( $id, 'medium' );
			$photos[] = array(
				'visit'   => isset( $visit_of[ $id ] ) ? $visit_of[ $id ] : 0,
				'id'      => (int) $id,
				'title'   => get_the_title( $id ),
				'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'file'    => wp_basename( (string) get_attached_file( $id ) ),
				'thumb'   => $thumb ? $thumb[0] : '',
				// Uploaded in Quick Post for this very post; anything else came from the library.
				'library' => ! ( '1' === get_post_meta( $id, '_wbt_quick', true ) && (int) get_post_field( 'post_parent', $id ) === $post_id ),
			);
		}

		$cover = (int) get_post_thumbnail_id( $post_id );
		$outer = null;
		if ( $cover && ! in_array( $cover, $ids, true ) ) {
			$thumb = wp_get_attachment_image_src( $cover, 'medium' );
			$outer = array(
				'id'    => $cover,
				'title' => get_the_title( $cover ),
				'thumb' => $thumb ? $thumb[0] : '',
			);
		}

		$categories = wp_get_post_categories( $post_id );
		wp_send_json_success(
			array(
				'post_id'     => $post_id,
				'title'       => $post->post_title,
				'description' => $post->post_excerpt,
				'category'    => $categories ? (int) $categories[0] : 0,
				'blocks'      => $blocks,
				'photos'      => $photos,
				'cover'       => $cover,
				'outer'       => $outer,
				'date'        => (string) get_post_meta( $post_id, '_wbt_backdated', true ),
				'notes'       => isset( $state['notes'] ) ? (string) $state['notes'] : '',
				'place'       => isset( $state['place'] ) ? (string) $state['place'] : '',
				'location'    => isset( $state['location'] ) ? (string) $state['location'] : '',
				'visited'     => isset( $state['visited'] ) ? (string) $state['visited'] : '',
				'background'  => ! isset( $state['background'] ) || $state['background'] ? 1 : 0,
				'gallery'     => isset( $state['gallery'] ) ? (int) $state['gallery'] : 0,
				'focus'       => isset( $state['focus'] ) ? (string) $state['focus'] : (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true ),
				'tags'        => isset( $state['tags'] ) && is_array( $state['tags'] ) ? array_values( $state['tags'] ) : wp_get_post_tags( $post_id, array( 'fields' => 'names' ) ),
				'foreign'     => $foreign,
				'visits'      => array_map(
					static function ( $visit ) {
						return array(
							'label' => isset( $visit['label'] ) ? (string) $visit['label'] : '',
							'note'  => isset( $visit['note'] ) ? (string) $visit['note'] : '',
						);
					},
					$visits
				),
			)
		);
	}

	/* ---------- Speaking instead of typing ---------- */

	/**
	 * AJAX: a recording of the photographer talking, turned into text.
	 */
	public static function ajax_transcribe() {
		self::guard();
		$key = self::api_key();
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Turning speech into text needs an OpenAI key.', 'wb-gallery' ) ) );
		}
		if ( empty( $_FILES['audio']['tmp_name'] ) || ! empty( $_FILES['audio']['error'] ) || ! is_uploaded_file( $_FILES['audio']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
			wp_send_json_error( array( 'message' => __( 'The recording did not reach the site. Try again, a little shorter.', 'wb-gallery' ) ) );
		}
		$size = (int) filesize( $_FILES['audio']['tmp_name'] ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		if ( $size < 800 ) {
			wp_send_json_error( array( 'message' => __( 'Nothing was recorded. Check the microphone is allowed for this site and try again.', 'wb-gallery' ) ) );
		}
		if ( $size > 24 * 1024 * 1024 ) {
			wp_send_json_error( array( 'message' => __( 'That recording is too long to send in one go. Record it in two or three shorter parts.', 'wb-gallery' ) ) );
		}
		// The recorder says what it made; anything else is sent as webm.
		$kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$types = array(
			'mp4'  => 'audio/mp4',
			'm4a'  => 'audio/mp4',
			'webm' => 'audio/webm',
			'ogg'  => 'audio/ogg',
			'wav'  => 'audio/wav',
		);
		$ext   = isset( $types[ $kind ] ) ? $kind : 'webm';
		$audio = (string) file_get_contents( $_FILES['audio']['tmp_name'] ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput,WordPress.WP.AlternativeFunctions

		$text  = '';
		$error = '';
		// The current model first; the older one if this key cannot use it.
		foreach ( array( 'gpt-transcribe', 'whisper-1' ) as $model ) {
			$boundary = 'wbt' . wp_generate_password( 24, false );
			$body     = '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"model\"\r\n\r\n" . $model . "\r\n"
				. '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"file\"; filename=\"speech." . $ext . "\"\r\nContent-Type: " . $types[ $ext ] . "\r\n\r\n" . $audio . "\r\n"
				. '--' . $boundary . "--\r\n";
			$response = wp_remote_post(
				'https://api.openai.com/v1/audio/transcriptions',
				array(
					'timeout' => 120,
					'headers' => array(
						'Authorization' => 'Bearer ' . $key,
						'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
					),
					'body'    => $body,
				)
			);
			if ( is_wp_error( $response ) ) {
				$error = $response->get_error_message();
				break;
			}
			$reply = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( 200 === (int) wp_remote_retrieve_response_code( $response ) && is_array( $reply ) && isset( $reply['text'] ) ) {
				$text  = trim( sanitize_textarea_field( (string) $reply['text'] ) );
				$error = '';
				break;
			}
			$error = is_array( $reply ) && isset( $reply['error']['message'] ) ? (string) $reply['error']['message'] : 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
			// Only a problem with the model itself is worth a second try.
			if ( ! preg_match( '/model/i', $error ) ) {
				break;
			}
		}
		if ( '' !== $error ) {
			wp_send_json_error( array( 'message' => 'OpenAI: ' . $error ) );
		}
		if ( '' === $text ) {
			wp_send_json_error( array( 'message' => __( 'No words could be made out in that recording.', 'wb-gallery' ) ) );
		}
		wp_send_json_success( array( 'text' => $text ) );
	}

	/* ---------- Ideas: sets of photographs that would make a post ---------- */

	/**
	 * Film stocks looked for in titles, captions, keywords and file names.
	 *
	 * @return array [ label => pattern ].
	 */
	private static function film_stocks() {
		return array(
			'Kodak Portra 160'     => 'portra\W?160',
			'Kodak Portra 400'     => 'portra\W?400',
			'Kodak Portra 800'     => 'portra\W?800',
			'Kodak Portra'         => 'portra',
			'Kodak Ektar 100'      => 'ektar',
			'Kodak Gold 200'       => '(kodak\W?gold|gold\W?200)',
			'Kodak Ultramax 400'   => 'ultra\W?max',
			'Kodak ColorPlus 200'  => 'colou?r\W?plus',
			'Kodak Ektachrome'     => 'ektachrome',
			'Kodak Tri-X 400'      => 'tri\W?x',
			'Kodak T-Max'          => 't\W?max',
			'Kodak Vision3'        => '(vision\W?3|250d|500t)',
			'Ilford HP5 Plus'      => 'hp\W?5',
			'Ilford FP4 Plus'      => 'fp\W?4',
			'Ilford Delta'         => 'ilford\W?delta|delta\W?(100|400|3200)',
			'Ilford XP2 Super'     => 'xp\W?2',
			'Ilford Pan F'         => 'pan\W?f\b',
			'Kentmere'             => 'kentmere',
			'Fomapan'              => 'foma',
			'CineStill 800T'       => 'cine\W?still\W?800|800t',
			'CineStill'            => 'cine\W?still',
			'Fujifilm Velvia'      => 'velvia',
			'Fujifilm Provia'      => 'provia',
			'Fujifilm Superia'     => 'superia',
			'Fujifilm C200'        => 'fuji\w*\W?c\W?200',
			'Fujifilm Pro 400H'    => '400h',
			'Lomography film'      => 'lomo(graphy)?\W?(colou?r|100|400|800|purple|metropolis)',
			'Harman Phoenix'       => 'harman\W?phoenix|phoenix\W?200',
			'Agfa Vista'           => 'agfa\W?vista|vista\W?(200|400)',
		);
	}

	/**
	 * Sort photographs into sets that could each be a post. Pure: works on
	 * plain arrays so it can be checked without WordPress.
	 *
	 * @param array $items     [ id, text, camera, day, galleries[] ] newest first.
	 * @param array $galleries [ id => title ].
	 * @return array Groups: key, kind, label, subject, starter, ids.
	 */
	public static function sort_into_groups( $items, $galleries = array() ) {
		$sets     = array();
		$scanner  = '/noritsu|qss-|ez controller|sp-?3000|sp-?500\b|frontier|perfection|opticfilm|plustek|pakon|coolscan|primefilm|flextight|imacon|film\W?scan|scanner/i';
		$put      = static function ( $key, $kind, $label, $starter, $id ) use ( &$sets ) {
			if ( ! isset( $sets[ $key ] ) ) {
				$sets[ $key ] = array(
					'key'     => $key,
					'kind'    => $kind,
					'label'   => $label,
					'subject' => $label,
					'starter' => $starter,
					'ids'     => array(),
				);
			}
			$sets[ $key ]['ids'][] = (int) $id;
		};

		foreach ( $items as $item ) {
			$text = strtolower( (string) $item['text'] );

			// Film stock: the most specific name that matches, once per photograph.
			foreach ( self::film_stocks() as $label => $pattern ) {
				if ( preg_match( '/(?<![a-z0-9])(' . $pattern . ')(?![0-9])/i', $text ) ) {
					$put( 'film-' . sanitize_title( $label ), 'film', $label, sprintf( 'A set of my photographs shot on %s film.', $label ), $item['id'] );
					break;
				}
			}
			if ( preg_match( '/(?<![0-9])35\s?mm\b/', $text ) && false !== strpos( $text, 'film' ) ) {
				$put( 'format-35mm', 'film', '35mm film', 'A set of my photographs shot on 35mm film.', $item['id'] );
			} elseif ( preg_match( '/medium format|\b120 film|\b6x6\b|\b6x7\b|\b645\b/', $text ) ) {
				$put( 'format-120', 'film', 'Medium format film', 'A set of my photographs shot on medium format film.', $item['id'] );
			}

			$camera = trim( (string) $item['camera'] );
			if ( '' !== $camera ) {
				if ( preg_match( $scanner, $camera ) ) {
					$put( 'scan-' . sanitize_title( $camera ), 'film', sprintf( 'Film scans (%s scanner)', $camera ), 'A set of my photographs shot on film.', $item['id'] );
				} else {
					$put( 'camera-' . sanitize_title( $camera ), 'camera', $camera, sprintf( 'A set of photographs taken with my %s.', $camera ), $item['id'] );
				}
			}

			if ( ! empty( $item['day'] ) ) {
				$put( 'day-' . $item['day'], 'day', 'Taken on ' . gmdate( 'j F Y', strtotime( $item['day'] . ' 12:00:00 UTC' ) ), 'A set of photographs I took on ' . gmdate( 'j F Y', strtotime( $item['day'] . ' 12:00:00 UTC' ) ) . '.', $item['id'] );
			}

			foreach ( (array) $item['galleries'] as $gallery_id ) {
				if ( isset( $galleries[ $gallery_id ] ) ) {
					$put( 'gallery-' . (int) $gallery_id, 'gallery', sprintf( '%s gallery', $galleries[ $gallery_id ] ), sprintf( 'A set of photographs from my %s gallery.', $galleries[ $gallery_id ] ), $item['id'] );
				}
			}
		}

		// A set needs enough photographs to carry a post: three on film (rolls
		// are short), five otherwise. A camera that took nearly everything is
		// not a set, it is just the camera.
		$total = count( $items );
		$order = array( 'film' => 0, 'camera' => 1, 'day' => 2, 'gallery' => 3 );
		$kept  = array();
		foreach ( $sets as $set ) {
			$n = count( $set['ids'] );
			if ( $n < ( 'film' === $set['kind'] ? 3 : 5 ) ) {
				continue;
			}
			if ( 'camera' === $set['kind'] && $total > 20 && $n > 0.6 * $total ) {
				continue;
			}
			$set['count'] = $n;
			$kept[]       = $set;
		}
		usort(
			$kept,
			static function ( $a, $b ) use ( $order ) {
				if ( $order[ $a['kind'] ] !== $order[ $b['kind'] ] ) {
					return $order[ $a['kind'] ] - $order[ $b['kind'] ];
				}
				return $b['count'] - $a['count'];
			}
		);

		// No more than four of any one kind, so the list stays short.
		$seen = array();
		$out  = array();
		$same = array();
		foreach ( $kept as $set ) {
			// Two names for exactly the same photographs: keep the first.
			$print = implode( ',', $set['ids'] );
			if ( isset( $same[ $print ] ) ) {
				continue;
			}
			$same[ $print ]       = true;
			$seen[ $set['kind'] ] = isset( $seen[ $set['kind'] ] ) ? $seen[ $set['kind'] ] + 1 : 1;
			if ( $seen[ $set['kind'] ] <= ( 'film' === $set['kind'] ? 6 : 4 ) ) {
				$out[] = $set;
			}
		}
		return $out;
	}

	/**
	 * Photographs already used in a post (in its text, a gallery or large
	 * photograph list, or as its lead image).
	 *
	 * @return array [ id => true ].
	 */
	private static function used_in_posts() {
		$used = array();
		foreach ( get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'publish', 'draft', 'private', 'future', 'pending' ),
				'posts_per_page' => 400,
				'no_found_rows'  => true,
			)
		) as $post ) {
			$thumb = (int) get_post_thumbnail_id( $post->ID );
			if ( $thumb ) {
				$used[ $thumb ] = true;
			}
			if ( preg_match_all( '/wp-image-(\d+)|"id":(\d+)/', $post->post_content, $found ) ) {
				foreach ( array_merge( $found[1], $found[2] ) as $id ) {
					if ( '' !== $id ) {
						$used[ (int) $id ] = true;
					}
				}
			}
			if ( preg_match_all( '/\bids="([\d,\s]+)"/', $post->post_content, $found ) ) {
				foreach ( $found[1] as $list ) {
					foreach ( wp_parse_id_list( $list ) as $id ) {
						$used[ $id ] = true;
					}
				}
			}
		}
		return $used;
	}

	/**
	 * Suggest posts: sort the photographs not yet in a post into sets (film
	 * stock, camera, day, gallery, and themes the AI spots in the titles) and
	 * give each an idea.
	 */
	public static function ajax_ideas() {
		self::guard();

		$used      = self::used_in_posts();
		$galleries = array();
		$member    = array();
		if ( class_exists( 'WBG_Galleries' ) ) {
			foreach ( get_posts(
				array(
					'post_type'      => WBG_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 60,
					'no_found_rows'  => true,
				)
			) as $gallery ) {
				$galleries[ (int) $gallery->ID ] = $gallery->post_title;
				foreach ( WBG_Galleries::get_images( $gallery->ID ) as $image_id ) {
					$member[ (int) $image_id ][] = (int) $gallery->ID;
				}
			}
		}

		$items  = array();
		$titles = array();
		$logo   = function_exists( 'wbt_logo_id' ) ? (int) wbt_logo_id() : 0;
		foreach ( get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp' ),
				'posts_per_page' => 800,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		) as $photo ) {
			if ( isset( $used[ $photo->ID ] ) || $photo->ID === $logo ) {
				continue;
			}
			$meta  = wp_get_attachment_metadata( $photo->ID );
			$exif  = is_array( $meta ) && isset( $meta['image_meta'] ) && is_array( $meta['image_meta'] ) ? $meta['image_meta'] : array();
			$words = isset( $exif['keywords'] ) && is_array( $exif['keywords'] ) ? implode( ' ', $exif['keywords'] ) : '';
			$file  = is_array( $meta ) && ! empty( $meta['file'] ) ? wp_basename( $meta['file'] ) : '';
			$taken = ! empty( $exif['created_timestamp'] ) ? (int) $exif['created_timestamp'] : 0;

			$items[] = array(
				'id'        => (int) $photo->ID,
				'text'      => implode( ' ', array( $photo->post_title, $photo->post_excerpt, $photo->post_content, (string) get_post_meta( $photo->ID, '_wp_attachment_image_alt', true ), $words, isset( $exif['title'] ) ? $exif['title'] : '', isset( $exif['caption'] ) ? $exif['caption'] : '', str_replace( array( '-', '_' ), ' ', $file ) ) ),
				'camera'    => isset( $exif['camera'] ) ? (string) $exif['camera'] : '',
				'day'       => $taken > 0 ? gmdate( 'Y-m-d', $taken ) : '',
				'galleries' => isset( $member[ $photo->ID ] ) ? $member[ $photo->ID ] : array(),
			);
			// Only titles that say something are worth showing the AI.
			if ( count( $titles ) < 160 && str_word_count( $photo->post_title ) >= 3 ) {
				$titles[ (int) $photo->ID ] = $photo->post_title;
			}
		}

		if ( count( $items ) < 3 ) {
			wp_send_json_error( array( 'message' => __( 'There are not enough photographs in the Media Library that are not already in a post.', 'wb-gallery' ) ) );
		}

		$groups  = self::sort_into_groups( $items, $galleries );
		$warning = '';

		if ( '' !== self::api_key() ) {
			$brief = array();
			foreach ( $groups as $group ) {
				$sample = array();
				foreach ( array_slice( $group['ids'], 0, 8 ) as $id ) {
					$sample[] = get_the_title( $id );
				}
				$brief[] = $group['key'] . ' | ' . $group['label'] . ' | ' . $group['count'] . ' photographs | e.g. ' . implode( '; ', $sample );
			}
			$list = array();
			foreach ( $titles as $id => $title ) {
				$list[] = $id . ' | ' . $title;
			}
			$reply = self::ask(
				'You help ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ', a British urban explorer, traveller and photographer, decide what to post on his website\'s blog. You are given (A) sets of his photographs that have not been in a post yet, sorted by film stock, camera, day or gallery, and (B) a list of individual photographs as "id | title". '
				. 'For every set in A, suggest one blog post that would use it. Then, from B, pick out up to 4 further sets of 4 or more photographs that clearly belong together (the same place, subject or theme, judged only from the titles) and suggest a post for each. Do not repeat a set from A. '
				. 'A good idea is specific, is something people actually search for, and suits a personal photography site: e.g. for a film stock, how that film handled the light in these particular places; for a camera, what it is like to carry and shoot with. Never state facts about his trips that the titles do not show. British English, plain words, no hype. '
				. 'Reply with JSON only: {"ideas": {"<set key>": {"title": "a working post title of 5 to 10 words", "angle": "one sentence: what the post would cover", "ask": "one short question asking him for the thing only he knows that the post needs"}}, "themes": [{"label": "2 to 5 words naming the set", "ids": [numbers from B], "title": "...", "angle": "...", "ask": "..."}]}',
				"A. Sets:\n" . ( $brief ? implode( "\n", $brief ) : '(none)' ) . "\n\nB. Photographs:\n" . ( $list ? implode( "\n", $list ) : '(none)' ),
				'',
				75
			);
			if ( is_wp_error( $reply ) ) {
				$warning = $reply->get_error_message();
			} else {
				$text = static function ( $from, $key ) {
					return is_array( $from ) && isset( $from[ $key ] ) && is_scalar( $from[ $key ] ) ? sanitize_text_field( (string) $from[ $key ] ) : '';
				};
				foreach ( $groups as $i => $group ) {
					$idea = isset( $reply['ideas'][ $group['key'] ] ) ? $reply['ideas'][ $group['key'] ] : array();
					foreach ( array( 'title', 'angle', 'ask' ) as $key ) {
						$groups[ $i ][ $key ] = $text( $idea, $key );
					}
				}
				$themes = isset( $reply['themes'] ) && is_array( $reply['themes'] ) ? array_slice( $reply['themes'], 0, 4 ) : array();
				foreach ( $themes as $n => $theme ) {
					// Only photographs that were really on the list.
					$ids   = isset( $theme['ids'] ) && is_array( $theme['ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $theme['ids'] ) ) ) ) : array();
					$ids   = array_values( array_filter( $ids, static function ( $id ) use ( $titles ) { return isset( $titles[ $id ] ); } ) );
					$label = $text( $theme, 'label' );
					if ( count( $ids ) < 4 || '' === $label ) {
						continue;
					}
					$groups[] = array(
						'key'     => 'theme-' . $n,
						'kind'    => 'theme',
						'label'   => $label,
						'subject' => $label,
						'starter' => sprintf( 'A set of my photographs: %s.', $label ),
						'ids'     => $ids,
						'count'   => count( $ids ),
						'title'   => $text( $theme, 'title' ),
						'angle'   => $text( $theme, 'angle' ),
						'ask'     => $text( $theme, 'ask' ),
					);
				}
			}
		}

		if ( empty( $groups ) ) {
			wp_send_json_error(
				array(
					'message' => '' !== $warning
						/* translators: %s: reason */
						? sprintf( __( 'No sets were found from camera, film or date details, and the AI could not look for themes (%s).', 'wb-gallery' ), $warning )
						: __( 'No sets were found. Photographs are grouped by the camera and date saved inside the file, and by film names in titles, captions, keywords or file names; yours do not carry enough of those yet. Adding the film or camera to the titles (Media > Quick Rename) makes them groupable.', 'wb-gallery' ),
				)
			);
		}

		foreach ( $groups as $i => $group ) {
			$photos = array();
			foreach ( array_slice( $group['ids'], 0, 30 ) as $id ) {
				$thumb    = wp_get_attachment_image_src( $id, 'medium' );
				$photos[] = array(
					'id'    => (int) $id,
					'title' => get_the_title( $id ),
					'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
					'file'  => wp_basename( (string) get_attached_file( $id ) ),
					'thumb' => $thumb ? $thumb[0] : '',
				);
			}
			$groups[ $i ]['photos'] = $photos;
			unset( $groups[ $i ]['ids'] );
		}

		wp_send_json_success(
			array(
				'groups'  => $groups,
				'looked'  => count( $items ),
				'warning' => $warning,
			)
		);
	}

	/**
	 * The screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'publish_posts' ) ) {
			return;
		}
		$galleries = class_exists( 'WBG_Galleries' ) ? get_posts(
			array(
				'post_type'      => WBG_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		) : array();
		?>
		<div class="wrap wbt-qp">
			<h1><?php esc_html_e( 'Quick Post', 'wb-gallery' ); ?> <span class="wbt-qp-version">v<?php echo esc_html( WBT_VERSION ); ?></span>
				<button type="button" class="page-title-action" id="qp-reset"><?php esc_html_e( 'Clear and start a new post', 'wb-gallery' ); ?></button>
			</h1>
			<p class="wbt-qp-lead"><?php esc_html_e( 'Say what the photographs are, add them, and it names the files, writes the descriptions and drafts the post. Nothing is published until you publish it.', 'wb-gallery' ); ?></p>

			<?php if ( '' === self::api_key() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'No OpenAI key is saved (Galleries > Settings, or the Social Share plugin\'s settings). Without one, fill in "Place or subject" under Details yourself: photographs are renamed from it and uploaded, and your words go into the draft as written.', 'wb-gallery' ); ?></p></div>
			<?php endif; ?>

			<ol class="wbt-qp-steps" id="qp-steps" hidden>
				<li><button type="button" data-go="1"><b>1</b> <?php esc_html_e( 'About them', 'wb-gallery' ); ?></button></li>
				<li><button type="button" data-go="2"><b>2</b> <?php esc_html_e( 'Photographs', 'wb-gallery' ); ?></button></li>
				<li><button type="button" data-go="3"><b>3</b> <?php esc_html_e( 'Write it', 'wb-gallery' ); ?></button></li>
				<li><button type="button" data-go="4"><b>4</b> <?php esc_html_e( 'Arrange and save', 'wb-gallery' ); ?></button></li>
			</ol>

			<div class="wbt-qp-step" data-step="1">
				<h2><span>1</span> <?php esc_html_e( 'What are these photographs?', 'wb-gallery' ); ?></h2>
				<div class="wbt-qp-drafts" id="qp-drafts" hidden>
					<strong><?php esc_html_e( 'Carry on with a draft', 'wb-gallery' ); ?></strong>
					<ul id="qp-draft-list"></ul>
					<p class="wbt-qp-status" id="qp-drafts-status" aria-live="polite"></p>
				</div>
				<p>
					<label for="qp-notes" class="screen-reader-text"><?php esc_html_e( 'About these photographs', 'wb-gallery' ); ?></label>
					<textarea id="qp-notes" rows="6" placeholder="<?php esc_attr_e( 'e.g. Browning Barracks in Aldershot, went August 2026 with Trev. Old Parachute Regiment barracks being cleared for housing. Mess hall stripped out, regiment mural still on the stairwell wall, parade square full of weeds. Security drove past twice.', 'wb-gallery' ); ?>"></textarea>
				</p>
				<p class="wbt-qp-speak" id="qp-speak-row" hidden>
					<button type="button" class="button button-large" id="qp-speak" aria-pressed="false"><span class="wbt-qp-speak-dot" aria-hidden="true"></span><span id="qp-speak-label"><?php esc_html_e( 'Speak it instead', 'wb-gallery' ); ?></span></button>
					<span class="wbt-qp-status" id="qp-speak-status" aria-live="polite"></span>
				</p>
				<p class="wbt-qp-when wbt-qp-category">
					<label for="qp-category"><strong><?php esc_html_e( 'Category', 'wb-gallery' ); ?></strong> <?php esc_html_e( 'Where the post goes on the blog', 'wb-gallery' ); ?></label>
					<?php
					wp_dropdown_categories(
						array(
							'name'       => 'qp-category',
							'id'         => 'qp-category',
							'hide_empty' => false,
							'orderby'    => 'name',
						)
					);
					?>
				</p>
				<p><label class="wbt-qp-check"><input type="checkbox" id="qp-background" checked /> <?php esc_html_e( 'Fill in background about the place that I did not mention (history, what it was). You get a list of everything it added, to check before publishing.', 'wb-gallery' ); ?></label></p>
				<p class="wbt-qp-when">
					<label for="qp-date"><strong><?php esc_html_e( 'When did this happen?', 'wb-gallery' ); ?></strong> <?php esc_html_e( '(only for older content)', 'wb-gallery' ); ?></label>
					<input type="date" id="qp-date" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" />
					<button type="button" class="button-link" id="qp-date-clear" hidden><?php esc_html_e( 'Clear', 'wb-gallery' ); ?></button>
					<span class="description" id="qp-date-note"><?php esc_html_e( 'Leave empty and the post is dated the day you publish it. Pick a past date and the post is dated then, and so are the photographs you upload here, so they do not show under "Just added" on the home page.', 'wb-gallery' ); ?></span>
				</p>
				<div class="wbt-qp-visits" id="qp-visits-1">
					<p class="wbt-qp-visits-head">
						<strong><?php esc_html_e( 'Been more than once?', 'wb-gallery' ); ?></strong>
						<span><?php esc_html_e( 'Make it one post covering every visit: each gets its own section and its own photographs.', 'wb-gallery' ); ?></span>
					</p>
					<ol class="wbt-qp-visit-list" id="qp-visit-list-1"></ol>
					<p class="wbt-qp-visits-buttons">
						<button type="button" class="button" id="qp-multi"><?php esc_html_e( 'This post covers several visits', 'wb-gallery' ); ?></button>
						<span class="wbt-qp-status" id="qp-multi-status" aria-live="polite"></span>
					</p>
				</div>
				<details class="wbt-qp-details">
					<summary><?php esc_html_e( 'Details (worked out from what you wrote; open to check or change)', 'wb-gallery' ); ?></summary>
					<div class="wbt-qp-grid">
						<p>
							<label for="qp-place"><?php esc_html_e( 'Place or subject', 'wb-gallery' ); ?></label>
							<input type="text" id="qp-place" />
						</p>
						<p>
							<label for="qp-location"><?php esc_html_e( 'Where it is', 'wb-gallery' ); ?></label>
							<input type="text" id="qp-location" />
						</p>
						<p>
							<label for="qp-visited"><?php esc_html_e( 'When you went', 'wb-gallery' ); ?></label>
							<input type="text" id="qp-visited" />
						</p>
					</div>
				</details>
				<p class="wbt-qp-hint" id="qp-hint" hidden></p>
				<div class="wbt-qp-ideas">
					<p class="wbt-qp-ideas-ask">
						<strong><?php esc_html_e( 'Not sure what to post?', 'wb-gallery' ); ?></strong>
						<span><?php esc_html_e( 'It can sort the photographs you have not posted yet into sets (same film, camera, day, gallery or subject) and suggest a post for each.', 'wb-gallery' ); ?></span>
						<button type="button" class="button" id="qp-ideas"><?php esc_html_e( 'Suggest ideas', 'wb-gallery' ); ?></button>
					</p>
					<p class="wbt-qp-status" id="qp-ideas-status" aria-live="polite"></p>
					<ul class="wbt-qp-idea-list" id="qp-idea-list"></ul>
				</div>
				<p class="wbt-qp-nav">
					<button type="button" class="button button-primary button-hero" id="qp-next-1"><?php esc_html_e( 'Next: add the photographs', 'wb-gallery' ); ?></button>
					<span class="wbt-qp-status" id="qp-next-1-status" aria-live="polite"></span>
				</p>
			</div>

			<div class="wbt-qp-step" data-step="2">
				<h2><span>2</span> <?php esc_html_e( 'Add the photographs', 'wb-gallery' ); ?></h2>
				<p class="wbt-qp-naming" id="qp-naming"></p>
				<label class="wbt-qp-drop" for="qp-files">
					<strong><?php esc_html_e( 'Choose photographs, or drop them here', 'wb-gallery' ); ?></strong>
					<span>
						<?php
						/* translators: %s: size limit */
						echo esc_html( sprintf( __( 'JPEG, PNG or WebP. Up to %s each on this site. They upload one at a time.', 'wb-gallery' ), size_format( wp_max_upload_size() ) ) );
						?>
					</span>
					<input type="file" id="qp-files" accept="image/jpeg,image/png,image/webp" multiple />
				</label>
				<p class="wbt-qp-or">
					<span><?php esc_html_e( 'or', 'wb-gallery' ); ?></span>
					<button type="button" class="button button-large" id="qp-library"><?php esc_html_e( 'Choose from the Media Library', 'wb-gallery' ); ?></button>
					<span class="description"><?php esc_html_e( 'Photographs already on the site. They keep their names unless you press "Name it for me".', 'wb-gallery' ); ?></span>
				</p>
				<p class="wbt-qp-or" id="qp-folder-row" hidden>
					<span><?php esc_html_e( 'or', 'wb-gallery' ); ?></span>
					<button type="button" class="button button-large" id="qp-folder-btn"><?php esc_html_e( 'Choose a whole folder', 'wb-gallery' ); ?></button>
					<input type="file" id="qp-folder" webkitdirectory multiple hidden />
					<span class="description"><?php esc_html_e( 'Every photograph in it is added, and the folder name helps name them.', 'wb-gallery' ); ?></span>
				</p>
				<div class="wbt-qp-visits" id="qp-visits">
					<p class="wbt-qp-visits-head">
						<strong><?php esc_html_e( 'Been more than once?', 'wb-gallery' ); ?></strong>
						<span><?php esc_html_e( 'Split the photographs by visit and the post gets a section, and its own set of photographs, for each one.', 'wb-gallery' ); ?></span>
					</p>
					<ol class="wbt-qp-visit-list" id="qp-visit-list"></ol>
					<p class="wbt-qp-visits-buttons">
						<button type="button" class="button" id="qp-visit-auto"><?php esc_html_e( 'Sort into visits by date taken', 'wb-gallery' ); ?></button>
						<button type="button" class="button" id="qp-visit-add"><?php esc_html_e( 'Add a visit', 'wb-gallery' ); ?></button>
						<span class="wbt-qp-status" id="qp-visit-status" aria-live="polite"></span>
					</p>
				</div>
				<p class="wbt-qp-progress" aria-live="polite"></p>
				<ul class="wbt-qp-photos"></ul>
				<p class="description wbt-qp-photos-help" hidden><?php esc_html_e( 'Correct any title or description that is wrong. The featured image is the large one at the top of the post, and the one shown in lists and when the post is shared: press "Make featured image" on the one you want, or choose a different image on the next step.', 'wb-gallery' ); ?></p>
				<p class="wbt-qp-nav">
					<button type="button" class="button button-hero" data-go="1"><?php esc_html_e( 'Back', 'wb-gallery' ); ?></button>
					<button type="button" class="button button-primary button-hero" data-go="3"><?php esc_html_e( 'Next: write it', 'wb-gallery' ); ?></button>
				</p>
			</div>

			<div class="wbt-qp-step" data-step="3">
				<h2><span>3</span> <?php esc_html_e( 'Write it', 'wb-gallery' ); ?></h2>
				<div class="wbt-qp-grid">
					<p>
						<label for="qp-gallery"><?php esc_html_e( 'Also add the photographs to a gallery', 'wb-gallery' ); ?></label>
						<select id="qp-gallery">
							<option value="0"><?php esc_html_e( 'No, just the post', 'wb-gallery' ); ?></option>
							<?php foreach ( $galleries as $gallery ) : ?>
								<option value="<?php echo (int) $gallery->ID; ?>"><?php echo esc_html( $gallery->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				</div>
				<div class="wbt-qp-featured">
					<span class="wbt-qp-featured-frame"><img id="qp-featured-img" alt="" hidden /></span>
					<div>
						<strong><?php esc_html_e( 'Featured image', 'wb-gallery' ); ?></strong>
						<p id="qp-featured-text"></p>
						<p class="wbt-qp-featured-buttons">
							<button type="button" class="button" data-go="2"><?php esc_html_e( 'Pick one of this post\'s photographs', 'wb-gallery' ); ?></button>
							<button type="button" class="button" id="qp-featured-pick"><?php esc_html_e( 'Choose another image from the Media Library', 'wb-gallery' ); ?></button>
						</p>
					</div>
				</div>
				<p><label class="wbt-qp-check"><input type="checkbox" id="qp-features" checked /> <?php esc_html_e( 'Show up to three large photographs between the text: landscape ones only, in a 16:9 frame, picked at random each time the post is opened', 'wb-gallery' ); ?></label></p>
				<?php if ( defined( 'DSS_VERSION' ) ) : ?>
					<p><label><input type="checkbox" id="qp-social" /> <?php esc_html_e( 'Add these photographs to the social sharing rotation', 'wb-gallery' ); ?></label></p>
				<?php endif; ?>
				<p class="wbt-qp-nav">
					<button type="button" class="button button-hero" data-go="2"><?php esc_html_e( 'Back', 'wb-gallery' ); ?></button>
					<button type="button" class="button button-primary button-hero" id="qp-compose"><?php esc_html_e( 'Write the post', 'wb-gallery' ); ?></button>
					<span class="wbt-qp-status" id="qp-compose-status" aria-live="polite"></span>
				</p>
			</div>

			<div class="wbt-qp-step wbt-qp-build" id="qp-build" data-step="4" hidden>
				<h2><span>4</span> <?php esc_html_e( 'Arrange it and save', 'wb-gallery' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Every heading, paragraph and large photograph is its own piece. Move pieces with the arrows (or drag them), edit the words, remove a piece with the cross, or add your own.', 'wb-gallery' ); ?></p>

				<p>
					<label for="qp-title"><?php esc_html_e( 'Title', 'wb-gallery' ); ?></label>
					<input type="text" id="qp-title" />
				</p>
				<p>
					<label for="qp-description"><?php esc_html_e( 'Search description (the line under the title in Google)', 'wb-gallery' ); ?></label>
					<textarea id="qp-description" rows="2"></textarea>
				</p>

				<p class="wbt-qp-hint" id="qp-empty" hidden><?php esc_html_e( 'Nothing is written yet. Open a draft from "Carry on with a draft" on step 1, have it written on step 3, or add your own pieces below.', 'wb-gallery' ); ?></p>
				<ol class="wbt-qp-blocks" id="qp-blocks"></ol>
				<p class="wbt-qp-pinned" id="qp-pinned"></p>

				<p class="wbt-qp-add">
					<span><?php esc_html_e( 'Add your own:', 'wb-gallery' ); ?></span>
					<button type="button" class="button" data-add="p"><?php esc_html_e( 'Paragraph', 'wb-gallery' ); ?></button>
					<button type="button" class="button" data-add="h"><?php esc_html_e( 'Heading', 'wb-gallery' ); ?></button>
					<button type="button" class="button" data-add="feature"><?php esc_html_e( 'Large photograph', 'wb-gallery' ); ?></button>
				</p>

				<div class="wbt-qp-more">
					<label for="qp-topic"><?php esc_html_e( 'Want more text?', 'wb-gallery' ); ?></label>
					<div class="wbt-qp-more-row">
						<input type="text" id="qp-topic" placeholder="<?php esc_attr_e( 'What about? e.g. the history of the place, getting there. Leave empty to let it choose.', 'wb-gallery' ); ?>" />
						<button type="button" class="button" id="qp-more"><?php esc_html_e( 'Write another section', 'wb-gallery' ); ?></button>
					</div>
					<span class="wbt-qp-status" id="qp-more-status" aria-live="polite"></span>
				</div>

				<div id="qp-lists"></div>

				<p class="wbt-qp-nav">
					<button type="button" class="button button-hero" data-go="3"><?php esc_html_e( 'Back', 'wb-gallery' ); ?></button>
					<button type="button" class="button button-primary button-hero" id="qp-save"><?php esc_html_e( 'Save as a draft post', 'wb-gallery' ); ?></button>
					<span class="wbt-qp-status" id="qp-save-status" aria-live="polite"></span>
				</p>
				<div class="wbt-qp-result" hidden></div>
			</div>
		</div>
		<?php
	}
}
