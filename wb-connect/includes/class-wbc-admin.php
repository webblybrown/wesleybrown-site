<?php
/**
 * Settings > WB Connect: the two secrets, what happened lately, and undo.
 */

defined( 'ABSPATH' ) || exit;

class WBC_Admin {

	public static function menu() {
		add_options_page( 'WB Connect', 'WB Connect', 'manage_options', 'wb-connect', array( __CLASS__, 'page' ) );
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( 'wbc_action' );
		$do   = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$note = '';
		if ( 'new_mcp' === $do ) {
			delete_option( 'wbc_mcp_key' );
			wbc_secret( 'wbc_mcp_key' );
			$note = 'New connector address made. The old one no longer works: remove the connector in Claude and add it again with the new address.';
		} elseif ( 'new_deploy' === $do ) {
			delete_option( 'wbc_deploy_secret' );
			wbc_secret( 'wbc_deploy_secret' );
			$note = 'New deploy secret made. Update the WB_DEPLOY_SECRET secret on GitHub, or pushes will be refused.';
		} elseif ( 'rollback' === $do ) {
			$result = WBC_Deploy::rollback( isset( $_POST['backup'] ) ? sanitize_file_name( wp_unslash( $_POST['backup'] ) ) : '' );
			$note   = ! empty( $result['ok'] ) ? $result['message'] : 'Could not roll back: ' . $result['error'];
		} elseif ( 'check' === $do ) {
			$check = WBC_Deploy::site_check();
			$parts = array();
			foreach ( $check['pages'] as $page ) {
				$parts[] = $page['url'] . ': ' . $page['result'];
			}
			$note = 'Site check. ' . implode( ' | ', $parts );
		}
		set_transient( 'wbc_note_' . get_current_user_id(), $note, 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=wb-connect' ) );
		exit;
	}

	private static function button( $do, $label, $class = 'button', $extra = '', $confirm = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline"<?php echo $confirm ? ' onsubmit="return confirm(\'' . esc_js( $confirm ) . '\')"' : ''; ?>>
			<?php wp_nonce_field( 'wbc_action' ); ?>
			<input type="hidden" name="action" value="wbc_action" />
			<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>" />
			<?php echo $extra; // phpcs:ignore -- built below from escaped values ?>
			<button class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$note     = get_transient( 'wbc_note_' . get_current_user_id() );
		$versions = WBC_Deploy::versions();
		$log      = get_option( 'wbc_log', array() );
		$last     = (int) get_option( 'wbc_mcp_last', 0 );
		delete_transient( 'wbc_note_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1>WB Connect</h1>
			<?php if ( $note ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $note ); ?></p></div>
			<?php endif; ?>

			<h2>What is live</h2>
			<p>
				<?php foreach ( $versions as $name => $version ) : ?>
					<code><?php echo esc_html( $name . ' ' . $version ); ?></code>&nbsp;
				<?php endforeach; ?>
				<?php if ( get_option( 'wbc_live_commit' ) ) : ?>
					from commit <code><?php echo esc_html( substr( (string) get_option( 'wbc_live_commit' ), 0, 7 ) ); ?></code>
				<?php endif; ?>
			</p>
			<?php self::button( 'check', 'Run a site check' ); ?>

			<h2>1. Pushing code live from GitHub</h2>
			<p>Copy this secret into the GitHub repository: <strong>Settings &rsaquo; Secrets and variables &rsaquo; Actions &rsaquo; New repository secret</strong>, named <code>WB_DEPLOY_SECRET</code>. It does not expire. Treat it like a password: do not paste it into a chat.</p>
			<p><input type="text" readonly class="large-text code" value="<?php echo esc_attr( wbc_secret( 'wbc_deploy_secret' ) ); ?>" onclick="this.select()" /></p>
			<?php self::button( 'new_deploy', 'Make a new deploy secret', 'button', '', 'The current secret will stop working. Continue?' ); ?>

			<h2>2. The Claude connector</h2>
			<p>In the Claude app: <strong>Settings &rsaquo; Connectors &rsaquo; Add custom connector</strong>, and paste this address. The long code in it is the password, so do not share it or paste it into a chat.</p>
			<p><input type="text" readonly class="large-text code" value="<?php echo esc_attr( WBC_MCP::url() ); ?>" onclick="this.select()" /></p>
			<p class="description"><?php echo $last ? 'Claude last connected ' . esc_html( human_time_diff( $last ) ) . ' ago.' : 'Claude has not connected yet.'; ?></p>
			<?php self::button( 'new_mcp', 'Make a new connector address', 'button', '', 'The current address will stop working. Continue?' ); ?>

			<h2>Recent deploys</h2>
			<?php if ( ! $log ) : ?>
				<p>Nothing yet.</p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th>When</th><th>Commit</th><th>Result</th></tr></thead>
					<tbody>
					<?php foreach ( $log as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'j M Y, H:i', (int) $entry['time'] ) ); ?></td>
							<td><code><?php echo esc_html( isset( $entry['commit'] ) ? $entry['commit'] : '' ); ?></code></td>
							<td><?php echo esc_html( ! empty( $entry['ok'] ) ? $entry['message'] : 'Failed: ' . ( isset( $entry['error'] ) ? $entry['error'] : '' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2>Backups</h2>
			<p>A copy is kept of whatever each deploy replaced (the last <?php echo (int) WBC_Deploy::BACKUPS; ?>).</p>
			<?php foreach ( WBC_Deploy::backups() as $backup ) : ?>
				<p>
					<code><?php echo esc_html( $backup['id'] ); ?></code>
					<?php
					$had = array();
					foreach ( $backup['packages'] as $name ) {
						$had[] = $name . ( isset( $backup['versions'][ $name ] ) ? ' ' . $backup['versions'][ $name ] : '' );
					}
					echo esc_html( implode( ', ', $had ) );
					self::button( 'rollback', 'Roll back to this', 'button button-small', '<input type="hidden" name="backup" value="' . esc_attr( $backup['id'] ) . '" />', 'Put these versions back on the live site?' );
					?>
				</p>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
