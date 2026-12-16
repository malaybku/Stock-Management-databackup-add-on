<?php
defined( 'ABSPATH' ) || exit;

/**
 * Backup & Restore screen, rendered inside the Stock Management Bootstrap
 * shell (same topbar and sidebar as every other plugin page) so the module is
 * reachable from the UI the user actually navigates in.
 */

$settings     = PSM_BK_Settings::all();
$backups      = PSM_BK_Storage::list_backups();
$last         = get_option( 'psm_bk_last', array() );
$next_ts      = (int) get_option( 'psm_bk_next_ts', 0 );
$restore_info = get_option( 'psm_bk_last_restore', array() );
$action_url   = admin_url( 'admin-post.php' );
$nonce        = wp_create_nonce( 'psm_bk' );
$here         = 'psm-backup';

$notices = array(
	'created'         => array( 'success', __( 'Backup created.', 'product-stock-management-backup' ) ),
	'create-failed'   => array( 'danger', __( 'The backup failed. Check that the uploads folder is writable and the PHP zip extension is enabled.', 'product-stock-management-backup' ) ),
	'settings-saved'  => array( 'success', __( 'Settings saved.', 'product-stock-management-backup' ) ),
	'drive-ok'        => array( 'success', __( 'Google Drive connection works.', 'product-stock-management-backup' ) ),
	'drive-failed'    => array( 'danger', __( 'Google Drive connection failed. Check the client ID, client secret and refresh token.', 'product-stock-management-backup' ) ),
	'deleted'         => array( 'success', __( 'Backup deleted.', 'product-stock-management-backup' ) ),
	'delete-failed'   => array( 'danger', __( 'That backup could not be deleted.', 'product-stock-management-backup' ) ),
	'restored'        => array( 'success', (string) ( $restore_info['summary'] ?? __( 'Backup restored.', 'product-stock-management-backup' ) ) ),
	'restore-failed'  => array( 'danger', (string) ( $restore_info['summary'] ?? __( 'The restore failed.', 'product-stock-management-backup' ) ) ),
	'restore-confirm' => array( 'danger', __( 'Type RESTORE in the confirmation box to run the restore.', 'product-stock-management-backup' ) ),
);
$msg = isset( $_GET['psm_bk_msg'] ) ? sanitize_key( wp_unslash( $_GET['psm_bk_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

/** Prints one feedback message in place, next to the control that triggered it. */
$psm_bk_notice = static function ( array $keys ) use ( $msg, $notices ): void {
	if ( '' === $msg || ! in_array( $msg, $keys, true ) || ! isset( $notices[ $msg ] ) ) {
		return;
	}
	printf(
		'<div class="alert alert-%1$s psm-notice psm-noprint mt-2"><i class="bi bi-info-circle"></i> %2$s</div>',
		esc_attr( $notices[ $msg ][0] ),
		esc_html( $notices[ $msg ][1] )
	);
};
// Embed mode: the main plugin's frontend app renders the shell (topbar, sidebar,
// page title); this file then outputs only the main column.
$embed = ! empty( $GLOBALS['psm_bk_embed'] );

$shop  = class_exists( 'PSM_Settings' ) ? (string) PSM_Settings::get( 'shop_name' ) : get_bloginfo( 'name' );
$pages = class_exists( 'PSM_Admin_Menu' ) ? PSM_Admin_Menu::pages() : array();
$icons = array(
	'psm-dashboard'      => 'bi-speedometer2',
	'psm-products'       => 'bi-box-seam',
	'psm-categories'     => 'bi-tags',
	'psm-stock-entry'    => 'bi-box-arrow-in-down',
	'psm-stock-release'  => 'bi-box-arrow-up',
	'psm-bulk'           => 'bi-layers',
	'psm-reports'        => 'bi-graph-up-arrow',
	'psm-labels'         => 'bi-upc-scan',
	'psm-import-export'  => 'bi-arrow-left-right',
	'psm-shop-settings'  => 'bi-gear',
	'psm-email-settings' => 'bi-envelope',
	'psm-users'          => 'bi-people',
	'psm-user-add'       => 'bi-person-plus',
	'psm-reset'          => 'bi-exclamation-triangle',
	'psm-activity-logs'  => 'bi-clock-history',
	'psm-docs'           => 'bi-book',
	'psm-backup'         => 'bi-cloud-arrow-down',
);
?>
<?php if ( ! $embed ) : ?>
<div class="psm-app">
	<nav class="navbar psm-topbar px-3 psm-noprint"><span class="navbar-brand mb-0 h6 text-white text-truncate"><?php echo esc_html( $shop ); ?></span>
		<button class="btn btn-sm btn-outline-light" type="button" data-bs-toggle="collapse" data-bs-target="#psm-nav" aria-controls="psm-nav" aria-expanded="false" aria-label="<?php echo esc_attr__( 'Toggle menu', 'product-stock-management-backup' ); ?>"><i class="bi bi-list fs-5"></i></button></nav>

	<div class="psm-shell"><aside id="psm-nav" class="psm-sidebar collapse psm-noprint">
		<div class="psm-brand"><i class="bi bi-boxes"></i><span><?php echo esc_html( $shop ); ?></span></div>
		<nav class="nav flex-column psm-menu">
			<?php foreach ( $pages as $slug => $page ) : ?>
				<?php if ( ! current_user_can( $page[1] ) ) { continue; } ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="nav-link <?php echo $slug === $here ? 'active' : ''; ?>"><i class="bi <?php echo esc_attr( $icons[ $slug ] ?? 'bi-circle' ); ?>"></i><span><?php echo esc_html( $page[0] ); ?></span></a>
			<?php endforeach; ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $here ) ); ?>" class="nav-link active"><i class="bi <?php echo esc_attr( $icons[ $here ] ); ?>"></i><span><?php esc_html_e( 'Backup & Restore', 'product-stock-management-backup' ); ?></span></a>
		</nav>
	</aside>

	<main class="psm-main">
		<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 psm-noprint">
			<h1 class="h4 mb-0 fw-semibold"><?php esc_html_e( 'Backup & Restore', 'product-stock-management-backup' ); ?></h1>
			<span class="text-muted small"><i class="bi bi-person-circle"></i> <?php echo esc_html( class_exists( 'PSM_Helpers' ) ? PSM_Helpers::user_label( get_current_user_id() ) : '' ); ?></span>
		</div>
<?php endif; ?>
		<p class="text-muted">
			<?php esc_html_e( 'Backs up every Stock Management table, the shop and e-mail settings and the plugin users. Use a backup to roll this site back, or download it and restore it on another site to migrate everything.', 'product-stock-management-backup' ); ?>
		</p>

		<div class="row g-4">
			<div class="col-12 col-lg-7">

				<h2 class="h6"><?php esc_html_e( 'Backups', 'product-stock-management-backup' ); ?></h2>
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

				<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="mb-3">
					<input type="hidden" name="action" value="psm_bk_run">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<button type="submit" class="btn btn-primary"><i class="bi bi-cloud-arrow-down"></i> <?php esc_html_e( 'Backup now', 'product-stock-management-backup' ); ?></button>
				</form>
				<?php $psm_bk_notice( array( 'created', 'create-failed' ) ); ?>

				<div class="table-responsive">
					<table class="table table-sm table-striped align-middle mb-0">
						<thead class="table-light"><tr>
							<th><?php esc_html_e( 'File', 'product-stock-management-backup' ); ?></th>
							<th><?php esc_html_e( 'Created', 'product-stock-management-backup' ); ?></th>
							<th><?php esc_html_e( 'Size', 'product-stock-management-backup' ); ?></th>
							<th class="text-end"></th>
						</tr></thead>
						<tbody>
							<?php if ( ! $backups ) : ?>
								<tr><td colspan="4" class="text-center text-muted py-3"><?php esc_html_e( 'No backups stored on this site yet.', 'product-stock-management-backup' ); ?></td></tr>
							<?php endif; ?>
							<?php foreach ( $backups as $b ) : ?>
								<tr>
									<td><?php echo esc_html( $b['name'] ); ?></td>
									<td><?php echo esc_html( wp_date( 'Y-m-d H:i', $b['created'] ) ); ?></td>
									<td><?php echo esc_html( PSM_BK_Storage::human_size( $b['size'] ) ); ?></td>
									<td class="text-end text-nowrap">
										<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:inline">
											<input type="hidden" name="action" value="psm_bk_download">
											<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
											<input type="hidden" name="backup" value="<?php echo esc_attr( $b['name'] ); ?>">
											<button type="submit" class="btn btn-sm btn-outline-secondary"><?php esc_html_e( 'Download', 'product-stock-management-backup' ); ?></button>
										</form>
										<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:inline"
											onsubmit="return confirm('<?php echo esc_js( __( 'Delete this backup permanently?', 'product-stock-management-backup' ) ); ?>');">
											<input type="hidden" name="action" value="psm_bk_delete_backup">
											<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
											<input type="hidden" name="backup" value="<?php echo esc_attr( $b['name'] ); ?>">
											<button type="submit" class="btn btn-sm btn-link text-danger"><?php esc_html_e( 'Delete', 'product-stock-management-backup' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php $psm_bk_notice( array( 'deleted', 'delete-failed' ) ); ?>

				<h2 class="h6 mt-4"><?php esc_html_e( 'Restore', 'product-stock-management-backup' ); ?></h2>
				<p class="text-danger">
					<strong><?php esc_html_e( 'A restore replaces every Stock Management table and setting on this site with the ones in the backup file. Users in the backup are created or updated by e-mail.', 'product-stock-management-backup' ); ?></strong>
					<?php esc_html_e( 'A safety backup of the current data is saved automatically first.', 'product-stock-management-backup' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( $action_url ); ?>" enctype="multipart/form-data" class="card border-0 shadow-sm"><div class="card-body">
					<input type="hidden" name="action" value="psm_bk_restore">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<div class="mb-3"><input type="file" name="psm_bk_backup" accept=".zip" class="form-control" required></div>
					<div class="mb-3">
						<label class="form-label"><?php esc_html_e( 'Type RESTORE to confirm', 'product-stock-management-backup' ); ?></label>
						<input type="text" name="confirm" class="form-control" style="max-width:180px" required autocomplete="off">
					</div>
					<button type="submit" class="btn btn-danger"><i class="bi bi-arrow-counterclockwise"></i> <?php esc_html_e( 'Restore from backup', 'product-stock-management-backup' ); ?></button>
					<?php $psm_bk_notice( array( 'restored', 'restore-failed', 'restore-confirm' ) ); ?>
				</div></form>
			</div>

			<div class="col-12 col-lg-5">
				<h2 class="h6"><?php esc_html_e( 'Settings', 'product-stock-management-backup' ); ?></h2>
				<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="card border-0 shadow-sm"><div class="card-body">
					<input type="hidden" name="action" value="psm_bk_save_settings">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">

					<div class="form-check form-switch mb-2">
						<input type="checkbox" class="form-check-input" id="psm-bk-daily" name="daily_enabled" value="1" <?php checked( $settings['daily_enabled'], 1 ); ?>>
						<label class="form-check-label" for="psm-bk-daily"><?php esc_html_e( 'Run a backup automatically every day', 'product-stock-management-backup' ); ?></label>
					</div>
					<div class="row g-3 mb-3">
						<div class="col-6">
							<label class="form-label" for="psm-bk-time"><?php esc_html_e( 'Backup time', 'product-stock-management-backup' ); ?></label>
							<input type="time" id="psm-bk-time" name="daily_time" value="<?php echo esc_attr( $settings['daily_time'] ); ?>" class="form-control">
							<div class="form-text"><?php esc_html_e( 'Site timezone.', 'product-stock-management-backup' ); ?></div>
						</div>
						<div class="col-6">
							<label class="form-label" for="psm-bk-keep-local"><?php esc_html_e( 'Keep local backups', 'product-stock-management-backup' ); ?></label>
							<input type="number" id="psm-bk-keep-local" name="keep_local" min="1" max="999" value="<?php echo esc_attr( $settings['keep_local'] ); ?>" class="form-control">
							<div class="form-text"><?php esc_html_e( 'Older local backups are deleted automatically.', 'product-stock-management-backup' ); ?></div>
						</div>
					</div>

					<div class="form-check form-switch mb-2">
						<input type="checkbox" class="form-check-input" id="psm-bk-drive" name="drive_enabled" value="1" <?php checked( $settings['drive_enabled'], 1 ); ?>>
						<label class="form-check-label" for="psm-bk-drive"><?php esc_html_e( 'Also upload every backup to Google Drive', 'product-stock-management-backup' ); ?></label>
					</div>
					<div class="row g-3 mb-3">
						<div class="col-12">
							<label class="form-label" for="psm-bk-client-id"><?php esc_html_e( 'Client ID', 'product-stock-management-backup' ); ?></label>
							<input type="text" id="psm-bk-client-id" name="drive_client_id" value="<?php echo esc_attr( $settings['drive_client_id'] ); ?>" class="form-control" autocomplete="off">
						</div>
						<div class="col-12">
							<label class="form-label" for="psm-bk-client-secret"><?php esc_html_e( 'Client secret', 'product-stock-management-backup' ); ?></label>
							<input type="text" id="psm-bk-client-secret" name="drive_client_secret" value="<?php echo esc_attr( $settings['drive_client_secret'] ); ?>" class="form-control" autocomplete="off">
						</div>
						<div class="col-12">
							<label class="form-label" for="psm-bk-refresh-token"><?php esc_html_e( 'Refresh token', 'product-stock-management-backup' ); ?></label>
							<input type="text" id="psm-bk-refresh-token" name="drive_refresh_token" value="<?php echo esc_attr( $settings['drive_refresh_token'] ); ?>" class="form-control" autocomplete="off">
						</div>
						<div class="col-6">
							<label class="form-label" for="psm-bk-folder-id"><?php esc_html_e( 'Drive folder ID', 'product-stock-management-backup' ); ?></label>
							<input type="text" id="psm-bk-folder-id" name="drive_folder_id" value="<?php echo esc_attr( $settings['drive_folder_id'] ); ?>" class="form-control">
							<div class="form-text"><?php esc_html_e( 'Optional. Leave empty to upload to My Drive.', 'product-stock-management-backup' ); ?></div>
						</div>
						<div class="col-6">
							<label class="form-label" for="psm-bk-drive-keep"><?php esc_html_e( 'Keep Drive backups', 'product-stock-management-backup' ); ?></label>
							<input type="number" id="psm-bk-drive-keep" name="drive_keep" min="1" max="999" value="<?php echo esc_attr( $settings['drive_keep'] ); ?>" class="form-control">
						</div>
					</div>

					<button type="submit" class="btn btn-primary"><?php esc_html_e( 'Save settings', 'product-stock-management-backup' ); ?></button>
					<?php $psm_bk_notice( array( 'settings-saved' ) ); ?>
				</div></form>

				<form method="post" action="<?php echo esc_url( $action_url ); ?>" class="mt-2">
					<input type="hidden" name="action" value="psm_bk_drive_test">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<input type="hidden" name="drive_enabled" value="<?php echo esc_attr( $settings['drive_enabled'] ); ?>">
					<input type="hidden" name="drive_client_id" value="<?php echo esc_attr( $settings['drive_client_id'] ); ?>">
					<input type="hidden" name="drive_client_secret" value="<?php echo esc_attr( $settings['drive_client_secret'] ); ?>">
					<input type="hidden" name="drive_refresh_token" value="<?php echo esc_attr( $settings['drive_refresh_token'] ); ?>">
					<input type="hidden" name="drive_folder_id" value="<?php echo esc_attr( $settings['drive_folder_id'] ); ?>">
					<input type="hidden" name="drive_keep" value="<?php echo esc_attr( $settings['drive_keep'] ); ?>">
					<button type="submit" class="btn btn-outline-secondary"><i class="bi bi-plug"></i> <?php esc_html_e( 'Test Google Drive connection', 'product-stock-management-backup' ); ?></button>
				</form>
				<?php $psm_bk_notice( array( 'drive-ok', 'drive-failed' ) ); ?>

				<h2 class="h6 mt-4"><?php esc_html_e( 'How to migrate to another site', 'product-stock-management-backup' ); ?></h2>
				<ol class="ps-3">
					<li><?php esc_html_e( 'Install both plugins on the other site and open its Backup & Restore page.', 'product-stock-management-backup' ); ?></li>
					<li><?php esc_html_e( 'Download a backup from this site.', 'product-stock-management-backup' ); ?></li>
					<li><?php esc_html_e( 'Upload it on the other site, type RESTORE and confirm.', 'product-stock-management-backup' ); ?></li>
				</ol>
			</div>
		</div>
<?php if ( ! $embed ) : ?>
	</main>
</div>
</div>
<?php endif; ?>
