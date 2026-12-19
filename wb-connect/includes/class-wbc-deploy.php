<?php
/**
 * Receives a bundle of code from GitHub and puts it live.
 *
 * GitHub (an Actions job in the repository) zips the theme and plugins and
 * posts the zip here, signed with a secret only GitHub and this site know.
 * Nothing on this site ever needs a GitHub token.
 */

defined( 'ABSPATH' ) || exit;

class WBC_Deploy {

	const BACKUPS = 5;

	/**
	 * What may be installed, and the files each must contain to be accepted.
	 *
	 * @return array folder in the bundle => array( type, required files )
	 */
	public static function packages() {
		return array(
			'wb-theme'           => array( 'theme', array( 'style.css', 'functions.php', 'index.php' ) ),
			'daily-social-share' => array( 'plugin', array( 'daily-social-share.php' ) ),
			'wb-connect'         => array( 'plugin', array( 'wb-connect.php' ) ),
		);
	}

	public static function routes() {
		register_rest_route(
			'wb-connect/v1',
			'/deploy',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true', // the signature below is the permission
			)
		);
	}

	/**
	 * Where a package lives on this site.
	 *
	 * @param string $name Package folder.
	 * @return string Absolute path, no trailing slash.
	 */
	public static function target( $name ) {
		$packages = self::packages();
		if ( 'theme' === $packages[ $name ][0] ) {
			// The theme may have been uploaded under another folder name.
			$theme = wp_get_theme();
			$slug  = ( 'Wesley Brown' === $theme->get( 'Name' ) ) ? $theme->get_stylesheet() : $name;
			return untrailingslashit( get_theme_root( $slug ) ) . '/' . $slug;
		}
		return untrailingslashit( WP_PLUGIN_DIR ) . '/' . $name;
	}

	public static function backup_root() {
		return untrailingslashit( WP_CONTENT_DIR ) . '/wbc-backups';
	}

	/**
	 * POST /wp-json/wb-connect/v1/deploy
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function receive( $request ) {
		$body   = (string) $request->get_body();
		$time   = (int) $request->get_header( 'x_wbc_time' );
		$given  = strtolower( trim( (string) $request->get_header( 'x_wbc_signature' ) ) );
		$sha    = preg_replace( '/[^0-9a-f]/', '', strtolower( (string) $request->get_header( 'x_wbc_commit' ) ) );
		$secret = wbc_secret( 'wbc_deploy_secret' );

		$expected = hash_hmac( 'sha256', $time . '.' . hash( 'sha256', $body ), $secret );
		if ( '' === $given || ! hash_equals( $expected, $given ) ) {
			usleep( 400000 );
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'Not allowed.' ), 403 );
		}
		// A signed request is good for five minutes and can be used once.
		if ( abs( time() - $time ) > 300 || $time <= (int) get_option( 'wbc_last_time', 0 ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'This request is too old or was already used.' ), 403 );
		}
		update_option( 'wbc_last_time', $time, false );

		if ( get_transient( 'wbc_busy' ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'Another update is still running. Try again in a minute.' ), 409 );
		}
		set_transient( 'wbc_busy', 1, 180 );

		try {
			$result = self::install( $body, substr( $sha, 0, 40 ) );
		} catch ( Throwable $e ) {
			$result = array( 'ok' => false, 'error' => $e->getMessage() );
		}
		delete_transient( 'wbc_busy' );

		$result['commit'] = substr( $sha, 0, 7 );
		self::log( $result );
		return new WP_REST_Response( $result, empty( $result['ok'] ) ? 500 : 200 );
	}

	/**
	 * Fetch the code from the GitHub repository and install it. The
	 * repository is public, so no token is needed.
	 *
	 * @param string $commit A full commit id, or '' for the newest on main.
	 * @return array
	 */
	public static function pull( $commit = '' ) {
		$commit = preg_replace( '/[^0-9a-f]/', '', strtolower( (string) $commit ) );
		if ( '' !== $commit && 40 !== strlen( $commit ) ) {
			return array( 'ok' => false, 'error' => 'Give the full 40-character commit id, or none for the newest.' );
		}
		if ( get_transient( 'wbc_busy' ) ) {
			return array( 'ok' => false, 'error' => 'Another update is still running. Try again in a minute.' );
		}
		set_transient( 'wbc_busy', 1, 180 );
		try {
			$reply = wp_remote_get(
				'https://codeload.github.com/' . WBC_REPO . '/zip/' . ( $commit ? $commit : 'refs/heads/main' ),
				array( 'timeout' => 60, 'headers' => array( 'Cache-Control' => 'no-cache' ) )
			);
			if ( is_wp_error( $reply ) ) {
				throw new RuntimeException( 'Could not reach GitHub: ' . $reply->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $reply );
			if ( 404 === $code ) {
				throw new RuntimeException( 'GitHub has no such code to download. The repository must be public and the commit must exist.' );
			}
			if ( 200 !== $code ) {
				throw new RuntimeException( 'GitHub replied with an error (' . $code . ').' );
			}
			$zip = (string) wp_remote_retrieve_body( $reply );

			// GitHub writes the commit id into the zip as its comment.
			$sha = $commit;
			if ( '' === $sha ) {
				$tmp = wp_tempnam( 'wbc' );
				file_put_contents( $tmp, $zip );
				$peek = new ZipArchive();
				if ( true === $peek->open( $tmp ) ) {
					$sha = preg_replace( '/[^0-9a-f]/', '', strtolower( (string) $peek->getArchiveComment() ) );
					$peek->close();
				}
				@unlink( $tmp ); // phpcs:ignore
			}
			$result = self::install( $zip, substr( $sha, 0, 40 ) );
		} catch ( Throwable $e ) {
			$result = array( 'ok' => false, 'error' => $e->getMessage() );
		}
		delete_transient( 'wbc_busy' );
		$result['commit'] = substr( (string) ( isset( $sha ) ? $sha : $commit ), 0, 7 );
		self::log( $result );
		return $result;
	}

	/**
	 * Unpack, check, back up, swap in, test the site; undo if it broke.
	 *
	 * @param string $zip Zip file contents.
	 * @param string $sha Commit.
	 * @return array
	 */
	public static function install( $zip, $sha ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException( 'This server cannot open zip files (ZipArchive is missing).' );
		}
		$work = untrailingslashit( WP_CONTENT_DIR ) . '/upgrade/wbc-' . bin2hex( random_bytes( 6 ) );
		if ( ! wp_mkdir_p( $work . '/in' ) ) {
			throw new RuntimeException( 'Could not make a working folder in wp-content/upgrade.' );
		}
		$file = $work . '/bundle.zip';
		if ( false === file_put_contents( $file, $zip ) ) {
			self::remove( $work );
			throw new RuntimeException( 'Could not save the bundle.' );
		}

		try {
			$archive = new ZipArchive();
			if ( true !== $archive->open( $file ) ) {
				throw new RuntimeException( 'The bundle is not a readable zip.' );
			}
			for ( $i = 0; $i < $archive->numFiles; $i++ ) {
				$name = (string) $archive->getNameIndex( $i );
				if ( '' === $name || '/' === $name[0] || false !== strpos( $name, '..' ) || false !== strpos( $name, '\\' ) || false !== strpos( $name, ':' ) ) {
					$archive->close();
					throw new RuntimeException( 'The bundle contains an unsafe file name.' );
				}
			}
			$archive->extractTo( $work . '/in' );
			$archive->close();

			// GitHub's own zips put everything inside one top folder.
			$base = $work . '/in';
			$tops = array_values( array_diff( (array) scandir( $base ), array( '.', '..' ) ) );
			if ( 1 === count( $tops ) && is_dir( $base . '/' . $tops[0] ) && ! isset( self::packages()[ $tops[0] ] ) ) {
				$base .= '/' . $tops[0];
			}

			// What is in it, checked before anything on the site is touched.
			$found = array();
			foreach ( self::packages() as $name => $spec ) {
				$dir = $base . '/' . $name;
				if ( ! is_dir( $dir ) ) {
					continue;
				}
				foreach ( $spec[1] as $needed ) {
					if ( ! is_file( $dir . '/' . $needed ) ) {
						throw new RuntimeException( $name . ' is missing ' . $needed . ', so nothing was changed.' );
					}
				}
				$bad = self::lint( $dir );
				if ( '' !== $bad ) {
					throw new RuntimeException( 'Nothing was changed: ' . $bad );
				}
				$found[] = $name;
			}
			if ( ! $found ) {
				throw new RuntimeException( 'The bundle has nothing this site knows how to install.' );
			}

			// Only what actually differs from what is live is replaced.
			$changed = array();
			foreach ( $found as $name ) {
				if ( self::fingerprint( $base . '/' . $name ) !== self::fingerprint( self::target( $name ) ) ) {
					$changed[] = $name;
				}
			}
			if ( ! $changed ) {
				update_option( 'wbc_live_commit', $sha, false );
				return array( 'ok' => true, 'changed' => array(), 'message' => 'Already up to date.', 'versions' => self::versions() );
			}

			$backup = self::backup( $changed, $sha );
			$done   = array();
			foreach ( $changed as $name ) {
				self::swap( $base . '/' . $name, self::target( $name ) );
				$done[] = $name;
			}
			self::refresh();

			$check = self::site_check();
			if ( $check['broken'] ) {
				self::restore( $backup, $done );
				self::refresh();
				return array(
					'ok'      => false,
					'error'   => 'The site broke after the update, so the previous version was put back. ' . $check['detail'],
					'changed' => array(),
					'check'   => $check,
				);
			}

			update_option( 'wbc_live_commit', $sha, false );
			return array(
				'ok'       => true,
				'changed'  => $changed,
				'backup'   => basename( $backup ),
				'check'    => $check,
				'versions' => self::versions(),
				'message'  => 'Updated: ' . implode( ', ', $changed ) . '.',
			);
		} finally {
			self::remove( $work );
		}
	}

	/**
	 * Every PHP file must at least parse. Returns '' or the first problem.
	 *
	 * @param string $dir Folder.
	 * @return string
	 */
	public static function lint( $dir ) {
		foreach ( self::files( $dir ) as $rel ) {
			if ( '.php' !== strtolower( substr( $rel, -4 ) ) ) {
				continue;
			}
			try {
				token_get_all( (string) file_get_contents( $dir . '/' . $rel ), TOKEN_PARSE );
			} catch ( Throwable $e ) {
				return basename( $dir ) . '/' . $rel . ' has a PHP error on line ' . $e->getLine() . ': ' . $e->getMessage();
			}
		}
		return '';
	}

	/**
	 * Relative paths of every file under a folder, sorted.
	 *
	 * @param string $dir Folder.
	 * @return string[]
	 */
	public static function files( $dir ) {
		$out = array();
		if ( ! is_dir( $dir ) ) {
			return $out;
		}
		$walk = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $walk as $item ) {
			if ( $item->isFile() ) {
				$out[] = ltrim( str_replace( '\\', '/', substr( $item->getPathname(), strlen( $dir ) ) ), '/' );
			}
		}
		sort( $out );
		return $out;
	}

	public static function fingerprint( $dir ) {
		$hash = hash_init( 'sha256' );
		foreach ( self::files( $dir ) as $rel ) {
			hash_update( $hash, $rel . "\0" . hash_file( 'sha256', $dir . '/' . $rel ) . "\n" );
		}
		return hash_final( $hash );
	}

	public static function copy( $from, $to ) {
		if ( ! wp_mkdir_p( $to ) ) {
			throw new RuntimeException( 'Could not create ' . basename( $to ) . '.' );
		}
		foreach ( self::files( $from ) as $rel ) {
			wp_mkdir_p( dirname( $to . '/' . $rel ) );
			if ( ! copy( $from . '/' . $rel, $to . '/' . $rel ) ) {
				throw new RuntimeException( 'Could not copy ' . $rel . '.' );
			}
		}
	}

	public static function remove( $dir ) {
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return;
		}
		$walk = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $walk as $item ) {
			$item->isDir() && ! $item->isLink() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() ); // phpcs:ignore
		}
		@rmdir( $dir ); // phpcs:ignore
	}

	/**
	 * Put a new folder where the live one is. The live one is moved aside
	 * first and only deleted once the new one is in place.
	 *
	 * @param string $new    Folder with the new files.
	 * @param string $target Live folder.
	 */
	public static function swap( $new, $target ) {
		$aside = $target . '.wbc-old';
		self::remove( $aside );
		$had = is_dir( $target );
		if ( $had && ! @rename( $target, $aside ) ) { // phpcs:ignore
			throw new RuntimeException( 'Could not move the current ' . basename( $target ) . ' aside (file permissions).' );
		}
		try {
			if ( ! @rename( $new, $target ) ) { // phpcs:ignore
				self::copy( $new, $target );
			}
		} catch ( Throwable $e ) {
			self::remove( $target );
			if ( $had ) {
				@rename( $aside, $target ); // phpcs:ignore
			}
			throw $e;
		}
		self::remove( $aside );
	}

	/**
	 * Copy the live versions somewhere safe before they are replaced.
	 *
	 * @param string[] $names Packages.
	 * @param string   $sha   Commit about to be installed.
	 * @return string Backup folder.
	 */
	public static function backup( $names, $sha ) {
		$root = self::backup_root();
		wp_mkdir_p( $root );
		if ( ! is_file( $root . '/.htaccess' ) ) {
			file_put_contents( $root . '/.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $root . '/index.php', "<?php // Silence.\n" );
		}
		$dir = $root . '/' . gmdate( 'Ymd-His' ) . '-before-' . ( substr( $sha, 0, 7 ) ?: 'update' );
		foreach ( $names as $name ) {
			if ( is_dir( self::target( $name ) ) ) {
				self::copy( self::target( $name ), $dir . '/' . $name );
			}
		}
		file_put_contents( $dir . '/versions.json', wp_json_encode( self::versions() ) );

		$all = self::backups();
		foreach ( array_slice( $all, self::BACKUPS ) as $old ) {
			self::remove( $root . '/' . $old['id'] );
		}
		return $dir;
	}

	/**
	 * Backups, newest first.
	 *
	 * @return array[] id, packages, versions
	 */
	public static function backups() {
		$out  = array();
		$root = self::backup_root();
		foreach ( (array) glob( $root . '/*', GLOB_ONLYDIR ) as $dir ) {
			$versions = json_decode( (string) @file_get_contents( $dir . '/versions.json' ), true ); // phpcs:ignore
			$out[]    = array(
				'id'       => basename( $dir ),
				'packages' => array_values( array_filter( array_keys( self::packages() ), function ( $name ) use ( $dir ) { return is_dir( $dir . '/' . $name ); } ) ),
				'versions' => is_array( $versions ) ? $versions : array(),
			);
		}
		usort( $out, function ( $a, $b ) { return strcmp( $b['id'], $a['id'] ); } );
		return $out;
	}

	/**
	 * Put a backup's packages back.
	 *
	 * @param string        $dir   Backup folder.
	 * @param string[]|null $names Only these packages, or all in the backup.
	 * @return string[] What was put back.
	 */
	public static function restore( $dir, $names = null ) {
		$back = array();
		foreach ( array_keys( self::packages() ) as $name ) {
			if ( ( null !== $names && ! in_array( $name, $names, true ) ) || ! is_dir( $dir . '/' . $name ) ) {
				continue;
			}
			$copy = untrailingslashit( WP_CONTENT_DIR ) . '/upgrade/wbc-restore-' . bin2hex( random_bytes( 4 ) );
			self::copy( $dir . '/' . $name, $copy );
			self::swap( $copy, self::target( $name ) );
			self::remove( $copy );
			$back[] = $name;
		}
		return $back;
	}

	/**
	 * Roll back to a backup by its id (or the newest one).
	 *
	 * @param string $id Backup id.
	 * @return array
	 */
	public static function rollback( $id = '' ) {
		$all = self::backups();
		if ( ! $all ) {
			return array( 'ok' => false, 'error' => 'There is no backup to go back to.' );
		}
		$pick = $all[0];
		foreach ( $all as $one ) {
			if ( $one['id'] === $id ) {
				$pick = $one;
			}
		}
		if ( '' !== $id && $pick['id'] !== $id ) {
			return array( 'ok' => false, 'error' => 'No backup has that id.' );
		}
		try {
			$back = self::restore( self::backup_root() . '/' . $pick['id'] );
		} catch ( Throwable $e ) {
			return array( 'ok' => false, 'error' => $e->getMessage() );
		}
		self::refresh();
		$result = array( 'ok' => true, 'message' => 'Put back ' . implode( ', ', $back ) . ' from ' . $pick['id'] . '.', 'versions' => self::versions(), 'rollback' => true );
		self::log( $result );
		return $result;
	}

	/**
	 * New code is on disk: make PHP and WordPress notice.
	 *
	 * Only the files that were replaced are dropped from PHP's code cache,
	 * not the whole cache at once.
	 */
	public static function refresh() {
		clearstatcache();
		if ( function_exists( 'opcache_invalidate' ) ) {
			foreach ( array_keys( self::packages() ) as $name ) {
				$dir = self::target( $name );
				foreach ( self::files( $dir ) as $rel ) {
					if ( '.php' === strtolower( substr( $rel, -4 ) ) ) {
						@opcache_invalidate( $dir . '/' . $rel, true ); // phpcs:ignore
					}
				}
			}
		}
		wp_clean_themes_cache();
		wp_cache_delete( 'plugins', 'plugins' );
		do_action( 'wbc_code_changed' );
	}

	/**
	 * Load the home page as a visitor would. A server error or a PHP fatal
	 * means the update broke the site. A page that cannot be fetched at all
	 * (the host blocks the site calling itself) is not counted as broken.
	 *
	 * @return array broken, detail, pages
	 */
	public static function site_check() {
		$pages  = array();
		$broken = false;
		$detail = '';
		$urls   = array( home_url( '/' ), home_url( '/blog/' ) );
		foreach ( $urls as $url ) {
			// A page gets three goes a couple of seconds apart: straight after
			// files change, a first request can fail and the next be fine.
			$bad   = '';
			$code  = 0;
			$html  = '';
			$tries = 0;
			$error = null;
			for ( $go = 1; $go <= 3; $go++ ) {
				$tries = $go;
				$reply = wp_remote_get(
					add_query_arg( 'wbc-check', time() . $go, $url ),
					array(
						'timeout'     => 20,
						'redirection' => 3,
						'headers'     => array( 'Cache-Control' => 'no-cache' ),
					)
				);
				if ( is_wp_error( $reply ) ) {
					$error = $reply;
					break;
				}
				$code = (int) wp_remote_retrieve_response_code( $reply );
				$html = (string) wp_remote_retrieve_body( $reply );
				$bad  = '';
				if ( $code >= 500 ) {
					$bad = 'server error ' . $code;
				} elseif ( preg_match( '/(Fatal error|Parse error)<\/b>:|There has been a critical error on this website/i', $html ) ) {
					$bad = 'a PHP error on the page';
				} elseif ( 200 === $code && false === stripos( $html, '</html>' ) ) {
					$bad = 'the page was cut off';
				}
				if ( '' === $bad ) {
					break;
				}
				sleep( 2 );
			}
			if ( $error ) {
				$pages[] = array( 'url' => $url, 'result' => 'could not be checked: ' . $error->get_error_message() );
				continue;
			}
			$page = array( 'url' => $url, 'status' => $code, 'bytes' => strlen( $html ), 'tries' => $tries, 'result' => $bad ? $bad : 'fine' );
			if ( $bad ) {
				// What the page actually said, to help find the cause.
				$page['said'] = substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '/<(script|style)\b.*?<\/\1>/is', '', $html ) ) ) ), 0, 400 );
			}
			$pages[] = $page;
			if ( $bad && ! $broken ) {
				$broken = true;
				$detail = $url . ': ' . $bad . '.';
			}
		}
		return array( 'broken' => $broken, 'detail' => $detail, 'pages' => $pages );
	}

	/**
	 * Versions of what is live, read from the files.
	 *
	 * @return array
	 */
	public static function versions() {
		$out = array();
		foreach ( self::packages() as $name => $spec ) {
			$file = self::target( $name ) . '/' . ( 'theme' === $spec[0] ? 'style.css' : $spec[1][0] );
			if ( is_file( $file ) ) {
				$data         = get_file_data( $file, array( 'v' => 'Version' ) );
				$out[ $name ] = (string) $data['v'];
			}
		}
		return $out;
	}

	public static function log( $entry ) {
		$log = get_option( 'wbc_log', array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, array( 'time' => time() ) + $entry );
		update_option( 'wbc_log', array_slice( $log, 0, 20 ), false );
	}
}
