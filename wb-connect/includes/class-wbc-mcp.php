<?php
/**
 * The connector for the Claude app (a remote MCP server).
 *
 * Add the address shown under Settings > WB Connect as a custom connector in
 * Claude. The long key in the address is the password: anyone with it can
 * read what the tools below expose, so it is never shown outside wp-admin.
 * Speaks MCP's Streamable HTTP transport with plain JSON replies.
 */

defined( 'ABSPATH' ) || exit;

class WBC_MCP {

	public static function routes() {
		register_rest_route(
			'wb-connect/v1',
			'/mcp/(?P<key>[A-Za-z0-9]{40,80})',
			array(
				'methods'             => array( 'GET', 'POST', 'DELETE' ),
				'callback'            => array( __CLASS__, 'serve' ),
				'permission_callback' => '__return_true', // the key in the address is the permission
			)
		);
	}

	public static function url() {
		return rest_url( 'wb-connect/v1/mcp/' . wbc_secret( 'wbc_mcp_key' ) );
	}

	private static function reply( $body, $code = 200 ) {
		status_header( $code );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		if ( null !== $body ) {
			echo wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		exit;
	}

	public static function serve( $request ) {
		if ( ! hash_equals( wbc_secret( 'wbc_mcp_key' ), (string) $request['key'] ) ) {
			usleep( 400000 );
			self::reply( array( 'error' => 'Not found' ), 404 );
		}
		$method = $request->get_method();
		if ( 'GET' === $method ) {
			header( 'Allow: POST' );
			self::reply( null, 405 ); // no server-initiated stream
		}
		if ( 'DELETE' === $method ) {
			self::reply( null, 200 );
		}

		$req = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $req ) ) {
			self::reply( array( 'jsonrpc' => '2.0', 'id' => null, 'error' => array( 'code' => -32700, 'message' => 'Parse error' ) ), 400 );
		}

		try {
			if ( $req === array_values( $req ) && ! isset( $req['jsonrpc'] ) ) {
				$out = array_values( array_filter( array_map( array( __CLASS__, 'handle' ), $req ) ) );
				$out ? self::reply( $out ) : self::reply( null, 202 );
			}
			$one = self::handle( $req );
			null === $one ? self::reply( null, 202 ) : self::reply( $one );
		} catch ( Throwable $e ) {
			error_log( '[wb-connect] ' . $e ); // phpcs:ignore
			self::reply( array( 'jsonrpc' => '2.0', 'id' => isset( $req['id'] ) ? $req['id'] : null, 'error' => array( 'code' => -32603, 'message' => 'Server error' ) ), 500 );
		}
	}

	private static function handle( $m ) {
		if ( ! is_array( $m ) || ! array_key_exists( 'id', $m ) ) {
			return null; // notifications need no reply
		}
		$id     = $m['id'];
		$method = isset( $m['method'] ) ? (string) $m['method'] : '';
		$ok     = function ( $result ) use ( $id ) {
			return array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => $result );
		};

		switch ( $method ) {
			case 'initialize':
				$asked = isset( $m['params']['protocolVersion'] ) ? (string) $m['params']['protocolVersion'] : '';
				$known = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );
				update_option( 'wbc_mcp_last', time(), false );
				return $ok(
					array(
						'protocolVersion' => in_array( $asked, $known, true ) ? $asked : '2025-06-18',
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
						'serverInfo'      => array( 'name' => 'wesleybrown-site', 'title' => 'Wesley Brown site', 'version' => WBC_VERSION ),
						'instructions'    => "Wesley Brown's photography site (wesleybrown.co.uk, WordPress): urban exploration, travel and photography, with galleries, a blog and A4/A3 prints for sale. "
							. 'Call site_overview first. The code lives in the GitHub repository webblybrown/wesleybrown-site (wb-theme, daily-social-share, wb-connect); pushing to main puts it live, and deploy_status shows what happened. '
							. 'British English. The social sharing plugin only ever posts images Wesley has approved: this connector can read its queue but cannot approve or post. '
							. 'Ask Wesley before using any tool that changes the site.',
					)
				);
			case 'ping':
				return $ok( new stdClass() );
			case 'tools/list':
				return $ok(
					array(
						'tools' => array_map(
							function ( $t ) {
								return array(
									'name'        => $t['name'],
									'title'       => ucfirst( str_replace( '_', ' ', $t['name'] ) ),
									'description' => $t['description'],
									'inputSchema' => $t['input'],
									'annotations' => array( 'readOnlyHint' => ! $t['write'], 'destructiveHint' => false, 'idempotentHint' => ! $t['write'], 'openWorldHint' => false ),
								);
							},
							WBC_Tools::all()
						),
					)
				);
			case 'tools/call':
				$name = isset( $m['params']['name'] ) ? (string) $m['params']['name'] : '';
				$args = isset( $m['params']['arguments'] ) && is_array( $m['params']['arguments'] ) ? $m['params']['arguments'] : array();
				if ( ! in_array( $name, array_column( WBC_Tools::all(), 'name' ), true ) ) {
					return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => array( 'code' => -32602, 'message' => 'Unknown tool: ' . $name ) );
				}
				update_option( 'wbc_mcp_last', time(), false );
				try {
					$out = WBC_Tools::run( $name, $args );
				} catch ( Throwable $e ) {
					error_log( '[wb-connect] ' . $e ); // phpcs:ignore
					$out = array( 'error' => $e->getMessage() );
				}
				return $ok(
					array(
						'content' => array( array( 'type' => 'text', 'text' => wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) ) ),
						'isError' => isset( $out['error'] ),
					)
				);
			case 'resources/list':
				return $ok( array( 'resources' => array() ) );
			case 'prompts/list':
				return $ok( array( 'prompts' => array() ) );
		}
		return array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => array( 'code' => -32601, 'message' => 'Method not found: ' . $method ) );
	}
}
