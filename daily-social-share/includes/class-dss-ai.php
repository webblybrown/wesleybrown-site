<?php
/**
 * Writes the post text and hashtags with OpenAI.
 */

defined( 'ABSPATH' ) || exit;

class DSS_AI {

	/**
	 * Write a caption for a schedule row and save it. The result is always a
	 * draft: AI text is never posted until a person approves it.
	 *
	 * @param object $row Schedule row.
	 * @return string|WP_Error Caption.
	 */
	public static function write_for_row( $row ) {
		$caption = self::generate( (int) $row->attachment_id );
		if ( is_wp_error( $caption ) ) {
			if ( 'dss_needs_info' === $caption->get_error_code() ) {
				DSS_Queue::update( $row->id, array( 'caption' => '', 'status' => 'draft', 'error_message' => '' ) );
			}
			return $caption;
		}
		DSS_Queue::update(
			$row->id,
			array(
				'caption'       => $caption,
				'status'        => 'draft',
				'error_message' => '',
			)
		);
		return $caption;
	}

	/**
	 * Generate post text + hashtags for an image.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string|WP_Error
	 */
	/** @var array The model's last full reply, for apply_image_names(). */
	public static $last = array();

	/**
	 * After a post has been written from the photographer's own notes, give
	 * the photograph itself the real name too: title, caption, alt text and
	 * file name. Search engines then see the place, not a guess at what the
	 * picture looks like.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array What the photograph is now called.
	 */
	public static function apply_image_names( $attachment_id ) {
		$reply = self::$last;
		$title = isset( $reply['image_title'] ) && is_string( $reply['image_title'] ) ? sanitize_text_field( $reply['image_title'] ) : '';
		$alt   = isset( $reply['image_alt'] ) && is_string( $reply['image_alt'] ) ? sanitize_text_field( $reply['image_alt'] ) : '';
		$file  = isset( $reply['file_name'] ) && is_string( $reply['file_name'] ) ? sanitize_title( $reply['file_name'] ) : '';
		$notes = trim( (string) get_post_meta( $attachment_id, '_dss_notes', true ) );
		$post  = get_post( $attachment_id );
		if ( ! $post ) {
			return array();
		}
		$change = array( 'ID' => $attachment_id );
		if ( '' !== $title ) {
			$change['post_title']   = $title;
			$change['post_excerpt'] = $title;
		}
		if ( '' !== $notes ) {
			$change['post_content'] = $notes; // his own words, as the description
		}
		if ( count( $change ) > 1 ) {
			wp_update_post( wp_slash( $change ) );
		}
		if ( '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}
		$renamed = '';
		if ( '' !== $file && class_exists( 'WBT_Rename' ) && method_exists( 'WBT_Rename', 'rename_file' ) ) {
			$done    = WBT_Rename::rename_file( $attachment_id, $file );
			$renamed = is_wp_error( $done ) ? '' : (string) $done;
		}
		return array( 'title' => get_the_title( $attachment_id ), 'alt' => $alt, 'file' => $renamed );
	}

	public static function generate( $attachment_id ) {
		$settings = dss_get_settings();
		if ( '' === $settings['openai_key'] ) {
			return new WP_Error( 'dss_ai', __( 'Add your OpenAI API key in Social Share > Settings.', 'daily-social-share' ) );
		}

		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'dss_ai', __( 'That image no longer exists.', 'daily-social-share' ) );
		}

		$title      = trim( $post->post_title );
		$title_mode = ( '' === $title || self::title_is_filename( $attachment_id ) ) ? 'ignore' : 'subject';
		$count      = max( 0, min( 30, (int) $settings['hashtag_count'] ) );

		$system = self::system_prompt( $settings, $title_mode, $count );
		$user   = self::image_details( $post, $title_mode );

		$notes      = trim( (string) get_post_meta( $attachment_id, '_dss_notes', true ) );
		self::$last = array();
		if ( '' !== $notes ) {
			$user    = "NOTES FROM THE PHOTOGRAPHER about this photograph. These are the most reliable source: trust them above the title, alt text and everything else below, use the names and facts in them, and build the post from them.\n" . $notes . "\n\n" . $user;
			$system .= "\n" . 'Because the photographer has supplied notes, also add three fields to the JSON so the photograph itself can be given its real name: "image_title": a short factual title of 3 to 9 words naming the real place, and which part of it if the existing alt text shows that (for example "Ward corridor at High Royds Hospital, Menston"); "image_alt": one plain sentence of 10 to 20 words for someone who cannot see the picture, keeping what the existing alt text says is visible and naming the real place once; "file_name": up to 8 lower-case words joined by hyphens, the place first (for example "high-royds-hospital-menston-ward-corridor"). If there is no existing alt text, base image_alt on the notes and the title only, without inventing what is in the picture.';
			$system .= "\n" . 'IMPORTANT, and this overrides the rule about replying "known": false: the photographer has told you what he knows, so you ALWAYS write the post. Set "known": true. Use the most specific place his notes give, even if that is only an area ("a farmhouse in Mid Wales" gives the first line "Farmhouse, Mid Wales, Wales. 2016."). Never ask for more, never invent a name for the place, and never mention what is not known or was not recorded. Say what his notes say in plain words, in the first person where they are ("we found", "I visited"). If the notes are short, you may add one or two sentences of general background you are confident of about that kind of place or that area (for example why upland farmhouses in Wales were left empty), worded as general background and not as facts about this particular building. A short post is fine.';
		}

		// The post is about the place, so it is written from what is known
		// about the photograph, not from looking at it.
		$result = self::request( $settings, $system, $user, '' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::$last = $result;

		$text  = isset( $result['caption'] ) && is_string( $result['caption'] ) ? trim( $result['caption'] ) : '';
		$place = isset( $result['location'] ) && is_string( $result['location'] ) ? trim( $result['location'] ) : '';
		$known = ! ( isset( $result['known'] ) && false === $result['known'] );
		if ( '' !== $notes && '' === $text ) {
			$text = $notes; // his own words are better than nothing
		}
		if ( '' === $notes && ( ! $known || '' === $place ) || '' === $text ) {
			$missing = isset( $result['missing'] ) && is_string( $result['missing'] ) && '' !== trim( $result['missing'] ) ? trim( $result['missing'] ) : __( 'the name of the place and where it is', 'daily-social-share' );
			update_post_meta( $attachment_id, '_dss_needs_info', sanitize_text_field( $missing ) );
			return new WP_Error( 'dss_needs_info', sprintf( /* translators: %s: what is missing */ __( 'No post was written because the place is not known. Needed: %s. Add it to the image title or description, then press Rewrite.', 'daily-social-share' ), $missing ) );
		}
		delete_post_meta( $attachment_id, '_dss_needs_info' );

		// No emoji, whatever the model does.
		$text = trim( preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}\x{1F1E6}-\x{1F1FF}]/u', '', $text ) );

		$tags = array();
		if ( $count > 0 && ! empty( $result['hashtags'] ) && is_array( $result['hashtags'] ) ) {
			foreach ( $result['hashtags'] as $tag ) {
				$tag = preg_replace( '/[^\p{L}\p{N}_]/u', '', (string) $tag );
				if ( '' !== $tag && ! in_array( '#' . $tag, $tags, true ) ) {
					$tags[] = '#' . $tag;
				}
			}
			$tags = array_slice( $tags, 0, $count );
		}

		$caption = $tags ? $text . "\n\n" . implode( ' ', $tags ) : $text;

		return DSS_Publisher::with_footer( $caption, $settings['footer'] );
	}

	/**
	 * Is the image title just the camera/export file name (WordPress uses the
	 * file name as the title when nothing else is set)? e.g. "WB_07355_stack copy".
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function title_is_filename( $attachment_id ) {
		$title = trim( (string) get_the_title( $attachment_id ) );
		$file  = (string) get_attached_file( $attachment_id );
		if ( '' === $title || '' === $file ) {
			return false;
		}

		$squash = static function ( $text ) {
			return preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $text ) );
		};
		$name = preg_replace( '/-scaled$/', '', pathinfo( $file, PATHINFO_FILENAME ) );

		if ( $squash( $title ) !== $squash( $name ) ) {
			return false;
		}
		return (bool) preg_match( '/_|\d{4,}|^(img|dsc|dscf|dscn|pxl|p\d)/i', $title );
	}

	/**
	 * Instructions for the model.
	 *
	 * @param array  $settings   Settings.
	 * @param string $title_mode subject|first_line|ignore.
	 * @param int    $count      Hashtag count.
	 * @return string
	 */
	private static function system_prompt( $settings, $title_mode, $count ) {
		$lines   = array();
		$lines[] = sprintf(
			'You write the text for a photographer\'s social media posts ("%s", %s). He photographs abandoned buildings (urban exploration), travel and landscapes. Each post goes with one of his photographs and is used on both Facebook and Instagram. You are given what the website knows about the photograph. You are not shown the photograph and you never describe what it looks like.',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			home_url()
		);
		$lines[] = 'The post is about the PLACE, not the picture. Work out from the details: the name of the location, the town or region, the country, and when the photograph was taken.';
		$lines[] = 'Write the post like this. First line: the location, then the town or region if known, then the country, separated by commas, ending with a full stop; then the month and year (or just the year) if known, ending with a full stop. Example: "Broadmoor Hospital, Crowthorne, England. March 2026." Then a blank line. Then two to four plain sentences of history or background about the place: what it is or was, when it was built or opened, who used it, what happened to it, when it closed, and what state it is in or what is planned for it. For an abandoned place its closure, decay and redevelopment are exactly the history wanted. For a travel or landscape location give the facts a well-informed guide would: what it is, how old, why it matters.';
		$lines[] = 'Where the facts come from: first, the details and the blog post extract supplied (use his own account where there is one). Second, for a specific named place that is well documented, you may add history you are confident is correct. If you are not sure of a date or a fact, leave it out. Never guess. Never invent a name, date, architect, owner or event.';
		$lines[] = 'Style: plain British English, the way a knowledgeable person writes a caption. No description of the photograph (no colours, light, mood, "peeling paint", "empty corridor"). No emoji at all. No exclamation marks, no questions, no calls to action, no hashtags inside the text. Do not use: "step into", "discover", "explore", "nestled", "timeless", "stunning", "breathtaking", "haunting", "echoes", "whispers", "testament", "hidden gem", "frozen in time", "stands as", "once-grand", "bygone". 40 to 90 words in all.';
		$lines[] = 'A film stock or camera name (for example "Kodak T-Max 400 / Nikon F100") is not a location. A website address or watermark is not a location. A generic description ("abandoned church", "waterfall", "mountain road") with no named place is not enough to say where it is.';
		$lines[] = 'The location should be as specific as the details allow: the named building or site if there is one, otherwise the named town, city, village, island, mountain, loch, park or district (for example "Rome, Italy" or "Isle of Skye, Scotland"), and then the history is that of the town or area, chosen to suit what the title says the photograph is of. Do not invent a more specific place than the details give.';
		$lines[] = 'If the details name nothing more specific than a country or a vague region ("UK", "Wales", "Belgium", "France or Belgium", "the Highlands"), do not write a post: reply with "known": false and say in "missing" what you would need (for example "the name of the church and the town it is in").';
		$lines[] = sprintf( 'Write in the language of this locale: %s.', get_bloginfo( 'language' ) );

		if ( '' !== trim( $settings['brand_voice'] ) ) {
			$lines[] = 'House style from the site owner (follow this unless it conflicts with the rules above): ' . trim( $settings['brand_voice'] );
		}

		$lines[] = sprintf(
			'Reply with JSON only, in this shape: {"known": true, "location": "name of the place", "country": "country", "when": "Month Year or Year or empty", "caption": "the whole post text as described", "missing": "", "hashtags": ["tag", "tag"]}. Give exactly %d hashtags about the place and the kind of photography, most relevant first, without the # sign and without spaces.',
			$count
		);

		return implode( "\n", $lines );
	}

	/**
	 * What the site knows about the image.
	 *
	 * @param WP_Post $post       Attachment.
	 * @param string  $title_mode Title mode.
	 * @return string
	 */
	private static function image_details( $post, $title_mode ) {
		$details = array();

		if ( 'ignore' !== $title_mode ) {
			$details[] = 'Image title: ' . trim( $post->post_title );
		}
		$name = preg_replace( '/-scaled$/', '', pathinfo( (string) get_attached_file( $post->ID ), PATHINFO_FILENAME ) );
		if ( '' !== $name && ! preg_match( '/^(watermarked|img|dsc|wb_|wes\d)/i', $name ) ) {
			$details[] = 'File name (often holds the place): ' . str_replace( array( '-', '_' ), ' ', $name );
		}

		$alt = trim( (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ) );
		if ( '' !== $alt ) {
			$details[] = 'Alt text: ' . $alt;
		}
		if ( '' !== trim( $post->post_excerpt ) ) {
			$details[] = 'Caption: ' . wp_strip_all_tags( $post->post_excerpt );
		}
		if ( '' !== trim( $post->post_content ) ) {
			$details[] = 'Description: ' . wp_strip_all_tags( $post->post_content );
		}

		// Envira Gallery: which galleries is this image in, and what does it say there?
		$galleries = get_post_meta( $post->ID, '_eg_has_gallery', true );
		if ( is_array( $galleries ) ) {
			foreach ( array_slice( $galleries, 0, 3 ) as $gallery_id ) {
				$gallery_id = (int) $gallery_id;
				if ( ! $gallery_id || 'publish' !== get_post_status( $gallery_id ) ) {
					continue;
				}
				$details[] = 'In the gallery: ' . wp_strip_all_tags( get_the_title( $gallery_id ) );

				$data = get_post_meta( $gallery_id, '_eg_gallery_data', true );
				if ( is_array( $data ) && ! empty( $data['gallery'][ $post->ID ]['caption'] ) && is_string( $data['gallery'][ $post->ID ]['caption'] ) ) {
					$details[] = 'Gallery caption: ' . wp_strip_all_tags( $data['gallery'][ $post->ID ]['caption'] );
				}
			}
		}

		// The site's own galleries, and the blog post the photograph is part of.
		foreach ( get_posts( array( 'post_type' => 'wbg_gallery', 'post_status' => 'publish', 'posts_per_page' => 60, 'no_found_rows' => true ) ) as $gallery ) {
			if ( 'Home' !== $gallery->post_title && in_array( (int) $post->ID, array_map( 'intval', (array) get_post_meta( $gallery->ID, '_wbg_images', true ) ), true ) ) {
				$details[] = 'In the gallery: ' . wp_strip_all_tags( $gallery->post_title );
			}
		}
		static $stories = null;
		if ( null === $stories ) {
			$stories = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 200, 'no_found_rows' => true ) );
		}
		foreach ( $stories as $story ) {
			if ( ! preg_match( '/\[wb_gallery\b[^\]]*\bids="[^"]*\b' . (int) $post->ID . '\b[^"]*"|wp-image-' . (int) $post->ID . '\b/', $story->post_content ) ) {
				continue;
			}
			$details[] = 'From his blog post: "' . wp_strip_all_tags( $story->post_title ) . '"';
			$words = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( preg_replace( '/<(figure|script|style)\b.*?<\/\1>/is', ' ', $story->post_content ) ) ) ) );
			if ( '' !== $words ) {
				$details[] = 'Extract from that blog post (his own account; use its facts): ' . mb_substr( $words, 0, 3000 );
			}
			$about     = trim( (string) get_post_meta( $story->ID, 'rank_math_description', true ) );
			$about     = '' !== $about ? $about : trim( wp_strip_all_tags( $story->post_excerpt ) );
			if ( '' !== $about ) {
				$details[] = 'What that post is about: ' . $about;
			}
			break;
		}
		$taken = wp_get_attachment_metadata( $post->ID );
		if ( is_array( $taken ) && ! empty( $taken['image_meta']['created_timestamp'] ) ) {
			$details[] = 'The camera recorded this photograph in ' . gmdate( 'F Y', (int) $taken['image_meta']['created_timestamp'] ) . '. If the image title or the blog post gives a year or a date of visit, use that instead: the camera clock is often wrong.';
		}

		if ( empty( $details ) ) {
			$details[] = 'No written details are stored for this image.';
		}

		return "Image details from the website:\n" . implode( "\n", array_unique( $details ) );
	}

	/**
	 * Call OpenAI.
	 *
	 * @param array  $settings  Settings.
	 * @param string $system    System prompt.
	 * @param string $user      User text.
	 * @param string $image_url Public image URL, or '' for text only.
	 * @return array|WP_Error Decoded JSON from the model.
	 */
	private static function request( $settings, $system, $user, $image_url ) {
		$content = $user;
		if ( $image_url ) {
			$content = array(
				array(
					'type' => 'text',
					'text' => $user,
				),
				array(
					'type'      => 'image_url',
					'image_url' => array( 'url' => $image_url ),
				),
			);
		}

		$response = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 60,
				'headers' => array(
					'Authorization' => 'Bearer ' . $settings['openai_key'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'           => $settings['openai_model'],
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
			return new WP_Error( 'dss_ai', sprintf( 'OpenAI: %s', $response->get_error_message() ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$message = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : sprintf( 'HTTP %d', $code );
			return new WP_Error( 'dss_ai', sprintf( 'OpenAI: %s', $message ) );
		}

		$text = isset( $body['choices'][0]['message']['content'] ) ? $body['choices'][0]['message']['content'] : '';
		$json = is_string( $text ) ? json_decode( $text, true ) : null;
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'dss_ai', __( 'OpenAI replied in a format that could not be read. Try again.', 'daily-social-share' ) );
		}

		return $json;
	}
}
