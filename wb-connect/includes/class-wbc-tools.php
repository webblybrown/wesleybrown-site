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
				'name'        => 'search_performance',
				'write'       => false,
				'description' => 'Google Search Console figures that Rank Math has collected: clicks, impressions and average position, grouped by search query or by page, over the last N days. Shows what the site is found for. Empty until Rank Math has been connected to Search Console for a day or two.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'by'       => array( 'type' => 'string', 'enum' => array( 'query', 'page' ) ),
						'days'     => array( 'type' => 'integer', 'description' => 'Default 28, up to 480' ),
						'contains' => array( 'type' => 'string', 'description' => 'Only queries or pages containing this text' ),
						'limit'    => array( 'type' => 'integer', 'description' => 'Up to 200, default 50' ),
					),
				),
			),
			array(
				'name'        => 'not_found_log',
				'write'       => false,
				'description' => 'Addresses visitors and search engines asked for that do not exist (Rank Math\'s 404 monitor), most requested first. Used to decide which old addresses need redirecting. Needs the 404 Monitor module switched on in Rank Math.',
				'input'       => array( 'type' => 'object', 'properties' => array( 'limit' => array( 'type' => 'integer', 'description' => 'Up to 300, default 100' ) ) ),
			),
			array(
				'name'        => 'media_files',
				'write'       => false,
				'description' => 'For one photograph: where WordPress thinks its file is, whether that file and each of its sizes actually exist on the server, and what similarly named files are in the same folder. For working out why a photograph will not rename, regenerate or display.',
				'input'       => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'integer', 'description' => 'Leave out (or 0) to list every photograph whose file is missing' ) ) ),
			),
			array(
				'name'        => 'media_audit',
				'write'       => false,
				'description' => 'A count of what is in the Media Library: how many photographs at each size band, how many are small copies or size variants registered as their own items, and groups that look like the same photograph more than once.',
				'input'       => $none,
			),
			array(
				'name'        => 'media_cleanup',
				'write'       => true,
				'description' => 'Find and remove repeat copies of the same photograph. action="scan" fingerprints photographs for about 20 seconds (call until left is 0). action="report" lists what would be removed and changes nothing. action="delete" permanently deletes a batch of repeat copies that are not used anywhere (needs confirm="delete"); it cannot be undone, so only after Wesley has seen the report and said yes.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'action'  => array( 'type' => 'string', 'enum' => array( 'scan', 'report', 'delete' ) ),
						'limit'   => array( 'type' => 'integer', 'description' => 'delete: how many this call, up to 150 (default 60)' ),
						'confirm' => array( 'type' => 'string' ),
					),
					'required'   => array( 'action' ),
				),
			),
			array(
				'name'        => 'social_write_posts',
				'write'       => true,
				'description' => 'Write the draft text for planned social posts that have none yet (up to 6 a call). Every post stays "needs approval": this cannot approve or send anything. Returns what was written for each day, or why it could not be (for example the place is not known).',
				'input'       => array( 'type' => 'object', 'properties' => array( 'limit' => array( 'type' => 'integer', 'description' => 'Up to 6, default 4' ), 'retry_flagged' => array( 'type' => 'boolean', 'description' => 'Also try again the days flagged as place not known' ) ) ),
			),
			array(
				'name'        => 'social_rewrite',
				'write'       => true,
				'description' => 'Rewrite one planned social post from notes Wesley has given about the photograph (where it is, when, its history), exactly as the Rewrite button does: the post stays "needs approval", and with notes the photograph is also given its real title, alt text and file name. dry_run=true only shows what would be written and changes nothing. Only with notes Wesley supplied; never invent them.',
				'input'       => array(
					'type'       => 'object',
					'properties' => array(
						'date'    => array( 'type' => 'string', 'description' => 'The day of the post, YYYY-MM-DD' ),
						'notes'   => array( 'type' => 'string' ),
						'dry_run' => array( 'type' => 'boolean' ),
					),
					'required'   => array( 'date' ),
				),
			),
			array(
				'name'        => 'background_jobs',
				'write'       => true,
				'description' => 'The site\'s background work: whether WordPress\'s scheduler (WP-Cron) is switched on, which jobs are overdue, and the state of the Action Scheduler queue that Rank Math and WooCommerce use (pending, failed, last run), optionally only jobs whose name contains some text. run=true also runs one batch of the waiting Action Scheduler jobs now.',
				'input'       => array( 'type' => 'object', 'properties' => array( 'contains' => array( 'type' => 'string' ), 'run' => array( 'type' => 'boolean' ) ) ),
			),
			array(
				'name'        => 'social_check_instagram',
				'write'       => false,
				'description' => 'Ask Instagram about a post the plugin sent: its address, which account it went to and when, plus the account the plugin is connected to and its five newest posts. Give the day of the post (YYYY-MM-DD).',
				'input'       => array( 'type' => 'object', 'properties' => array( 'date' => array( 'type' => 'string' ) ) ),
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
			case 'social_check_instagram':
				if ( ! class_exists( 'DSS_Publisher' ) || ! method_exists( 'DSS_Publisher', 'instagram_lookup' ) ) {
					return array( 'error' => 'Daily Social Share cannot do this yet.' );
				}
				$row = isset( $args['date'] ) ? DSS_Queue::get_for_date( sanitize_text_field( $args['date'] ) ) : null;
				return array( 'recorded_id' => $row ? (string) $row->ig_post_id : '' ) + DSS_Publisher::instagram_lookup( $row ? (string) $row->ig_post_id : '' );
			case 'background_jobs':
				return self::background_jobs( $args );
			case 'social_rewrite':
				return self::social_rewrite( $args );
			case 'social_write_posts':
				return self::social_write( $args );
			case 'media_cleanup':
				return self::media_cleanup( $args );
			case 'media_audit':
				return self::media_audit();
			case 'media_files':
				return self::media_files( isset( $args['id'] ) ? (int) $args['id'] : 0 );
			case 'search_performance':
				return self::search( $args );
			case 'not_found_log':
				return self::not_found( $args );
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
				if ( ! empty( $row['attachment_id'] ) ) {
					$row['photo']      = get_the_title( (int) $row['attachment_id'] );
					$row['needs_info'] = (string) get_post_meta( (int) $row['attachment_id'], '_dss_needs_info', true );
				}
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

	/**
	 * A Rank Math table and its columns, or null when it does not exist.
	 *
	 * @param string $name Table name without the prefix.
	 * @return array|null table, columns
	 */
	private static function table( $name ) {
		global $wpdb;
		$table = $wpdb->prefix . $name;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return null;
		}
		return array( $table, (array) $wpdb->get_col( "DESCRIBE `{$table}`", 0 ) ); // phpcs:ignore
	}

	private static function search( $args ) {
		global $wpdb;
		$found = self::table( 'rank_math_analytics_gsc' );
		if ( ! $found ) {
			// Say how far the setup has got, without showing any credentials.
			$modules = (array) get_option( 'rank_math_modules', array() );
			$profile = (array) get_option( 'rank_math_google_analytic_profile', array() );
			$tokens  = get_option( 'rank_math_google_oauth_tokens', array() );
			return array(
				'error'               => 'Rank Math has not started collecting Search Console data yet.',
				'analytics_module_on' => in_array( 'analytics', $modules, true ),
				'google_connected'    => ! empty( $tokens ),
				'property_chosen'     => isset( $profile['profile'] ) ? (string) $profile['profile'] : '',
				'tables'              => (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'rank_math_analytics' ) . '%' ) ),
			);
		}
		list( $table, $columns ) = $found;
		$by = ( isset( $args['by'] ) && 'page' === $args['by'] ) ? 'page' : 'query';
		foreach ( array( $by, 'clicks', 'impressions', 'position', 'created' ) as $needed ) {
			if ( ! in_array( $needed, $columns, true ) ) {
				return array( 'error' => 'The Search Console table is not laid out as expected.', 'columns' => $columns );
			}
		}
		$days  = max( 1, min( 480, isset( $args['days'] ) ? (int) $args['days'] : 28 ) );
		$limit = max( 1, min( 200, isset( $args['limit'] ) ? (int) $args['limit'] : 50 ) );
		$since = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$like  = isset( $args['contains'] ) && '' !== $args['contains'] ? '%' . $wpdb->esc_like( (string) $args['contains'] ) . '%' : '%';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT `{$by}` AS item, SUM(clicks) AS clicks, SUM(impressions) AS impressions, ROUND(AVG(position),1) AS position
				 FROM `{$table}` WHERE created >= %s AND `{$by}` LIKE %s
				 GROUP BY `{$by}` ORDER BY clicks DESC, impressions DESC LIMIT %d",
				$since,
				$like,
				$limit
			),
			ARRAY_A
		);
		$total = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(clicks) AS clicks, SUM(impressions) AS impressions, MIN(created) AS first_day, MAX(created) AS last_day, COUNT(*) AS n FROM `{$table}` WHERE created >= %s", $since ), ARRAY_A );
		// phpcs:enable
		if ( ! $total || ! (int) $total['n'] ) {
			return array( 'rows' => array(), 'note' => 'No Search Console data has been collected yet for this period. Rank Math fetches it in the background after it is connected, which can take a day or two.' );
		}
		return array(
			'period' => 'last ' . $days . ' days',
			'data'   => substr( (string) $total['first_day'], 0, 10 ) . ' to ' . substr( (string) $total['last_day'], 0, 10 ),
			'clicks' => (int) $total['clicks'],
			'impressions' => (int) $total['impressions'],
			'by'     => $by,
			'rows'   => $rows,
		);
	}

	private static function not_found( $args ) {
		global $wpdb;
		$found = self::table( 'rank_math_404_logs' );
		if ( ! $found ) {
			return array( 'error' => 'Rank Math is not keeping a 404 log. Turn on the 404 Monitor module in Rank Math.' );
		}
		list( $table, $columns ) = $found;
		if ( ! in_array( 'uri', $columns, true ) ) {
			return array( 'error' => 'The 404 log is not laid out as expected.', 'columns' => $columns );
		}
		$limit = max( 1, min( 300, isset( $args['limit'] ) ? (int) $args['limit'] : 100 ) );
		$hits  = in_array( 'times_accessed', $columns, true ) ? 'SUM(times_accessed)' : 'COUNT(*)';
		$when  = in_array( 'accessed', $columns, true ) ? 'MAX(accessed)' : "''";
		$from  = in_array( 'referer', $columns, true ) ? 'MAX(referer)' : "''";
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT uri, {$hits} AS hits, {$when} AS last_seen, {$from} AS came_from FROM `{$table}` GROUP BY uri ORDER BY hits DESC LIMIT %d", $limit ), ARRAY_A );
		return array( 'rows' => $rows, 'note' => $rows ? '' : 'The log is empty so far.' );
	}

	/**
	 * Every photograph whose main file is not where WordPress says it is.
	 */
	private static function missing_files() {
		global $wpdb;
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( $uploads['basedir'] );
		$rows    = $wpdb->get_results( "SELECT p.ID, p.post_title, m.meta_value AS file FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'" );
		$out     = array();
		foreach ( $rows as $row ) {
			if ( file_exists( $base . $row->file ) ) {
				continue;
			}
			$dir  = dirname( $base . $row->file );
			$stem = preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', basename( $row->file ) );
			$near = is_dir( $dir ) ? array_map( 'basename', (array) glob( $dir . '/' . $stem . '*' ) ) : array();
			$out[] = array( 'id' => (int) $row->ID, 'title' => $row->post_title, 'file' => $row->file, 'folder_exists' => is_dir( $dir ), 'files_with_that_name' => array_slice( $near, 0, 12 ) );
		}
		return array( 'checked' => count( $rows ), 'missing' => count( $out ), 'items' => array_slice( $out, 0, 150 ) );
	}

	private static function media_cleanup( $args ) {
		if ( ! class_exists( 'WBT_Copies' ) || ! method_exists( 'WBT_Copies', 'removable' ) ) {
			return array( 'error' => 'The theme on the site does not have the copies tool yet.' );
		}
		$action = isset( $args['action'] ) ? (string) $args['action'] : '';
		if ( 'scan' === $action ) {
			return WBT_Copies::scan( 20 );
		}
		if ( ! get_option( 'wbt_copies_scanned' ) ) {
			return array( 'error' => 'Not every photograph has been fingerprinted yet. Run action="scan" until left is 0.' );
		}
		if ( 'delete' === $action ) {
			if ( ! isset( $args['confirm'] ) || 'delete' !== $args['confirm'] ) {
				return array( 'error' => 'Deleting cannot be undone. Pass confirm="delete" once Wesley has agreed.' );
			}
			return WBT_Copies::remove( max( 1, min( 150, isset( $args['limit'] ) ? (int) $args['limit'] : 60 ) ) );
		}
		$sets   = WBT_Copies::sets();
		$plan   = WBT_Copies::removable();
		$repeat = 0;
		$sizes  = array();
		foreach ( $sets as $set ) {
			$repeat += count( $set ) - 1;
			$sizes[ count( $set ) ] = 1 + ( isset( $sizes[ count( $set ) ] ) ? $sizes[ count( $set ) ] : 0 );
		}
		ksort( $sizes );
		$bytes  = 0;
		$scaled = 0;
		foreach ( array_keys( $plan['copies'] ) as $id ) {
			$path = get_attached_file( $id );
			if ( $path && file_exists( $path ) ) {
				$bytes += (int) filesize( $path );
			}
			if ( false !== strpos( (string) $path, '-scaled.' ) ) {
				$scaled++;
			}
		}
		$show = function ( $id ) {
			$meta = wp_get_attachment_metadata( $id );
			return array( 'id' => (int) $id, 'title' => get_the_title( $id ), 'file' => basename( (string) get_attached_file( $id ) ), 'size' => is_array( $meta ) && ! empty( $meta['width'] ) ? $meta['width'] . 'x' . $meta['height'] : '', 'url' => wp_get_attachment_image_url( $id, 'medium' ) );
		};
		$examples = array();
		$step     = max( 1, (int) floor( count( $plan['copies'] ) / 12 ) );
		$n        = 0;
		foreach ( $plan['copies'] as $id => $keep ) {
			if ( 0 === $n++ % $step && count( $examples ) < 12 ) {
				$examples[] = array( 'delete' => $show( $id ), 'keep' => $show( $keep ) );
			}
		}
		return array(
			'photographs'               => (int) wp_count_posts( 'attachment' )->inherit,
			'sets_of_the_same_photo'    => count( $sets ),
			'sets_by_number_of_copies'  => $sizes,
			'repeat_copies'             => $repeat,
			'would_delete'              => count( $plan['copies'] ),
			'of_which_scaled_files'     => $scaled,
			'repeats_kept_because_used' => $plan['kept_in_use'],
			'main_files_mb'             => round( $bytes / 1048576, 1 ),
			'examples'                  => $examples,
		);
	}

	private static function media_audit() {
		global $wpdb;
		$rows  = $wpdb->get_results( "SELECT p.ID, p.post_title, p.post_parent, f.meta_value AS file, m.meta_value AS meta FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = '_wp_attached_file' LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_metadata' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%'" );
		$bands = array( 'under 800' => 0, '800 to 1279' => 0, '1280 to 1599' => 0, '1600 to 2047' => 0, '2048 and over' => 0, 'unknown' => 0 );
		$variant = array();
		$by_stem = array();
		$by_shot = array();
		$in_gallery = array();
		foreach ( get_posts( array( 'post_type' => 'wbg_gallery', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $gallery ) {
			foreach ( (array) get_post_meta( $gallery, '_wbg_images', true ) as $id ) {
				$in_gallery[ (int) $id ] = true;
			}
		}
		$small_unused = 0;
		foreach ( $rows as $row ) {
			$meta = maybe_unserialize( $row->meta );
			$long = is_array( $meta ) && ! empty( $meta['width'] ) ? max( (int) $meta['width'], (int) $meta['height'] ) : 0;
			if ( ! $long ) {
				$bands['unknown']++;
			} elseif ( $long < 800 ) {
				$bands['under 800']++;
			} elseif ( $long < 1280 ) {
				$bands['800 to 1279']++;
			} elseif ( $long < 1600 ) {
				$bands['1280 to 1599']++;
			} elseif ( $long < 2048 ) {
				$bands['1600 to 2047']++;
			} else {
				$bands['2048 and over']++;
			}
			if ( $long && $long < 1600 && ! isset( $in_gallery[ (int) $row->ID ] ) ) {
				$small_unused++;
			}
			$name = basename( (string) $row->file );
			if ( preg_match( '/-\d{2,4}x\d{2,4}(_c)?\.[a-z]+$/i', $name ) ) {
				$variant[] = array( 'id' => (int) $row->ID, 'file' => $name, 'long_edge' => $long );
			}
			// The same photograph uploaded twice usually shares its camera's
			// time stamp and shape, or the start of its file name.
			$taken = is_array( $meta ) && ! empty( $meta['image_meta']['created_timestamp'] ) ? (int) $meta['image_meta']['created_timestamp'] : 0;
			if ( $taken && $long ) {
				$ratio = round( (int) $meta['width'] / max( 1, (int) $meta['height'] ), 2 );
				$by_shot[ $taken . '|' . $ratio . '|' . ( isset( $meta['image_meta']['camera'] ) ? $meta['image_meta']['camera'] : '' ) ][] = array( 'id' => (int) $row->ID, 'title' => $row->post_title, 'file' => $name, 'long_edge' => $long, 'in_gallery' => isset( $in_gallery[ (int) $row->ID ] ) );
			}
		}
		$groups = array_values( array_filter( $by_shot, function ( $set ) { return count( $set ) > 1; } ) );
		$extra  = 0;
		foreach ( $groups as $set ) {
			$extra += count( $set ) - 1;
		}
		return array(
			'photographs'                 => count( $rows ),
			'by_long_edge'                => $bands,
			'small_and_not_in_a_gallery'  => $small_unused,
			'in_a_gallery'                => count( $in_gallery ),
			'size_variant_files_as_items' => array( 'count' => count( $variant ), 'examples' => array_slice( $variant, 0, 15 ) ),
			'same_shot_more_than_once'    => array( 'groups' => count( $groups ), 'extra_copies' => $extra, 'examples' => array_slice( $groups, 0, 12 ) ),
		);
	}

	private static function media_files( $id ) {
		if ( ! $id ) {
			return self::missing_files();
		}
		if ( 'attachment' !== get_post_type( $id ) ) {
			return array( 'error' => 'No media item has that id.' );
		}
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( $uploads['basedir'] );
		$short   = function ( $path ) use ( $base ) {
			return 0 === strpos( (string) $path, $base ) ? substr( $path, strlen( $base ) ) : (string) $path;
		};
		$file  = get_attached_file( $id, true );
		$meta  = wp_get_attachment_metadata( $id, true );
		$meta  = is_array( $meta ) ? $meta : array();
		$dir   = $file ? dirname( $file ) : '';
		$sizes = array();
		foreach ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array() as $name => $size ) {
			$sizes[ $name ] = array( 'file' => $size['file'], 'exists' => $dir && file_exists( $dir . '/' . $size['file'] ) );
		}
		$original = ! empty( $meta['original_image'] ) ? $meta['original_image'] : '';
		// Other files in the folder that start the same way.
		$stem  = $file ? preg_replace( '/(-scaled)?\.[a-z0-9]+$/i', '', basename( $file ) ) : '';
		$near  = array();
		if ( $dir && is_dir( $dir ) && '' !== $stem ) {
			foreach ( (array) glob( $dir . '/' . substr( $stem, 0, 24 ) . '*' ) as $path ) {
				$near[] = basename( $path );
			}
		}
		return array(
			'id'              => $id,
			'title'           => get_the_title( $id ),
			'attached_file'   => (string) get_post_meta( $id, '_wp_attached_file', true ),
			'resolves_to'     => $short( $file ),
			'exists'          => $file && file_exists( $file ),
			'folder_exists'   => $dir && is_dir( $dir ),
			'meta_file'       => isset( $meta['file'] ) ? $meta['file'] : '',
			'original_image'  => $original,
			'original_exists' => $original && $dir && file_exists( $dir . '/' . $original ),
			'sizes'           => $sizes,
			'similar_files'   => array_slice( $near, 0, 40 ),
			'url'             => wp_get_attachment_url( $id ),
			'backup_sizes'    => array_keys( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) ),
		);
	}

	private static function social_rewrite( $args ) {
		if ( ! class_exists( 'DSS_Queue' ) || ! class_exists( 'DSS_AI' ) ) {
			return array( 'error' => 'Daily Social Share is not active.' );
		}
		$date = isset( $args['date'] ) ? sanitize_text_field( $args['date'] ) : '';
		$row  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? DSS_Queue::get_for_date( $date ) : null;
		if ( ! $row || ! DSS_Queue::is_editable( $row ) ) {
			return array( 'error' => 'There is no post on that day that can still be changed.' );
		}
		$photo = (int) $row->attachment_id;
		$notes = isset( $args['notes'] ) ? sanitize_textarea_field( (string) $args['notes'] ) : null;
		$was   = (string) get_post_meta( $photo, '_dss_notes', true );
		if ( null !== $notes ) {
			'' === $notes ? delete_post_meta( $photo, '_dss_notes' ) : update_post_meta( $photo, '_dss_notes', $notes );
		}
		if ( ! empty( $args['dry_run'] ) ) {
			$flag   = (string) get_post_meta( $photo, '_dss_needs_info', true );
			$result = DSS_AI::generate( $photo );
			$reply  = DSS_AI::$last;
			// Put everything back as it was.
			'' === $was ? delete_post_meta( $photo, '_dss_notes' ) : update_post_meta( $photo, '_dss_notes', $was );
			'' === $flag ? delete_post_meta( $photo, '_dss_needs_info' ) : update_post_meta( $photo, '_dss_needs_info', $flag );
			return array( 'dry_run' => true, 'photo' => get_the_title( $photo ), 'would_write' => is_wp_error( $result ) ? 'NOT WRITTEN: ' . $result->get_error_message() : $result, 'would_name_photo' => array_intersect_key( (array) $reply, array( 'image_title' => 1, 'image_alt' => 1, 'file_name' => 1 ) ) );
		}
		$result = DSS_AI::write_for_row( $row );
		if ( is_wp_error( $result ) ) {
			return array( 'error' => $result->get_error_message() );
		}
		$named = ( null !== $notes && '' !== $notes ) ? DSS_AI::apply_image_names( $photo ) : array();
		return array( 'ok' => true, 'date' => $date, 'post' => $result, 'photo_now' => $named );
	}

	private static function social_write( $args ) {
		if ( ! class_exists( 'DSS_Queue' ) || ! class_exists( 'DSS_AI' ) ) {
			return array( 'error' => 'Daily Social Share is not active.' );
		}
		$limit = max( 1, min( 6, isset( $args['limit'] ) ? (int) $args['limit'] : 4 ) );
		$stop  = time() + 45;
		if ( ! empty( $args['retry_flagged'] ) ) {
			// Days flagged "place not known" are tried again.
			foreach ( DSS_Queue::get_schedule() as $row ) {
				if ( '' === (string) $row->caption && 'draft' === $row->status ) {
					delete_post_meta( (int) $row->attachment_id, '_dss_needs_info' );
				}
			}
		}
		$out   = array();
		foreach ( DSS_Queue::needing_caption( $limit ) as $row ) {
			$result = DSS_AI::write_for_row( $row );
			$out[]  = array(
				'date'   => $row->share_date,
				'photo'  => get_the_title( (int) $row->attachment_id ),
				'id'     => (int) $row->attachment_id,
				'result' => is_wp_error( $result ) ? 'NOT WRITTEN: ' . $result->get_error_message() : $result,
			);
			if ( ( is_wp_error( $result ) && 'dss_needs_info' !== $result->get_error_code() ) || time() > $stop ) {
				break;
			}
		}
		return array( 'written' => $out, 'still_waiting' => count( DSS_Queue::needing_caption( 60 ) ) );
	}

	private static function background_jobs( $args ) {
		global $wpdb;
		$has  = isset( $args['contains'] ) ? (string) $args['contains'] : '';
		$ran  = null;
		if ( ! empty( $args['run'] ) && class_exists( 'ActionScheduler_QueueRunner' ) ) {
			$ran = (int) ActionScheduler_QueueRunner::instance()->run( 'WB Connect' );
		}
		$now     = time();
		$overdue = array();
		$coming  = array();
		foreach ( (array) _get_cron_array() as $when => $hooks ) {
			foreach ( (array) $hooks as $hook => $events ) {
				if ( '' !== $has && false === stripos( $hook, $has ) ) {
					continue;
				}
				if ( $when < $now - 120 ) {
					$overdue[] = $hook . ' (' . human_time_diff( $when, $now ) . ' late)';
				} elseif ( count( $coming ) < 25 ) {
					$coming[] = $hook . ' (in ' . human_time_diff( $now, $when ) . ')';
				}
			}
		}
		$out = array(
			'wp_cron_switched_off' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'alternate_wp_cron'    => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'overdue'              => array_slice( $overdue, 0, 40 ),
			'coming_up'            => $coming,
		);
		$table = $wpdb->prefix . 'actionscheduler_actions';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			$like = '%' . $wpdb->esc_like( $has ) . '%';
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out['action_scheduler'] = array(
				'by_status'    => $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS jobs FROM `{$table}` WHERE hook LIKE %s GROUP BY status", $like ), ARRAY_A ),
				'waiting_past_due' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE status = 'pending' AND scheduled_date_gmt < %s AND hook LIKE %s", gmdate( 'Y-m-d H:i:s' ), $like ) ),
				'next_waiting' => $wpdb->get_results( $wpdb->prepare( "SELECT hook, scheduled_date_gmt FROM `{$table}` WHERE status = 'pending' AND hook LIKE %s ORDER BY scheduled_date_gmt ASC LIMIT 12", $like ), ARRAY_A ),
				'last_done'    => $wpdb->get_results( $wpdb->prepare( "SELECT hook, last_attempt_gmt FROM `{$table}` WHERE status = 'complete' AND hook LIKE %s ORDER BY last_attempt_gmt DESC LIMIT 6", $like ), ARRAY_A ),
				'last_failed'  => $wpdb->get_results( $wpdb->prepare( "SELECT hook, last_attempt_gmt FROM `{$table}` WHERE status = 'failed' AND hook LIKE %s ORDER BY last_attempt_gmt DESC LIMIT 6", $like ), ARRAY_A ),
			);
			// phpcs:enable
			if ( null !== $ran ) {
				$out['action_scheduler']['ran_just_now'] = $ran;
			}
		} else {
			$out['action_scheduler'] = 'not installed';
		}
		return $out;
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
