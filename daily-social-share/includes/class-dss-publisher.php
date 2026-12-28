<?php
/**
 * Sends a post to Facebook and Instagram through Meta's Graph API.
 */

defined( 'ABSPATH' ) || exit;

class DSS_Publisher {

	/**
	 * Page token looked up for this request.
	 *
	 * @var string|null
	 */
	private static $page_token = null;

	/**
	 * Facebook only lets a Page token post to a Page. If the saved token is a
	 * personal (user) token, swap it for the Page's own token.
	 */
	private static function use_page_token() {
		$settings = dss_get_settings();
		if ( null !== self::$page_token || '' === $settings['fb_page_id'] || '' === $settings['meta_token'] ) {
			return;
		}
		$result = self::graph( 'GET', '/' . rawurlencode( $settings['fb_page_id'] ), array( 'fields' => 'access_token' ) );
		if ( ! is_wp_error( $result ) && ! empty( $result['access_token'] ) ) {
			self::$page_token = (string) $result['access_token'];
		}
	}

	/**
	 * Send an approved (or previously failed) row.
	 *
	 * @param object $row Schedule row.
	 * @return true|WP_Error
	 */
	public static function publish_row( $row ) {
		if ( ! $row || ! in_array( $row->status, array( 'approved', 'failed' ), true ) ) {
			return new WP_Error( 'dss_publish', __( 'Only approved posts can be sent.', 'daily-social-share' ) );
		}
		if ( '' === trim( $row->caption ) ) {
			return new WP_Error( 'dss_publish', __( 'This post has no text.', 'daily-social-share' ) );
		}
		if ( ! DSS_Queue::claim( $row->id ) ) {
			return new WP_Error( 'dss_publish', __( 'This post is already being sent.', 'daily-social-share' ) );
		}

		$settings = dss_get_settings();
		$networks = DSS_Queue::row_networks( $row, $settings );
		$errors   = array();
		$update   = array();
		$image    = wp_get_attachment_image_url( (int) $row->attachment_id, 'full' );

		if ( ! $image ) {
			$errors[] = __( 'The image no longer exists.', 'daily-social-share' );
		} elseif ( '' === $settings['meta_token'] ) {
			$errors[] = __( 'No Facebook access token is saved in Settings.', 'daily-social-share' );
		} elseif ( empty( $networks ) ) {
			$errors[] = __( 'Neither Facebook nor Instagram is ticked for this post.', 'daily-social-share' );
		} else {
			self::use_page_token();

			// A retry only sends to the network that did not get it the first time.
			if ( in_array( 'fb', $networks, true ) && '' === $row->fb_post_id ) {
				$fb = self::post_facebook( $settings, $image, $row->caption );
				if ( is_wp_error( $fb ) ) {
					$errors[] = 'Facebook: ' . $fb->get_error_message();
					if ( false !== strpos( $fb->get_error_message(), 'publish_actions' ) ) {
						$errors[] = __( 'What that means: the saved token is not allowed to post to the Page. Press "Check connection" in Settings to see which permission is missing.', 'daily-social-share' );
					}
				} else {
					$update['fb_post_id'] = $fb;
				}
			}
			if ( in_array( 'ig', $networks, true ) && '' === $row->ig_post_id ) {
				$ig = self::post_instagram( $settings, self::instagram_image( (int) $row->attachment_id, $settings, $image ), $row->caption );
				if ( is_wp_error( $ig ) ) {
					$errors[] = 'Instagram: ' . $ig->get_error_message();
				} else {
					$update['ig_post_id'] = $ig;
				}
			}
		}

		if ( empty( $errors ) ) {
			$update['status']        = 'posted';
			$update['error_message'] = '';
			$update['posted_at']     = current_time( 'mysql', true );
			DSS_Queue::update( $row->id, $update );
			return true;
		}

		$message                 = implode( ' | ', $errors );
		$update['status']        = 'failed';
		$update['error_message'] = $message;
		DSS_Queue::update( $row->id, $update );

		return new WP_Error( 'dss_publish', $message );
	}

	/**
	 * Add the "every post" text (website, social links) to a post. It goes
	 * after the post text and above the hashtags. Used when a post is written,
	 * so the links are part of the text the user sees and approves.
	 *
	 * @param string $caption Post text, possibly ending in a line of hashtags.
	 * @param string $footer  Text to add.
	 * @return string
	 */
	public static function with_footer( $caption, $footer ) {
		$caption = trim( str_replace( "\r\n", "\n", (string) $caption ) );
		$footer  = trim( str_replace( "\r\n", "\n", (string) $footer ) );
		if ( '' === $footer ) {
			return $caption;
		}

		$blocks = preg_split( "/\n\s*\n/", $caption );
		$last   = trim( (string) end( $blocks ) );

		if ( count( $blocks ) > 1 && preg_match( '/^(#[^\s#]+\s*)+$/u', $last ) ) {
			array_pop( $blocks );
			return implode( "\n\n", $blocks ) . "\n\n" . $footer . "\n\n" . $last;
		}
		return $caption . "\n\n" . $footer;
	}

	/**
	 * Photo post on the Facebook Page.
	 *
	 * @param array  $settings Settings.
	 * @param string $image    Public image URL.
	 * @param string $caption  Post text.
	 * @return string|WP_Error Post ID.
	 */
	private static function post_facebook( $settings, $image, $caption ) {
		if ( '' === $settings['fb_page_id'] ) {
			return new WP_Error( 'dss_fb', __( 'No Facebook Page ID is saved in Settings.', 'daily-social-share' ) );
		}

		$result = self::graph(
			'POST',
			'/' . rawurlencode( $settings['fb_page_id'] ) . '/photos',
			array(
				'url'     => $image,
				'caption' => $caption,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! empty( $result['post_id'] ) ) {
			return (string) $result['post_id'];
		}
		if ( ! empty( $result['id'] ) ) {
			return (string) $result['id'];
		}
		return new WP_Error( 'dss_fb', __( 'Facebook did not confirm the post.', 'daily-social-share' ) );
	}

	/**
	 * Photo post on Instagram: create a container, wait for it, publish it.
	 *
	 * @param array  $settings Settings.
	 * @param string $image    Public image URL (must be a JPEG).
	 * @param string $caption  Post text.
	 * @return string|WP_Error Media ID.
	 */
	/**
	 * The image to give Instagram. Instagram only takes shapes between 4:5
	 * upright and 1.91:1 wide; anything else (a 2:3 portrait, a panorama) is
	 * fitted onto a canvas of the nearest allowed shape, either whole with
	 * borders or cropped, and saved beside the uploads. The original is never
	 * changed.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $settings      Settings.
	 * @param string $original      URL of the original.
	 * @return string URL to send.
	 */
	public static function instagram_image( $attachment_id, $settings, $original ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		$file = get_attached_file( $attachment_id );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || ! $file || ! file_exists( $file ) || ! function_exists( 'imagecreatefromjpeg' ) ) {
			return $original;
		}
		$ratio = (int) $meta['width'] / (int) $meta['height'];
		if ( $ratio >= 0.8 && $ratio <= 1.91 ) {
			return $original;
		}
		$fit     = isset( $settings['ig_fit'] ) ? $settings['ig_fit'] : 'border_dark';
		$tall    = $ratio < 0.8;
		$width   = $tall ? 1440 : 1910;
		$height  = $tall ? 1800 : 1000;
		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'dss-instagram';
		$name    = 'ig-' . $attachment_id . '-' . $fit . '-' . substr( md5( $file . filemtime( $file ) ), 0, 8 ) . '.jpg';
		$url     = trailingslashit( $uploads['baseurl'] ) . 'dss-instagram/' . $name;
		if ( file_exists( $dir . '/' . $name ) ) {
			return $url;
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return $original;
		}
		wp_raise_memory_limit( 'image' );
		$source = @imagecreatefromjpeg( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $source ) {
			return $original;
		}
		$sw     = imagesx( $source );
		$sh     = imagesy( $source );
		$canvas = imagecreatetruecolor( $width, $height );
		$shade  = 'border_white' === $fit ? 255 : 17;
		imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, $shade, $shade, $shade ) );

		if ( 'crop' === $fit ) {
			// Fill the canvas; what does not fit is trimmed evenly from both sides.
			$scale = max( $width / $sw, $height / $sh );
			$cw    = (int) round( $width / $scale );
			$ch    = (int) round( $height / $scale );
			imagecopyresampled( $canvas, $source, 0, 0, (int) ( ( $sw - $cw ) / 2 ), (int) ( ( $sh - $ch ) / 2 ), $width, $height, $cw, $ch );
		} else {
			// The whole photograph, centred, with the borders either side.
			$scale = min( $width / $sw, $height / $sh );
			$dw    = (int) round( $sw * $scale );
			$dh    = (int) round( $sh * $scale );
			imagecopyresampled( $canvas, $source, (int) ( ( $width - $dw ) / 2 ), (int) ( ( $height - $dh ) / 2 ), 0, 0, $dw, $dh, $sw, $sh );
		}
		$saved = imagejpeg( $canvas, $dir . '/' . $name, 90 );
		imagedestroy( $source );
		imagedestroy( $canvas );
		return $saved ? $url : $original;
	}

	private static function post_instagram( $settings, $image, $caption ) {
		if ( '' === $settings['ig_user_id'] ) {
			return new WP_Error( 'dss_ig', __( 'No Instagram account ID is saved in Settings (use "Check connection" to find it).', 'daily-social-share' ) );
		}

		$ig        = '/' . rawurlencode( $settings['ig_user_id'] );
		$container = self::graph(
			'POST',
			$ig . '/media',
			array(
				'image_url' => $image,
				'caption'   => $caption,
			)
		);
		if ( is_wp_error( $container ) ) {
			return $container;
		}
		if ( empty( $container['id'] ) ) {
			return new WP_Error( 'dss_ig', __( 'Instagram did not accept the image.', 'daily-social-share' ) );
		}

		// Give Instagram time to fetch and process the image: usually a few
		// seconds, sometimes most of a minute.
		for ( $i = 0; $i < 20; $i++ ) {
			$status = self::graph( 'GET', '/' . rawurlencode( $container['id'] ), array( 'fields' => 'status_code' ) );
			if ( is_wp_error( $status ) || empty( $status['status_code'] ) || 'FINISHED' === $status['status_code'] ) {
				break;
			}
			if ( in_array( $status['status_code'], array( 'ERROR', 'EXPIRED' ), true ) ) {
				return new WP_Error( 'dss_ig', __( 'Instagram could not process the image (it must be a JPEG, under 8 MB, between 4:5 and 1.91:1).', 'daily-social-share' ) );
			}
			sleep( 3 );
		}

		// "Not ready" only means it is still processing: wait and ask again.
		for ( $try = 0; $try < 5; $try++ ) {
			$published = self::graph( 'POST', $ig . '/media_publish', array( 'creation_id' => $container['id'] ) );
			if ( ! is_wp_error( $published ) || false === stripos( $published->get_error_message(), 'not ready' ) ) {
				break;
			}
			sleep( 6 );
		}
		if ( is_wp_error( $published ) ) {
			return $published;
		}
		if ( empty( $published['id'] ) ) {
			return new WP_Error( 'dss_ig', __( 'Instagram did not confirm the post.', 'daily-social-share' ) );
		}
		return (string) $published['id'];
	}

	/**
	 * When the saved token runs out. Tokens copied from the Graph API Explorer
	 * last an hour or two, which is why manual posts work and scheduled ones
	 * later fail.
	 *
	 * @return array|WP_Error [ 'expires_at' => int (0 = never), 'valid' => bool ]
	 */
	public static function token_info() {
		$settings = dss_get_settings();
		if ( '' === $settings['meta_token'] ) {
			return new WP_Error( 'dss_token', __( 'No token saved.', 'daily-social-share' ) );
		}

		$inspector = ( '' !== $settings['fb_app_id'] && '' !== $settings['fb_app_secret'] ) ? $settings['fb_app_id'] . '|' . $settings['fb_app_secret'] : $settings['meta_token'];
		$response  = wp_remote_get(
			add_query_arg(
				array(
					'input_token'  => rawurlencode( $settings['meta_token'] ),
					'access_token' => rawurlencode( $inspector ),
				),
				'https://graph.facebook.com/' . $settings['graph_version'] . '/debug_token'
			),
			array( 'timeout' => 30 )
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['data'] ) ) {
			$message = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'Facebook would not describe the token.', 'daily-social-share' );
			return new WP_Error( 'dss_token', (string) $message );
		}

		$info = array(
			'expires_at' => isset( $body['data']['expires_at'] ) ? (int) $body['data']['expires_at'] : 0,
			'valid'      => ! empty( $body['data']['is_valid'] ),
			'checked'    => time(),
		);
		update_option( 'dss_token_info', $info, false );
		return $info;
	}

	/**
	 * Swap the saved short-lived token for the Page's permanent token.
	 *
	 * @return true|WP_Error
	 */
	public static function make_permanent() {
		$settings = dss_get_settings();
		foreach ( array( 'fb_app_id', 'fb_app_secret', 'meta_token', 'fb_page_id' ) as $needed ) {
			if ( '' === $settings[ $needed ] ) {
				return new WP_Error( 'dss_token', __( 'Save the App ID, App secret, Page ID and a fresh token from the Graph API Explorer first.', 'daily-social-share' ) );
			}
		}
		$base = 'https://graph.facebook.com/' . $settings['graph_version'];

		// 1. Short-lived personal token -> long-lived personal token.
		$response = wp_remote_get(
			add_query_arg(
				array(
					'grant_type'        => 'fb_exchange_token',
					'client_id'         => rawurlencode( $settings['fb_app_id'] ),
					'client_secret'     => rawurlencode( $settings['fb_app_secret'] ),
					'fb_exchange_token' => rawurlencode( $settings['meta_token'] ),
				),
				$base . '/oauth/access_token'
			),
			array( 'timeout' => 30 )
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['access_token'] ) ) {
			$message = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'Facebook did not return a long-lived token.', 'daily-social-share' );
			return new WP_Error( 'dss_token', $message . ' ' . __( '(If the saved token has already expired, paste a fresh one from the Graph API Explorer, save, and press this button straight away.)', 'daily-social-share' ) );
		}
		$long_lived = (string) $body['access_token'];

		// 2. Long-lived personal token -> the Page's own token, which does not expire.
		$response = wp_remote_get(
			add_query_arg(
				array(
					'fields'       => 'access_token',
					'access_token' => rawurlencode( $long_lived ),
				),
				$base . '/' . rawurlencode( $settings['fb_page_id'] )
			),
			array( 'timeout' => 30 )
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['access_token'] ) ) {
			$message = is_array( $body ) && isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'Facebook did not return the Page token.', 'daily-social-share' );
			return new WP_Error( 'dss_token', (string) $message );
		}

		$settings['meta_token'] = (string) $body['access_token'];
		update_option( 'dss_settings', $settings, false );
		self::$page_token = null;
		return true;
	}

	/**
	 * Check the saved Page ID + token, and look up the linked Instagram account.
	 *
	 * @return array|WP_Error
	 */
	public static function check_connection() {
		$settings = dss_get_settings();
		if ( '' === $settings['fb_page_id'] || '' === $settings['meta_token'] ) {
			return new WP_Error( 'dss_check', __( 'Save a Facebook Page ID and access token first.', 'daily-social-share' ) );
		}

		// Which permissions does the saved token have? (Only answers for a personal token.)
		$missing = array();
		$granted = self::graph( 'GET', '/me/permissions', array() );
		if ( ! is_wp_error( $granted ) && isset( $granted['data'] ) && is_array( $granted['data'] ) ) {
			$have = array();
			foreach ( $granted['data'] as $item ) {
				if ( isset( $item['permission'], $item['status'] ) && 'granted' === $item['status'] ) {
					$have[] = $item['permission'];
				}
			}
			$missing = array_values( array_diff( array( 'pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish' ), $have ) );
		}

		$result = self::graph(
			'GET',
			'/' . rawurlencode( $settings['fb_page_id'] ),
			array( 'fields' => 'name,instagram_business_account{id,username}' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		self::use_page_token();

		return array(
			'missing'     => $missing,
			'page_token'  => null !== self::$page_token,
			'page'        => isset( $result['name'] ) ? (string) $result['name'] : '',
			'ig_id'       => isset( $result['instagram_business_account']['id'] ) ? (string) $result['instagram_business_account']['id'] : '',
			'ig_username' => isset( $result['instagram_business_account']['username'] ) ? (string) $result['instagram_business_account']['username'] : '',
		);
	}

	/**
	 * Graph API request.
	 *
	 * @param string $method GET|POST.
	 * @param string $path   Path starting with /.
	 * @param array  $args   Parameters.
	 * @return array|WP_Error
	 */
	/**
	 * Ask Instagram what became of a post, and which account posts go to.
	 * Read only; nothing here returns a token.
	 *
	 * @param string $media_id The id Instagram gave when the post was made.
	 * @return array
	 */
	public static function instagram_lookup( $media_id ) {
		$settings = dss_get_settings();
		self::use_page_token();
		$out     = array();
		$account = self::graph( 'GET', '/' . rawurlencode( $settings['ig_user_id'] ), array( 'fields' => 'username,media_count' ) );
		$out['account'] = is_wp_error( $account ) ? 'could not be read: ' . $account->get_error_message() : array( 'username' => isset( $account['username'] ) ? $account['username'] : '', 'posts' => isset( $account['media_count'] ) ? (int) $account['media_count'] : null );
		if ( '' !== (string) $media_id ) {
			$post = self::graph( 'GET', '/' . rawurlencode( $media_id ), array( 'fields' => 'permalink,username,timestamp,media_type,caption' ) );
			$out['post'] = is_wp_error( $post ) ? 'could not be read: ' . $post->get_error_message() : array( 'permalink' => isset( $post['permalink'] ) ? $post['permalink'] : '', 'username' => isset( $post['username'] ) ? $post['username'] : '', 'when' => isset( $post['timestamp'] ) ? $post['timestamp'] : '', 'type' => isset( $post['media_type'] ) ? $post['media_type'] : '', 'starts' => isset( $post['caption'] ) ? mb_substr( $post['caption'], 0, 60 ) : '' );
		}
		$latest = self::graph( 'GET', '/' . rawurlencode( $settings['ig_user_id'] ) . '/media', array( 'fields' => 'permalink,timestamp', 'limit' => '5' ) );
		$out['latest_on_account'] = is_wp_error( $latest ) ? 'could not be read: ' . $latest->get_error_message() : ( isset( $latest['data'] ) ? $latest['data'] : array() );
		return $out;
	}

	private static function graph( $method, $path, array $args ) {
		$settings             = dss_get_settings();
		$args['access_token'] = null !== self::$page_token ? self::$page_token : $settings['meta_token'];
		$url                  = 'https://graph.facebook.com/' . $settings['graph_version'] . $path;

		if ( 'GET' === $method ) {
			$response = wp_remote_get( add_query_arg( array_map( 'rawurlencode', $args ), $url ), array( 'timeout' => 45 ) );
		} else {
			$response = wp_remote_post(
				$url,
				array(
					'timeout' => 45,
					'body'    => $args,
				)
			);
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'dss_graph', sprintf( 'HTTP %d', (int) wp_remote_retrieve_response_code( $response ) ) );
		}
		if ( isset( $body['error'] ) ) {
			$message = isset( $body['error']['error_user_msg'] ) ? $body['error']['error_user_msg'] : ( isset( $body['error']['message'] ) ? $body['error']['message'] : 'Unknown error' );
			return new WP_Error( 'dss_graph', (string) $message );
		}
		return $body;
	}
}
