<?php
/**
 * Plugin Name:       WB Connect
 * Description:       Puts the code on GitHub live on this site (theme and plugins, with a backup and an automatic undo if the site breaks), and gives the Claude app a private connector to look at the site.
 * Version:           1.2.0
 * Requires PHP:      7.4
 * Author:            Wesley Brown
 * Text Domain:       wb-connect
 */

defined( 'ABSPATH' ) || exit;

define( 'WBC_VERSION', '1.2.0' );
define( 'WBC_DIR', plugin_dir_path( __FILE__ ) );
if ( ! defined( 'WBC_REPO' ) ) {
	define( 'WBC_REPO', 'webblybrown/wesleybrown-site' );
}

require_once WBC_DIR . 'includes/class-wbc-deploy.php';
require_once WBC_DIR . 'includes/class-wbc-tools.php';
require_once WBC_DIR . 'includes/class-wbc-mcp.php';
require_once WBC_DIR . 'includes/class-wbc-admin.php';

/**
 * A long random secret, made once and kept out of the autoloaded options.
 *
 * @param string $name Option name.
 * @return string
 */
function wbc_secret( $name ) {
	$value = (string) get_option( $name, '' );
	if ( strlen( $value ) < 40 ) {
		$value = bin2hex( random_bytes( 24 ) );
		update_option( $name, $value, false );
	}
	return $value;
}

register_activation_hook(
	__FILE__,
	function () {
		wbc_secret( 'wbc_deploy_secret' );
		wbc_secret( 'wbc_mcp_key' );
	}
);

add_action( 'rest_api_init', array( 'WBC_Deploy', 'routes' ) );
add_action( 'rest_api_init', array( 'WBC_MCP', 'routes' ) );
add_action( 'admin_menu', array( 'WBC_Admin', 'menu' ) );
add_action( 'admin_post_wbc_action', array( 'WBC_Admin', 'handle' ) );
