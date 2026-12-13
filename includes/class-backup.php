<?php
defined( 'ABSPATH' ) || exit;

/**
 * Builds a backup zip of everything the Product Stock Management System owns:
 * every {prefix}psm_* table, every psm_* option and the plugin's WP users.
 * Tables are stored as JSON rows (never raw SQL) so a backup restores onto a
 * site with a different table prefix or newer plugin version.
 */
class PSM_BK_Backup {

	const FORMAT = 1;
	const BATCH  = 500;

	/** Runtime state that only makes sense on the site that created it. */
	private static function skipped_options(): array {
		return array( 'psm_next_report_ts', 'psm_report_retry', 'psm_last_report_sent', 'psm_last_report_date' );
	}

	/** Every current table named {prefix}psm_*. */
	public static function psm_tables(): array {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'psm_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_values( array_map( 'strval', (array) $rows ) );
	}

	public static function plugin_roles(): array {
		return array( 'psm_super_admin', 'psm_manager', 'psm_shop_keeper' );
	}

	/**
	 * @param string $kind 'backup' or 'pre-restore' (names the zip file).
	 * @return array{ok:bool,error:string,file:string,path:string,size:int,tables:array,users:int,options:int,seconds:float}
	 */
	public static function create( string $kind = 'backup' ): array {
		global $wpdb;

		$fail = static fn( string $error ) => array(
			'ok' => false, 'error' => $error, 'file' => '', 'path' => '', 'size' => 0,
			'tables' => array(), 'users' => 0, 'options' => 0, 'seconds' => 0.0,
		);

		if ( ! class_exists( 'ZipArchive' ) ) {
			return $fail( __( 'The PHP ZipArchive extension is missing; ask your host to enable the zip extension.', 'product-stock-management-backup' ) );
		}

		$tables = self::psm_tables();
		if ( ! $tables ) {
			return $fail( __( 'No Stock Management tables were found; is the main plugin installed?', 'product-stock-management-backup' ) );
		}

		$started = microtime( true );
		$tmp_dir = PSM_BK_Storage::dir() . 'tmp-' . wp_generate_password( 16, false, false ) . '/';
		if ( ! wp_mkdir_p( $tmp_dir ) ) {
			return $fail( __( 'Could not create a temporary folder for the backup.', 'product-stock-management-backup' ) );
		}

		$table_counts = array();
		$total_rows   = 0;
		$error        = '';

		try {
			foreach ( $tables as $table ) {
				$base             = substr( $table, strlen( $wpdb->prefix . 'psm_' ) );
				$base             = preg_replace( '/[^a-z0-9_]/', '', $base );
				$count            = self::dump_table( $table, $tmp_dir . 'tables-' . $base . '.json' );
				$table_counts[ $base ] = $count;
				$total_rows      += $count;
			}

			$options = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name, option_value FROM {$wpdb->options}
					 WHERE option_name LIKE %s AND option_name NOT LIKE %s",
					'psm\\_%',
					'psm\\_bk\\_%'
				),
				ARRAY_A
			);
			$options = array_values( array_filter(
				(array) $options,
				static fn( $row ) => ! in_array( $row['option_name'], self::skipped_options(), true )
			) );
			file_put_contents( $tmp_dir . 'options.json', wp_json_encode( $options ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions

			$users = self::export_users();
			file_put_contents( $tmp_dir . 'users.json', wp_json_encode( $users ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions

			$meta = array(
				'kind'           => 'psm-backup',
				'format'         => self::FORMAT,
				'created_at'     => wp_date( 'Y-m-d H:i:s' ),
				'site_url'       => home_url(),
				'psm_version'    => defined( 'PSM_VERSION' ) ? PSM_VERSION : '',
				'psm_db_version' => (string) get_option( 'psm_db_version' ),
				'wp_version'     => get_bloginfo( 'version' ),
				'tables'         => $table_counts,
				'total_rows'     => $total_rows,
				'users'          => count( $users ),
				'options'        => count( $options ),
			);
			file_put_contents( $tmp_dir . 'meta.json', wp_json_encode( $meta ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions

			$stamp = wp_date( 'Ymd-His' );
			$name  = ( 'pre-restore' === $kind ? 'psm-pre-restore-' : 'psm-backup-' ) . $stamp . '.zip';
			$dest  = PSM_BK_Storage::dir() . $name;

			$zip = new ZipArchive();
			if ( true !== $zip->open( $dest, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
				return $fail( __( 'Could not write the backup zip file.', 'product-stock-management-backup' ) );
			}
			$zip->addFile( $tmp_dir . 'meta.json', 'meta.json' );
			$zip->addFile( $tmp_dir . 'options.json', 'options.json' );
			$zip->addFile( $tmp_dir . 'users.json', 'users.json' );
			foreach ( $table_counts as $base => $count ) {
				$zip->addFile( $tmp_dir . 'tables-' . $base . '.json', 'tables/' . $base . '.json' );
			}
			if ( ! $zip->close() ) {
				wp_delete_file( $dest );
				return $fail( __( 'Could not finish writing the backup zip file.', 'product-stock-management-backup' ) );
			}
		} catch ( Throwable $e ) {
			$error = $e->getMessage();
			if ( isset( $dest ) && is_file( $dest ) ) {
				wp_delete_file( $dest );
			}
		} finally {
			self::rmdir( $tmp_dir );
		}

		if ( $error ) {
			return $fail( $error );
		}

		return array(
			'ok'      => true,
			'error'   => '',
			'file'    => $name,
			'path'    => $dest,
			'size'    => (int) filesize( $dest ),
			'tables'  => $table_counts,
			'users'   => count( $users ),
			'options' => count( $options ),
			'seconds' => round( microtime( true ) - $started, 1 ),
		);
	}

	/** Writes one table as {"columns":[...],"rows":[[...],...]} in batches; returns the row count. */
	private static function dump_table( string $table, string $dest ): int {
		global $wpdb;

		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$columns = array_values( array_map( 'strval', (array) $columns ) );

		$fh = fopen( $dest, 'w' );
		fwrite( $fh, '{"columns":' . wp_json_encode( $columns ) . ',"rows":[' );

		$count  = 0;
		$comma  = '';
		$has_id = in_array( 'id', $columns, true );
		$last   = 0;
		$offset = 0;

		while ( true ) {
			if ( $has_id ) {
				$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare( "SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d", $table, $last, self::BATCH ),
					ARRAY_A
				);
			} else {
				$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare( "SELECT * FROM %i LIMIT %d OFFSET %d", $table, self::BATCH, $offset ),
					ARRAY_A
				);
				$offset += self::BATCH;
			}
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				if ( $has_id ) {
					$last = (int) ( $row['id'] ?? 0 );
				}
				fwrite( $fh, $comma . wp_json_encode( array_values( $row ) ) );
				$comma = ',';
				$count++;
			}
			if ( count( $rows ) < self::BATCH ) {
				break;
			}
		}

		fwrite( $fh, ']}' );
		fclose( $fh );
		return $count;
	}

	private static function export_users(): array {
		$roles = self::plugin_roles();
		$out   = array();
		foreach ( get_users( array( 'role__in' => $roles ) ) as $u ) {
			$out[] = array(
				'ID'           => (int) $u->ID,
				'user_login'   => $u->user_login,
				'user_email'   => $u->user_email,
				'user_pass'    => $u->user_pass,
				'user_nicename' => $u->user_nicename,
				'display_name' => $u->display_name,
				'roles'        => array_values( array_intersect( $roles, (array) $u->roles ) ),
				'meta'         => array(
					'psm_created_by' => (string) get_user_meta( $u->ID, 'psm_created_by', true ),
					'psm_disabled'   => (string) get_user_meta( $u->ID, 'psm_disabled', true ),
				),
			);
		}
		return $out;
	}

	private static function rmdir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '*' ) as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
}
