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
		$title_mode = ( '' === $title || self::title_is_filename( $attachment_id ) ) ? 'ignore' : $settings['title_mode'];
		$count      = max( 0, min( 30, (int) $settings['hashtag_count'] ) );

		$system = self::system_prompt( $settings, $title_mode, $count );
		$user   = self::image_details( $post, $title_mode );

		$image_url = $settings['use_vision'] ? wp_get_attachment_image_url( $attachment_id, 'large' ) : '';

		$result = self::request( $settings, $system, $user, $image_url );
		if ( is_wp_error( $result ) && $image_url ) {
			// The image may not be reachable from outside (e.g. a staging site): retry on the text alone.
			$result = self::request( $settings, $system, $user, '' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$text = isset( $result['caption'] ) && is_string( $result['caption'] ) ? trim( $result['caption'] ) : '';
		if ( '' === $text ) {
			return new WP_Error( 'dss_ai', __( 'OpenAI returned an empty post. Try again.', 'daily-social-share' ) );
		}

		if ( 'first_line' === $title_mode ) {
			$text = $title . "\n\n" . $text;
		}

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
			'You are writing as the photographer behind "%s" (%s), in his own voice, in the first person. He photographs abandoned buildings, travel and landscapes, and he is posting one of his own photographs. Write the post to go with the supplied image. The same text is used on both Facebook and Instagram.',
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			home_url()
		);

		if ( 'subject' === $title_mode ) {
			$lines[] = 'The image title is the subject of the post. Build the post around it and include the title in the text (you may adjust capitalisation so it reads naturally). Do not contradict it or swap it for a different subject.';
		} elseif ( 'first_line' === $title_mode ) {
			$lines[] = 'The image title will be added automatically as the first line of the post. Write the text that follows it, about that title. Do not repeat the title word for word.';
		}

		$lines[] = 'Write it the way a person types a caption on their phone: plain, relaxed British English, one to three short sentences, roughly 15 to 45 words. Say what and where it is, then add one thing a person would actually say about it: what caught his eye, what the place was like, or a plain fact from the details given. Sentence fragments are fine.';
		$lines[] = 'Do not describe the picture back to the reader as a list of what is in it; they can see it. Do not sound like an advert, a travel brochure or a poem.';
		$lines[] = 'Never use these: "step into", "discover", "explore the", "captures", "showcases", "nestled", "timeless", "stunning", "breathtaking", "captivating", "hauntingly", "whispers", "echoes of", "a testament to", "hidden gem", "frozen in time", "stands as", "where ... meets ...", "tells a story". No rhetorical questions, no calls to action ("check out", "link in bio", "what do you think?"), no exclamation marks, and no emoji unless one really fits (never more than one).';
		$lines[] = 'Vary how posts open. Do not start with "A", "An", "The" followed by a description of the scene, and do not start with "Here is" or "This is".';
		$lines[] = 'No hashtags inside the post text.';
		$lines[] = 'Only state facts given in the image details or clearly visible in the image. Never invent names, places, dates, feelings about a visit, prices or offers. If the details give no story, keep it short and factual rather than making one up. A watermark or website address on the photograph is not a place name.';
		$lines[] = sprintf( 'Write in the language of this locale: %s.', get_bloginfo( 'language' ) );

		if ( '' !== trim( $settings['brand_voice'] ) ) {
			$lines[] = 'House style from the site owner (follow this): ' . trim( $settings['brand_voice'] );
		}

		$lines[] = sprintf(
			'Reply with JSON only, in this shape: {"caption": "the post text", "hashtags": ["tag", "tag"]}. Give exactly %d hashtags, most relevant first, without the # sign and without spaces.',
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
			$about     = trim( (string) get_post_meta( $story->ID, 'rank_math_description', true ) );
			$about     = '' !== $about ? $about : trim( wp_strip_all_tags( $story->post_excerpt ) );
			if ( '' !== $about ) {
				$details[] = 'What that post is about: ' . $about;
			}
			break;
		}
		$taken = wp_get_attachment_metadata( $post->ID );
		if ( is_array( $taken ) && ! empty( $taken['image_meta']['created_timestamp'] ) ) {
			$details[] = 'Taken in ' . gmdate( 'F Y', (int) $taken['image_meta']['created_timestamp'] ) . ' (mention when only if it adds something).';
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
