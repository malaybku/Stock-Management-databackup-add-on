<?php
defined( 'ABSPATH' ) || exit;

/**
 * Backup & Restore screen: status, manual run, local backup list, restore
 * upload and the daily / Google Drive settings.
 *
 * @var array $settings
 */
$settings   = PSM_BK_Settings::all();
$backups    = PSM_BK_Storage::list_backups();
$last       = get_option( 'psm_bk_last', array() );
$next_ts    = (int) get_option( 'psm_bk_next_ts', 0 );
$restore    = get_option( 'psm_bk_last_restore', array() );
$action_url = admin_url( 'admin-post.php' );
$nonce      = wp_create_nonce( 'psm_bk' );

$notices = array(
	'created'        => array( 'success', __( 'Backup created.', 'product-stock-management-backup' ) ),
	'create-failed'  => array( 'error', __( 'The backup failed. Check that the uploads folder is writable and the PHP zip extension is enabled.', 'product-stock-management-backup' ) ),
	'settings-saved' => array( 'success', __( 'Settings saved.', 'product-stock-management-backup' ) ),
	'drive-ok'       => array( 'success', __( 'Google Drive connection works.', 'product-stock-management-backup' ) ),
	'drive-failed'   => array( 'error', __( 'Google Drive connection failed. Check the client ID, client secret and refresh token.', 'product-stock-management-backup' ) ),
	'deleted'        => array( 'success', __( 'Backup deleted.', 'product-stock-management-backup' ) ),
	'delete-failed'  => array( 'error', __( 'That backup could not be deleted.', 'product-stock-management-backup' ) ),
	'restored'       => array( 'success', (string) ( $restore['summary'] ?? __( 'Backup restored.', 'product-stock-management-backup' ) ) ),
	'restore-failed' => array( 'error', (string) ( $restore['summary'] ?? __( 'The restore failed.', 'product-stock-management-backup' ) ) ),
	'restore-confirm'=> array( 'error', __( 'Type RESTORE in the confirmation box to run the restore.', 'product-stock-management-backup' ) ),
);
$msg = isset( $_GET['psm_bk_msg'] ) ? sanitize_key( wp_unslash( $_GET['psm_bk_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $msg && isset( $notices[ $msg ] ) ) :
	?>
	<div class="notice notice-<?php echo esc_attr( $notices[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $msg ][1] ); ?></p></div>
<?php endif; ?>

<div class="wrap">
	<h1><?php esc_html_e( 'Backup & Restore', 'product-stock-management-backup' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Backs up every Stock Management table, the shop and e-mail settings and the plugin users. Use a backup to roll this site back, or download it and restore it on another site to migrate everything.', 'product-stock-management-backup' ); ?>
	</p>

	<div style="display:flex;gap:24px;flex-wrap:wrap;align-items:flex-start;max-width:960px">

		<div style="flex:1 1 480px;min-width:320px">

			<h2><?php esc_html_e( 'Backups', 'product-stock-management-backup' ); ?></h2>

			<p>
				<?php
				if ( ! empty( $last['ts'] ) ) {
					$state = ! empty( $last['ok'] ) ? __( 'Last backup', 'product-stock-management-backup' ) : __( 'Last backup failed', 'product-stock-management-backup' );
					echo esc_html( $state ) . ': ' . esc_html( wp_date( 'Y-m-d H:i', (int) $last['ts'] ) );
					if ( ! empty( $last['file'] ) ) {
						echo ' &middot; ' . esc_html( $last['file'] );
					}
					if ( ! empty( $last['error'] ) ) {
						echo ' &middot; ' . esc_html( $last['error'] );
					}
					if ( ! empty( $last['drive'] ) ) {
						echo ' &middot; ' . esc_html__( 'Google Drive', 'product-stock-management-backup' ) . ': ' . esc_html( $last['drive'] );
					}
				} else {
					esc_html_e( 'No backup has run yet.', 'product-stock-management-backup' );
				}
				?>
			</p>
			<p>
				<?php
				if ( PSM_BK_Cron::enabled() && $next_ts ) {
					printf(
						/* translators: %s: date and time */
						esc_html__( 'Next automatic backup: %s', 'product-stock-management-backup' ),
						esc_html( wp_date( 'Y-m-d H:i', $next_ts ) )
					);
				} else {
					esc_html_e( 'Automatic daily backups are off.', 'product-stock-management-backup' );
				}
				?>
			</p>

			<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="margin-bottom:16px">
				<input type="hidden" name="action" value="psm_bk_run">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
				<?php submit_button( __( 'Backup now', 'product-stock-management-backup' ), 'primary', 'submit', false ); ?>
			</form>

			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'File', 'product-stock-management-backup' ); ?></th>
					<th><?php esc_html_e( 'Created', 'product-stock-management-backup' ); ?></th>
					<th><?php esc_html_e( 'Size', 'product-stock-management-backup' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
					<?php if ( ! $backups ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'No backups stored on this site yet.', 'product-stock-management-backup' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $backups as $b ) : ?>
						<tr>
							<td><?php echo esc_html( $b['name'] ); ?></td>
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i', $b['created'] ) ); ?></td>
							<td><?php echo esc_html( PSM_BK_Storage::human_size( $b['size'] ) ); ?></td>
							<td style="white-space:nowrap">
								<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:inline">
									<input type="hidden" name="action" value="psm_bk_download">
									<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
									<input type="hidden" name="backup" value="<?php echo esc_attr( $b['name'] ); ?>">
									<button type="submit" class="button-link"><?php esc_html_e( 'Download', 'product-stock-management-backup' ); ?></button>
								</form>
								|
								<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:inline"
									onsubmit="return confirm('<?php echo esc_js( __( 'Delete this backup permanently?', 'product-stock-management-backup' ) ); ?>');">
									<input type="hidden" name="action" value="psm_bk_delete_backup">
									<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
									<input type="hidden" name="backup" value="<?php echo esc_attr( $b['name'] ); ?>">
									<button type="submit" class="button-link" style="color:#b32d2e"><?php esc_html_e( 'Delete', 'product-stock-management-backup' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2 style="margin-top:24px"><?php esc_html_e( 'Restore', 'product-stock-management-backup' ); ?></h2>
			<p style="color:#b32d2e">
				<strong><?php esc_html_e( 'A restore replaces every Stock Management table and setting on this site with the ones in the backup file. Users in the backup are created or updated by e-mail.', 'product-stock-management-backup' ); ?></strong>
				<?php esc_html_e( 'A safety backup of the current data is saved automatically first.', 'product-stock-management-backup' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( $action_url ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="psm_bk_restore">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
				<p><input type="file" name="psm_bk_backup" accept=".zip" required></p>
				<p>
					<label><?php esc_html_e( 'Type RESTORE to confirm', 'product-stock-management-backup' ); ?></label><br>
					<input type="text" name="confirm" required autocomplete="off">
				</p>
				<?php submit_button( __( 'Restore from backup', 'product-stock-management-backup' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>

		<div style="flex:1 1 380px;min-width:300px">
			<h2><?php esc_html_e( 'Settings', 'product-stock-management-backup' ); ?></h2>
			<form method="post" action="<?php echo esc_url( $action_url ); ?>">
				<input type="hidden" name="action" value="psm_bk_save_settings">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Daily backup', 'product-stock-management-backup' ); ?></th>
						<td>
							<label><input type="checkbox" name="daily_enabled" value="1" <?php checked( $settings['daily_enabled'], 1 ); ?>>
							<?php esc_html_e( 'Run automatically every day', 'product-stock-management-backup' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="psm-bk-time"><?php esc_html_e( 'Backup time', 'product-stock-management-backup' ); ?></label></th>
						<td><input type="time" id="psm-bk-time" name="daily_time" value="<?php echo esc_attr( $settings['daily_time'] ); ?>">
							<p class="description"><?php esc_html_e( 'Site timezone.', 'product-stock-management-backup' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="psm-bk-keep-local"><?php esc_html_e( 'Keep local backups', 'product-stock-management-backup' ); ?></label></th>
						<td><input type="number" id="psm-bk-keep-local" name="keep_local" min="1" max="999" value="<?php echo esc_attr( $settings['keep_local'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'Older local backups are deleted automatically.', 'product-stock-management-backup' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Google Drive', 'product-stock-management-backup' ); ?></th>
						<td>
							<label><input type="checkbox" name="drive_enabled" value="1" <?php checked( $settings['drive_enabled'], 1 ); ?>>
							<?php esc_html_e( 'Also upload every backup to Google Drive', 'product-stock-management-backup' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="psm-bk-client-id"><?php esc_html_e( 'Client ID', 'product-stock-management-backup' ); ?></label></th>
						<td><input type="text" id="psm-bk-client-id" name="drive_client_id" value="<?php echo esc_attr( $settings['drive_client_id'] ); ?>" class="regular-text" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="psm-bk-client-secret"><?php esc_html_e( 'Client secret', 'product-stock-management-backup' ); ?></label></th>
						<td><input type="text" id="psm-bk-client-secret" name="drive_client_secret" value="<?php echo esc_attr( $settings['drive_client_secret'] ); ?>" class="regular-text" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="psm-bk-refresh-token"><?php esc_html_e( 'Refresh token', 'product-stock-management-backup' ); ?></label></th>
						<td><input type="text" id="psm-bk-refresh-token" name="drive_refresh_token" value="<?php echo esc_attr( $settings['drive_refresh_token'] ); ?>" class="regular-text" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="psm-bk-folder-id"><?php esc_html_e( 'Drive folder ID', 'product-stock-management-backup' ); ?></label></th>
						<td><input type="text" id="psm-bk-folder-id" name="drive_folder_id" value="<?php echo esc_attr( $settings['drive_folder_id'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Optional. Leave empty to upload to My Drive.', 'product-stock-management-backup' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="psm-bk-drive-keep"><?php esc_html_e( 'Keep Drive backups', 'product-stock-management-backup' ); ?></label></th>
						<td><input type="number" id="psm-bk-drive-keep" name="drive_keep" min="1" max="999" value="<?php echo esc_attr( $settings['drive_keep'] ); ?>" class="small-text"></td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'product-stock-management-backup' ), 'primary', 'submit', false ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="margin-top:8px">
				<input type="hidden" name="action" value="psm_bk_drive_test">
				<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
				<input type="hidden" name="drive_enabled" value="<?php echo esc_attr( $settings['drive_enabled'] ); ?>">
				<input type="hidden" name="drive_client_id" value="<?php echo esc_attr( $settings['drive_client_id'] ); ?>">
				<input type="hidden" name="drive_client_secret" value="<?php echo esc_attr( $settings['drive_client_secret'] ); ?>">
				<input type="hidden" name="drive_refresh_token" value="<?php echo esc_attr( $settings['drive_refresh_token'] ); ?>">
				<input type="hidden" name="drive_folder_id" value="<?php echo esc_attr( $settings['drive_folder_id'] ); ?>">
				<input type="hidden" name="drive_keep" value="<?php echo esc_attr( $settings['drive_keep'] ); ?>">
				<?php submit_button( __( 'Test Google Drive connection', 'product-stock-management-backup' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2 style="margin-top:24px"><?php esc_html_e( 'How to migrate to another site', 'product-stock-management-backup' ); ?></h2>
			<ol style="list-style:disc;padding-left:20px">
				<li><?php esc_html_e( 'Install both plugins on the other site and open its Backup & Restore page.', 'product-stock-management-backup' ); ?></li>
				<li><?php esc_html_e( 'Download a backup from this site.', 'product-stock-management-backup' ); ?></li>
				<li><?php esc_html_e( 'Upload it on the other site, type RESTORE and confirm.', 'product-stock-management-backup' ); ?></li>
			</ol>
		</div>
	</div>
</div>
