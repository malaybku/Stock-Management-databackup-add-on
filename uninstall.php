<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The add-on never deletes backups of the main plugin's data on its own:
// remove its settings and schedule, then remove its stored backup files.
wp_clear_scheduled_hook( 'psm_bk_daily_event' );

foreach ( array( 'psm_bk_settings', 'psm_bk_next_ts', 'psm_bk_last', 'psm_bk_last_restore', 'psm_bk_drive_token' ) as $option ) {
	delete_option( $option );
}
delete_transient( 'psm_bk_lock' );

$upload_dir = wp_upload_dir();
$dir        = trailingslashit( $upload_dir['basedir'] ) . 'psm-backups/';
if ( is_dir( $dir ) ) {
	foreach ( (array) glob( $dir . '*' ) as $file ) {
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
}
