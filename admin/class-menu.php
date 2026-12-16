<?php
defined( 'ABSPATH' ) || exit;

/** Registers the Backup & Restore screen under Stock Management and every form handler. */
class PSM_BK_Menu {

	public function hooks(): void {
		// Priority 20: the main plugin registers the parent menu (psm-dashboard)
		// at priority 10. Registering before it exists makes WordPress compute
		// this page's hook as admin_page_psm-backup instead of
		// stock-management_page_psm-backup: the menu item then renders with a
		// broken URL (wp-admin/psm-backup) and the page 404s. This happens when
		// the add-on is activated before the main plugin.
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		foreach ( array( 'run', 'save_settings', 'drive_test', 'delete_backup', 'restore', 'download' ) as $action ) {
			add_action( 'admin_post_psm_bk_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * The main plugin's screens replace wp-admin with its own sidebar that only
	 * lists its own pages; append a Backup & Restore link so the module stays
	 * reachable (and nobody has to guess a URL).
	 */
	public function assets(): void {
		$slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'psm-backup' === $slug || 0 !== strpos( $slug, 'psm-' ) || ! current_user_can( PSM_BK_CAP ) || ! wp_script_is( 'psm-admin', 'registered' ) ) {
			return;
		}
		$label = __( 'Backup & Restore', 'product-stock-management-backup' );
		$js    = "document.addEventListener('DOMContentLoaded',function(){var m=document.querySelector('#psm-nav .psm-menu');if(!m||m.querySelector('a[href*=\"psm-backup\"]')){return;}var a=document.createElement('a');a.href=" . wp_json_encode( admin_url( 'admin.php?page=psm-backup' ) ) . ";a.className='nav-link';a.innerHTML='<i class=\"bi bi-cloud-arrow-down\"></i><span>" . esc_js( $label ) . "</span>';m.appendChild(a);});";
		wp_add_inline_script( 'psm-admin', $js );
	}

	public function menu(): void {
		add_submenu_page(
			'psm-dashboard',
			__( 'Backup & Restore', 'product-stock-management-backup' ),
			__( 'Backup & Restore', 'product-stock-management-backup' ),
			PSM_BK_CAP,
			'psm-backup',
			array( __CLASS__, 'render' )
		);
	}

	public static function render(): void {
		if ( ! current_user_can( PSM_BK_CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'product-stock-management-backup' ), '', array( 'response' => 403 ) );
		}
		require PSM_BK_PATH . 'admin/backup-page.php';
	}

	private static function back( string $msg ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => 'psm-backup', 'psm_bk_msg' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function guard(): void {
		if ( ! current_user_can( PSM_BK_CAP ) || ! check_admin_referer( 'psm_bk', 'nonce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'product-stock-management-backup' ), '', array( 'response' => 403 ) );
		}
	}

	public static function run(): void {
		self::guard();
		$result = PSM_BK_Backup::create();
		if ( $result['ok'] && class_exists( 'PSM_Audit_Log' ) ) {
			PSM_Audit_Log::log( 'backup_created', 'Manual backup: ' . $result['file'] );
		}
		self::back( $result['ok'] ? 'created' : 'create-failed' );
	}

	public static function save_settings(): void {
		self::guard();
		PSM_BK_Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		PSM_BK_Cron::schedule();
		self::back( 'settings-saved' );
	}

	public static function drive_test(): void {
		self::guard();
		PSM_BK_Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		PSM_BK_Cron::schedule();
		$result = PSM_BK_Drive::test();
		self::back( $result['ok'] ? 'drive-ok' : 'drive-failed' );
	}

	public static function delete_backup(): void {
		self::guard();
		$name = sanitize_file_name( wp_unslash( $_POST['backup'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::back( PSM_BK_Storage::delete( $name ) ? 'deleted' : 'delete-failed' );
	}

	public static function restore(): void {
		self::guard();
		if ( 'RESTORE' !== strtoupper( sanitize_text_field( wp_unslash( $_POST['confirm'] ?? '' ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::back( 'restore-confirm' );
		}
		$result = PSM_BK_Restore::from_upload( (array) ( $_FILES['psm_bk_backup'] ?? array() ) );
		if ( $result['ok'] ) {
			update_option( 'psm_bk_last_restore', array( 'ts' => time(), 'summary' => $result['summary'] ), false );
			self::back( 'restored' );
		}
		update_option( 'psm_bk_last_restore', array( 'ts' => time(), 'summary' => $result['error'] ), false );
		self::back( 'restore-failed' );
	}

	public static function download(): void {
		self::guard();
		$name = sanitize_file_name( wp_unslash( $_POST['backup'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! PSM_BK_Storage::valid_name( $name ) || ! is_file( PSM_BK_Storage::dir() . $name ) ) {
			self::back( 'delete-failed' );
		}
		$path = PSM_BK_Storage::dir() . $name;
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
