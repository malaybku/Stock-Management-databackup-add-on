<?php
/**
 * Plugin Name:       Product Stock Management - Data Backup
 * Description:       Add-on for the Product Stock Management System: daily backups of all plugin data (tables, settings, users) stored locally and on Google Drive, with one-click restore and site-to-site migration.
 * Version:           1.0.5
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Malay Karmakar
 * Text Domain:       product-stock-management-backup
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'PSM_BK_VERSION', '1.0.5' );
define( 'PSM_BK_FILE', __FILE__ );
define( 'PSM_BK_PATH', plugin_dir_path( __FILE__ ) );
define( 'PSM_BK_CAP', 'psm_manage_backup' );

require_once PSM_BK_PATH . 'includes/class-settings.php';
require_once PSM_BK_PATH . 'includes/class-storage.php';
require_once PSM_BK_PATH . 'includes/class-backup.php';
require_once PSM_BK_PATH . 'includes/class-restore.php';
require_once PSM_BK_PATH . 'includes/class-drive.php';
require_once PSM_BK_PATH . 'includes/class-cron.php';
require_once PSM_BK_PATH . 'admin/class-menu.php';

final class PSM_BK_Plugin {

	public static function init(): void {
		load_plugin_textdomain( 'product-stock-management-backup', false, dirname( plugin_basename( PSM_BK_FILE ) ) . '/languages' );

		if ( ! defined( 'PSM_VERSION' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_parent_notice' ) );
			return;
		}

		if ( is_admin() ) {
			( new PSM_BK_Menu() )->hooks();
		} else {
			add_action( 'template_redirect', array( __CLASS__, 'redirect_pretty_url' ), 1 );
		}
		PSM_BK_Cron::hooks();
		add_filter( 'psm_frontend_pages', array( __CLASS__, 'frontend_page' ) );
		// Priority 1: the capability must exist before wp-admin builds its menu,
		// which happens later in the same request than admin_init.
		add_action( 'init', array( __CLASS__, 'ensure_caps' ), 1 );
	}

	/**
	 * The backup screen only lives at wp-admin/admin.php?page=psm-backup. Visits
	 * to a pretty URL such as /stock/wp-admin/psm-backup never reach wp-admin:
	 * WordPress parses them as a normal front-end request and shows the theme's
	 * 404 page. Catch those and send the visitor to the real screen.
	 */
	public static function redirect_pretty_url(): void {
		$path = (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
		if ( ! preg_match( '#/(?:wp-admin/)?psm-backup/?$#i', $path ) ) {
			return;
		}
		$target = admin_url( 'admin.php?page=psm-backup' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $target ) );
			exit;
		}
		if ( ! current_user_can( PSM_BK_CAP ) ) {
			return;
		}
		wp_safe_redirect( $target );
		exit;
	}

	/** Shows Backup & Restore in the main plugin's frontend app menu. */
	public static function frontend_page( array $pages ): array {
		$pages['psm-backup'] = array(
			__( 'Backup & Restore', 'product-stock-management-backup' ),
			PSM_BK_CAP,
			array( __CLASS__, 'render_frontend' ),
		);
		return $pages;
	}

	/** Renders the Backup & Restore screen inside the frontend app shell. */
	public static function render_frontend(): void {
		if ( ! current_user_can( PSM_BK_CAP ) ) {
			echo '<div class="alert alert-warning">' . esc_html__( 'You do not have permission to access this page.', 'product-stock-management-backup' ) . '</div>';
			return;
		}
		$GLOBALS['psm_bk_embed'] = true;
		require PSM_BK_PATH . 'admin/backup-page.php';
		unset( $GLOBALS['psm_bk_embed'] );
	}

	public static function activate(): void {
		if ( ! defined( 'PSM_VERSION' ) ) {
			return;
		}
		self::ensure_caps();
		PSM_BK_Storage::dir();
		PSM_BK_Cron::schedule();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( PSM_BK_Cron::HOOK );
	}

	/** The main plugin re-creates its roles on upgrade, wiping the cap: re-grant it whenever it is missing. */
	public static function ensure_caps(): void {
		foreach ( array( 'administrator', 'psm_super_admin' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role && ! $role->has_cap( PSM_BK_CAP ) ) {
				$role->add_cap( PSM_BK_CAP );
			}
		}
	}

	public static function missing_parent_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Product Stock Management - Data Backup requires the Product Stock Management System plugin to be installed and active.', 'product-stock-management-backup' );
		echo '</p></div>';
	}
}
register_activation_hook( __FILE__, array( 'PSM_BK_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PSM_BK_Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'PSM_BK_Plugin', 'init' ) );
