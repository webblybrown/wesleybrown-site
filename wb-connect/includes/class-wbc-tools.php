<?php
/**
 * What the Claude connector can do. Mostly looking; a few careful changes.
 */

defined( 'ABSPATH' ) || exit;

class WBC_Tools {

	public static function all() {
		$none = array( 'type' => 'object', 'properties' => new stdClass() );
		return array(
			array(
				'name'        => 'site_overview',
				'write'       => false,
				'description' => 'Start here. WordPress and PHP versions, the live theme and plugin versions, active plugins, how many posts, pages, photographs and galleries there are, and the last deploy.',
				'input'       => $none,
			),
			array(
				'name'        => 'list_content',
				'write'       => false,
				'description' => 'Posts or pages, newest first: id, title, date, status, address, category, word count, photograph count and SEO title/description.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'type'   => array( 'type' => 'string', 'enum' => array( 'post', 'page', 'product' ) ),
						'status' => array( 'type' => 'string', 'description' => 'publish (default), draft, or any' ),
						'search' => array( 'type' => 'string' ),
						'limit'  => array( 'type' => 'integer', 'description' => 'Up to 100, default 30' ),
						'offset' => array( 'type' => 'integer' ),
					),
				),
			),
			array(
				'name'        => 'get_content',
				'write'       => false,
				'description' => 'One post or page in full: the saved content (blocks and shortcodes as stored), excerpt, categories, tags, featured image and SEO fields.',
				'input'       => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'integer' ) ), 'required' => array( 'id' ) ),
			),
			array(
				'name'        => 'list_galleries',
				'write'       => false,
				'description' => 'Every gallery: id, name, the page it shows on, how many photographs, and its cover.',
				'input'       => $none,
			),
			array(
				'name'        => 'list_media',
				'write'       => false,
				'description' => 'Photographs in the Media Library: id, title, alt text, caption, file name, size, date taken, upload date and address. Filter by search words, by gallery, or to those missing alt text.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'search'      => array( 'type' => 'string' ),
						'gallery'     => array( 'type' => 'integer', 'description' => 'Gallery id from list_galleries' ),
						'missing_alt' => array( 'type' => 'boolean' ),
						'limit'       => array( 'type' => 'integer', 'description' => 'Up to 200, default 50' ),
						'offset'      => array( 'type' => 'integer' ),
					),
				),
			),
			array(
				'name'        => 'get_settings',
				'write'       => false,
				'description' => 'The theme, gallery, print shop and reading settings. Keys, tokens and passwords are never included.',
				'input'       => $none,
			),
			array(
				'name'        => 'shop_status',
				'write'       => false,
				'description' => 'Whether prints can actually be bought: WooCommerce "coming soon" mode, which payment methods are switched on, the delivery zones and rates, and the print prices.',
				'input'       => $none,
			),
			array(
				'name'        => 'social_queue',
				'write'       => false,
				'description' => 'The Daily Social Share schedule: what is queued for which day, whether each is approved, and what was sent recently. Read only: approving and posting stay with Wesley in wp-admin.',
				'input'       => $none,
			),
			array(
				'name'        => 'get_error_log',
				'write'       => false,
				'description' => 'The last lines of the PHP error log, if the server keeps one that can be read. Optionally only lines containing some text.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'contains' => array( 'type' => 'string' ),
						'lines'    => array( 'type' => 'integer', 'description' => 'Up to 300, default 80' ),
					),
				),
			),
			array(
				'name'        => 'deploy_status',
				'write'       => false,
				'description' => 'What is live (versions and commit), the recent deploys with their results, and the backups that can be rolled back to.',
				'input'       => $none,
			),
			array(
				'name'        => 'run_site_check',
				'write'       => false,
				'description' => 'Load the home page and blog as a visitor and report the status, size and any PHP error.',
				'input'       => $none,
			),
			array(
				'name'        => 'deploy_from_github',
				'write'       => true,
				'description' => 'Push to live: fetch the code from the GitHub repository (main, or one full commit id) and install whatever changed. Backs up first, checks the PHP, loads the site afterwards and undoes itself if the site broke. Only when Wesley asks to push or deploy.',
				'input'       => array( 'type' => 'object', 'properties' => array( 'commit' => array( 'type' => 'string', 'description' => 'Full 40-character commit id. Leave out for the newest on main.' ) ) ),
			),
			array(
				'name'        => 'site_action',
				'write'       => true,
				'description' => 'Call any tool of this connector by name, including ones added after your tool list was loaded. tool="help" lists every tool with its inputs. The same rules apply as for the tool itself.',
				'input'       => array( 'type' => 'object', 'properties' => array( 'tool' => array( 'type' => 'string' ), 'input' => array( 'type' => 'object' ) ), 'required' => array( 'tool' ) ),
			),
			array(
				'name'        => 'rollback_deploy',
				'write'       => true,
				'description' => 'Put the theme and plugins back to how they were before a deploy. Uses the newest backup unless a backup id from deploy_status is given. Only when Wesley asks.',
				'input'       => array( 'type' => 'object', 'properties' => array( 'backup' => array( 'type' => 'string' ) ) ),
			),
			array(
				'name'        => 'update_media_text',
				'write'       => true,
				'description' => 'Change a photograph\'s title, alt text or caption. Only the fields given are changed. Ask Wesley first.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'title'   => array( 'type' => 'string' ),
						'alt'     => array( 'type' => 'string' ),
						'caption' => array( 'type' => 'string' ),
					),
					'required'   => array( 'id' ),
				),
			),
			array(
				'name'        => 'update_content',
				'write'       => true,
				'description' => 'Change a post or page: its title, address (slug), text, or whether it is published or a draft. Only the fields given are changed, and WordPress keeps the previous version as a revision. Ask Wesley first.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'      => array( 'type' => 'integer' ),
						'title'   => array( 'type' => 'string' ),
						'slug'    => array( 'type' => 'string' ),
						'content' => array( 'type' => 'string', 'description' => 'The whole new text, as HTML or blocks' ),
						'status'  => array( 'type' => 'string', 'enum' => array( 'publish', 'draft' ) ),
					),
					'required'   => array( 'id' ),
				),
			),
			array(
				'name'        => 'update_seo',
				'write'       => true,
				'description' => 'Change a post or page\'s SEO title, meta description or excerpt (Rank Math fields). Only the fields given are changed. The post\'s own text is not touched. Ask Wesley first.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer' ),
						'seo_title'   => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'keyword'     => array( 'type' => 'string', 'description' => 'Rank Math focus keyword' ),
						'excerpt'     => array( 'type' => 'string' ),
					),
					'required'   => array( 'id' ),
				),
			),
		);
	}

	public static function run( $name, $args ) {
		if ( 'site_action' === $name ) {
			$name = isset( $args['tool'] ) ? (string) $args['tool'] : '';
			$args = isset( $args['input'] ) && is_array( $args['input'] ) ? $args['input'] : array();
			if ( '' === $name || 'help' === $name || 'site_action' === $name ) {
				return array_map(
					function ( $t ) {
						return array( 'name' => $t['name'], 'description' => $t['description'], 'input' => $t['input'] );
					},
					self::all()
				);
			}
		}
		switch ( $name ) {
			case 'deploy_from_github':
				return WBC_Deploy::pull( isset( $args['commit'] ) ? (string) $args['commit'] : '' );
			case 'site_overview':
				return self::overview();
			case 'list_content':
				return self::list_content( $args );
			case 'get_content':
				return self::get_content( isset( $args['id'] ) ? (int) $args['id'] : 0 );
			case 'list_galleries':
				return self::galleries();
			case 'list_media':
				return self::media( $args );
			case 'get_settings':
				return self::settings();
			case 'social_queue':
				return self::social();
			case 'get_error_log':
				return self::error_log( $args );
			case 'deploy_status':
				return array(
					'live'    => WBC_Deploy::versions(),
					'commit'  => substr( (string) get_option( 'wbc_live_commit', '' ), 0, 7 ),
					'recent'  => self::log(),
					'backups' => WBC_Deploy::backups(),
				);
			case 'run_site_check':
				return WBC_Deploy::site_check();
			case 'rollback_deploy':
				return WBC_Deploy::rollback( isset( $args['backup'] ) ? sanitize_file_name( (string) $args['backup'] ) : '' );
			case 'update_media_text':
				return self::update_media( $args );
			case 'update_seo':
				return self::update_seo( $args );
			case 'update_content':
				return self::update_content( $args );
			case 'shop_status':
				return self::shop();
		}
		return array( 'error' => 'Unknown tool.' );
	}

	private static function log() {
		$log = get_option( 'wbc_log', array() );
		$out = array();
		foreach ( is_array( $log ) ? $log : array() as $entry ) {
			$entry['time'] = gmdate( 'Y-m-d H:i', (int) $entry['time'] ) . ' UTC';
			$out[]         = $entry;
		}
		return $out;
	}

	private static function overview() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active  = (array) get_option( 'active_plugins', array() );
		$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( in_array( $file, $active, true ) ) {
				$plugins[] = $data['Name'] . ' ' . $data['Version'];
			}
		}
		$must = array();
		foreach ( (array) get_mu_plugins() as $file => $data ) {
			$must[] = ( $data['Name'] ? $data['Name'] : $file ) . ( $data['Version'] ? ' ' . $data['Version'] : '' );
		}
		$theme  = wp_get_theme();
		$media  = wp_count_posts( 'attachment' );
		$recent = self::log();
		return array(
			'site'            => home_url( '/' ),
			'name'            => get_bloginfo( 'name' ),
			'tagline'         => get_bloginfo( 'description' ),
			'wordpress'       => get_bloginfo( 'version' ),
			'php'             => PHP_VERSION,
			'theme'           => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'live_versions'   => WBC_Deploy::versions(),
			'live_commit'     => substr( (string) get_option( 'wbc_live_commit', '' ), 0, 7 ),
			'last_deploy'     => $recent ? $recent[0] : null,
			'active_plugins'  => $plugins,
			'must_use'        => $must,
			'posts'           => (int) wp_count_posts( 'post' )->publish,
			'draft_posts'     => (int) wp_count_posts( 'post' )->draft,
			'pages'           => (int) wp_count_posts( 'page' )->publish,
			'media_items'     => isset( $media->inherit ) ? (int) $media->inherit : 0,
			'galleries'       => count( self::galleries() ),
			'products'        => post_type_exists( 'product' ) ? (int) wp_count_posts( 'product' )->publish : 0,
			'front_page'      => (int) get_option( 'page_on_front' ),
			'posts_page'      => (int) get_option( 'page_for_posts' ),
			'permalinks'      => (string) get_option( 'permalink_structure' ),
			'search_visible'  => (bool) get_option( 'blog_public' ),
			'timezone'        => wp_timezone_string(),
			'debug_log_is_on' => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
		);
	}

	private static function seo( $id ) {
		return array(
			'seo_title'       => (string) get_post_meta( $id, 'rank_math_title', true ),
			'seo_description' => (string) get_post_meta( $id, 'rank_math_description', true ),
			'focus_keyword'   => (string) get_post_meta( $id, 'rank_math_focus_keyword', true ),
		);
	}

	private static function photo_count( $content ) {
		$n = 0;
		if ( preg_match_all( '/\[wb_gallery\b[^\]]*\bids="([\d,\s]+)"/', $content, $found ) ) {
			foreach ( $found[1] as $list ) {
				$n += count( wp_parse_id_list( $list ) );
			}
		}
		return $n + preg_match_all( '/wp-image-\d+/', $content );
	}

	private static function list_content( $args ) {
		$type   = isset( $args['type'] ) && in_array( $args['type'], array( 'post', 'page', 'product' ), true ) ? $args['type'] : 'post';
		$status = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'publish';
		$query  = new WP_Query(
			array(
				'post_type'      => $type,
				'post_status'    => 'any' === $status ? array( 'publish', 'draft', 'pending', 'future', 'private' ) : $status,
				's'              => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
				'posts_per_page' => max( 1, min( 100, isset( $args['limit'] ) ? (int) $args['limit'] : 30 ) ),
				'offset'         => max( 0, isset( $args['offset'] ) ? (int) $args['offset'] : 0 ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'         => (int) $post->ID,
				'title'      => $post->post_title,
				'date'       => $post->post_date,
				'modified'   => $post->post_modified,
				'status'     => $post->post_status,
				'url'        => get_permalink( $post ),
				'categories' => 'post' === $type ? wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) ) : array(),
				'words'      => str_word_count( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ),
				'photos'     => self::photo_count( $post->post_content ),
				'has_cover'  => has_post_thumbnail( $post ),
			) + self::seo( $post->ID );
		}
		return array( 'total' => (int) $query->found_posts, 'items' => $items );
	}

	private static function get_content( $id ) {
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page', 'product', 'wbg_gallery' ), true ) ) {
			return array( 'error' => 'Nothing with that id.' );
		}
		$content = (string) $post->post_content;
		return array(
			'id'         => (int) $post->ID,
			'type'       => $post->post_type,
			'title'      => $post->post_title,
			'slug'       => $post->post_name,
			'status'     => $post->post_status,
			'date'       => $post->post_date,
			'modified'   => $post->post_modified,
			'url'        => get_permalink( $post ),
			'excerpt'    => $post->post_excerpt,
			'categories' => wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) ),
			'tags'       => wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ),
			'cover'      => (int) get_post_thumbnail_id( $post ),
			'photos'     => self::photo_count( $content ),
			'content'    => strlen( $content ) > 40000 ? substr( $content, 0, 40000 ) . "\n[cut: " . strlen( $content ) . ' characters in all]' : $content,
		) + self::seo( $post->ID );
	}

	private static function gallery_images( $id ) {
		$ids = get_post_meta( $id, '_wbg_images', true );
		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
	}

	private static function galleries() {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'wbg_gallery', 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'menu_order', 'order' => 'ASC' ) ) as $gallery ) {
			$ids  = self::gallery_images( $gallery->ID );
			$page = (int) get_post_meta( $gallery->ID, '_wbg_page_id', true );
			$out[] = array(
				'id'     => (int) $gallery->ID,
				'name'   => $gallery->post_title,
				'photos' => count( $ids ),
				'page'   => $page ? get_permalink( $page ) : (string) get_post_meta( $gallery->ID, '_wbg_page_url', true ),
				'cover'  => $ids ? (int) $ids[0] : 0,
			);
		}
		return $out;
	}

	private static function media( $args ) {
		$limit = max( 1, min( 200, isset( $args['limit'] ) ? (int) $args['limit'] : 50 ) );
		$query = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => $limit,
			'offset'         => max( 0, isset( $args['offset'] ) ? (int) $args['offset'] : 0 ),
			'orderby'        => 'ID',
			'order'          => 'DESC',
			's'              => isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '',
		);
		if ( ! empty( $args['gallery'] ) ) {
			$ids = self::gallery_images( (int) $args['gallery'] );
			if ( ! $ids ) {
				return array( 'total' => 0, 'items' => array() );
			}
			$query['post__in'] = $ids;
			$query['orderby']  = 'post__in';
		}
		if ( ! empty( $args['missing_alt'] ) ) {
			$query['meta_query'] = array( // phpcs:ignore
				'relation' => 'OR',
				array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_wp_attachment_image_alt', 'value' => '' ),
			);
		}
		$found = new WP_Query( $query );
		$items = array();
		foreach ( $found->posts as $photo ) {
			$meta    = wp_get_attachment_metadata( $photo->ID );
			$taken   = is_array( $meta ) && ! empty( $meta['image_meta']['created_timestamp'] ) ? gmdate( 'Y-m-d', (int) $meta['image_meta']['created_timestamp'] ) : '';
			$items[] = array(
				'id'       => (int) $photo->ID,
				'title'    => $photo->post_title,
				'alt'      => (string) get_post_meta( $photo->ID, '_wp_attachment_image_alt', true ),
				'caption'  => $photo->post_excerpt,
				'file'     => is_array( $meta ) && ! empty( $meta['file'] ) ? basename( $meta['file'] ) : '',
				'size'     => is_array( $meta ) && ! empty( $meta['width'] ) ? $meta['width'] . 'x' . $meta['height'] : '',
				'taken'    => $taken,
				'uploaded' => $photo->post_date,
				'camera'   => is_array( $meta ) && ! empty( $meta['image_meta']['camera'] ) ? $meta['image_meta']['camera'] : '',
				'url'      => wp_get_attachment_url( $photo->ID ),
			);
		}
		return array( 'total' => (int) $found->found_posts, 'items' => $items );
	}

	/**
	 * Settings with anything that looks like a credential taken out.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	private static function scrub( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$out = array();
		foreach ( $value as $key => $item ) {
			if ( preg_match( '/key|token|secret|pass|auth|credential/i', (string) $key ) ) {
				$out[ $key ] = ( '' === $item || null === $item ) ? '' : '[set, hidden]';
			} else {
				$out[ $key ] = self::scrub( $item );
			}
		}
		return $out;
	}

	private static function settings() {
		$menus = array();
		foreach ( get_nav_menu_locations() as $place => $menu_id ) {
			$items = $menu_id ? wp_get_nav_menu_items( $menu_id ) : array();
			$menus[ $place ] = array_map(
				function ( $item ) {
					return array( 'title' => $item->title, 'url' => $item->url, 'parent' => (int) $item->menu_item_parent );
				},
				is_array( $items ) ? $items : array()
			);
		}
		return array(
			'theme_and_galleries' => self::scrub( get_option( 'wbg_settings', array() ) ),
			'prints'              => self::scrub( get_option( 'wbt_prints', array() ) ),
			'social_share'        => self::scrub( get_option( 'dss_settings', array() ) ),
			'reading'             => array(
				'front_page'     => (int) get_option( 'page_on_front' ),
				'posts_page'     => (int) get_option( 'page_for_posts' ),
				'posts_per_page' => (int) get_option( 'posts_per_page' ),
			),
			'menus'               => $menus,
		);
	}

	private static function social() {
		if ( ! class_exists( 'DSS_Queue' ) ) {
			return array( 'error' => 'Daily Social Share is not active.' );
		}
		$tidy = function ( $rows ) {
			$out = array();
			foreach ( (array) $rows as $row ) {
				$row = (array) $row;
				$out[] = self::scrub( $row );
			}
			return $out;
		};
		return array(
			'schedule' => $tidy( DSS_Queue::get_schedule() ),
			'recent'   => method_exists( 'DSS_Queue', 'get_recent' ) ? $tidy( DSS_Queue::get_recent( 10 ) ) : array(),
		);
	}

	private static function error_log( $args ) {
		$want  = max( 1, min( 300, isset( $args['lines'] ) ? (int) $args['lines'] : 80 ) );
		$has   = isset( $args['contains'] ) ? (string) $args['contains'] : '';
		$files = array_unique( array_filter( array( WP_CONTENT_DIR . '/debug.log', (string) ini_get( 'error_log' ), ABSPATH . 'error_log', ABSPATH . 'php_errorlog' ) ) );
		foreach ( $files as $file ) {
			if ( ! @is_readable( $file ) || ! is_file( $file ) ) { // phpcs:ignore
				continue;
			}
			$size   = (int) filesize( $file );
			$handle = fopen( $file, 'rb' );
			fseek( $handle, max( 0, $size - 400000 ) );
			$lines = explode( "\n", (string) stream_get_contents( $handle ) );
			fclose( $handle );
			$lines = array_values( array_filter( $lines, function ( $line ) use ( $has ) { return '' !== trim( $line ) && ( '' === $has || false !== stripos( $line, $has ) ); } ) );
			return array( 'file' => basename( $file ), 'size' => $size, 'modified' => gmdate( 'Y-m-d H:i', (int) filemtime( $file ) ) . ' UTC', 'lines' => array_slice( $lines, -$want ) );
		}
		return array( 'lines' => array(), 'note' => 'No readable error log was found. To keep one, add define( \'WP_DEBUG_LOG\', true ); with WP_DEBUG on and WP_DEBUG_DISPLAY off in wp-config.php.' );
	}

	private static function update_media( $args ) {
		$id = isset( $args['id'] ) ? (int) $args['id'] : 0;
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return array( 'error' => 'No photograph has that id.' );
		}
		$post = array( 'ID' => $id );
		if ( isset( $args['title'] ) ) {
			$post['post_title'] = sanitize_text_field( $args['title'] );
		}
		if ( isset( $args['caption'] ) ) {
			$post['post_excerpt'] = sanitize_textarea_field( $args['caption'] );
		}
		if ( count( $post ) > 1 ) {
			wp_update_post( $post );
		}
		if ( isset( $args['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $args['alt'] ) );
		}
		$now = get_post( $id );
		return array( 'ok' => true, 'id' => $id, 'title' => $now->post_title, 'alt' => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ), 'caption' => $now->post_excerpt );
	}

	private static function update_content( $args ) {
		$id   = isset( $args['id'] ) ? (int) $args['id'] : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return array( 'error' => 'No post or page has that id.' );
		}
		$change = array( 'ID' => $id );
		if ( isset( $args['title'] ) ) {
			$change['post_title'] = sanitize_text_field( $args['title'] );
		}
		if ( isset( $args['slug'] ) ) {
			$change['post_name'] = sanitize_title( $args['slug'] );
		}
		if ( isset( $args['content'] ) ) {
			$change['post_content'] = wp_kses_post( (string) $args['content'] );
		}
		if ( isset( $args['status'] ) && in_array( $args['status'], array( 'publish', 'draft' ), true ) ) {
			$change['post_status'] = $args['status'];
		}
		if ( count( $change ) < 2 ) {
			return array( 'error' => 'Nothing to change was given.' );
		}
		$done = wp_update_post( wp_slash( $change ), true );
		if ( is_wp_error( $done ) ) {
			return array( 'error' => $done->get_error_message() );
		}
		$now = get_post( $id );
		return array( 'ok' => true, 'id' => $id, 'title' => $now->post_title, 'status' => $now->post_status, 'url' => get_permalink( $now ) );
	}

	private static function shop() {
		if ( ! function_exists( 'WC' ) ) {
			return array( 'error' => 'WooCommerce is not active.' );
		}
		$methods = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( 'yes' === $gateway->enabled ) {
				$methods[] = $gateway->get_title() ? wp_strip_all_tags( $gateway->get_title() ) : $gateway->id;
			}
		}
		$zones = array();
		foreach ( array_merge( WC_Shipping_Zones::get_zones(), array( array( 'zone_id' => 0 ) ) ) as $row ) {
			$zone  = new WC_Shipping_Zone( (int) $row['zone_id'] );
			$rates = array();
			foreach ( $zone->get_shipping_methods( true ) as $method ) {
				$cost    = isset( $method->cost ) ? $method->cost : ( isset( $method->min_amount ) ? 'free over ' . $method->min_amount : '' );
				$rates[] = trim( $method->get_title() . ' ' . $cost );
			}
			$zones[] = array( 'zone' => $zone->get_zone_name(), 'rates' => $rates );
		}
		return array(
			'coming_soon'      => 'yes' === get_option( 'woocommerce_coming_soon' ),
			'only_store_pages' => 'yes' === get_option( 'woocommerce_store_pages_only' ),
			'note'             => 'While coming soon is on, visitors cannot reach the basket or checkout, so nobody can buy a print.',
			'payment_methods'  => $methods,
			'delivery'         => $zones,
			'prints'           => self::scrub( get_option( 'wbt_prints', array() ) ),
			'currency'         => get_option( 'woocommerce_currency' ),
			'orders_so_far'    => function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( 'processing' ) + (int) wc_orders_count( 'completed' ) : null,
		);
	}

	private static function update_seo( $args ) {
		$id   = isset( $args['id'] ) ? (int) $args['id'] : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page', 'product' ), true ) ) {
			return array( 'error' => 'No post or page has that id.' );
		}
		if ( isset( $args['seo_title'] ) ) {
			update_post_meta( $id, 'rank_math_title', sanitize_text_field( $args['seo_title'] ) );
		}
		if ( isset( $args['description'] ) ) {
			update_post_meta( $id, 'rank_math_description', sanitize_textarea_field( $args['description'] ) );
		}
		if ( isset( $args['keyword'] ) ) {
			update_post_meta( $id, 'rank_math_focus_keyword', sanitize_text_field( $args['keyword'] ) );
		}
		if ( isset( $args['excerpt'] ) ) {
			wp_update_post( array( 'ID' => $id, 'post_excerpt' => sanitize_textarea_field( $args['excerpt'] ) ) );
		}
		return array( 'ok' => true, 'id' => $id, 'excerpt' => get_post( $id )->post_excerpt ) + self::seo( $id );
	}
}
