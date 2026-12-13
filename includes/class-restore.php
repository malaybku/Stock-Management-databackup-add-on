<?php
defined( 'ABSPATH' ) || exit;

/**
 * Restores a backup zip created by this add-on. Used both to roll a site back
 * and to migrate data to another site (backup there, download, restore here).
 * Tables are rebuilt inside one transaction; users are upserted by e-mail.
 */
class PSM_BK_Restore {

	const MAX_UPLOAD = 512 * 1024 * 1024;

	/**
	 * @param array $file one entry of $_FILES
	 * @return array{ok:bool,error:string,summary:string}
	 */
	public static function from_upload( array $file ): array {
		global $wpdb;

		$fail = static fn( string $error ) => array( 'ok' => false, 'error' => $error, 'summary' => '' );

		if ( ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
			return $fail( __( 'No backup file was uploaded.', 'product-stock-management-backup' ) );
		}
		if ( (int) ( $file['size'] ?? 0 ) > self::MAX_UPLOAD ) {
			return $fail( __( 'The backup file is too large.', 'product-stock-management-backup' ) );
		}
		if ( 'zip' !== strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) ) ) {
			return $fail( __( 'Please upload a backup .zip file.', 'product-stock-management-backup' ) );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return $fail( __( 'The PHP ZipArchive extension is missing; ask your host to enable the zip extension.', 'product-stock-management-backup' ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( (string) $file['tmp_name'] ) ) {
			return $fail( __( 'That file is not a readable backup zip.', 'product-stock-management-backup' ) );
		}

		$meta = json_decode( (string) $zip->getFromName( 'meta.json' ), true );
		if ( ! is_array( $meta ) || ( $meta['kind'] ?? '' ) !== 'psm-backup' || (int) ( $meta['format'] ?? 0 ) !== PSM_BK_Backup::FORMAT ) {
			$zip->close();
			return $fail( __( 'This is not a Stock Management backup created by the Data Backup add-on.', 'product-stock-management-backup' ) );
		}

		$safety = PSM_BK_Backup::create( 'pre-restore' );

		PSM_Database::create_tables();

		$target_tables = PSM_BK_Backup::psm_tables();
		$table_report  = array();
		$error         = '';

		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		try {
			foreach ( array_keys( (array) ( $meta['tables'] ?? array() ) ) as $base ) {
				$base   = preg_replace( '/[^a-z0-9_]/', '', (string) $base );
				$entry  = 'tables/' . $base . '.json';
				$target = $wpdb->prefix . 'psm_' . $base;

				if ( false === $zip->locateName( $entry ) || ! in_array( $target, $target_tables, true ) ) {
					$table_report[ $base ] = __( 'skipped (not on this site)', 'product-stock-management-backup' );
					continue;
				}

				$payload = json_decode( (string) $zip->getFromName( $entry ), true );
				$columns = is_array( $payload['columns'] ?? null ) ? array_map( 'strval', $payload['columns'] ) : array();
				$rows    = is_array( $payload['rows'] ?? null ) ? $payload['rows'] : array();
				if ( ! $columns ) {
					throw new RuntimeException( sprintf( /* translators: %s: table name */ __( 'Corrupt table data: %s', 'product-stock-management-backup' ), $base ) );
				}

				$target_columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $target ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$keep           = array_values( array_intersect( $columns, array_map( 'strval', (array) $target_columns ) ) );
				$indexes        = array_flip( $columns );

				$wpdb->query( "DELETE FROM `{$target}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

				$done = 0;
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$data = array();
					foreach ( $keep as $column ) {
						$data[ $column ] = $row[ $indexes[ $column ] ] ?? null;
					}
					$result = $wpdb->insert( $target, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( false === $result ) {
						throw new RuntimeException( sprintf( /* translators: %1$s: table name, %2$s: database error */ __( 'Failed writing to %1$s: %2$s', 'product-stock-management-backup' ), $target, $wpdb->last_error ) );
					}
					$done++;
				}
				$table_report[ $base ] = $done;
			}
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$error = $e->getMessage();
		}

		$option_rows = json_decode( (string) $zip->getFromName( 'options.json' ), true );
		$user_rows   = json_decode( (string) $zip->getFromName( 'users.json' ), true );
		$zip->close();

		if ( $error ) {
			return $fail( $error );
		}

		$options_in  = 0;
		if ( is_array( $option_rows ) ) {
			foreach ( $option_rows as $row ) {
				$name = (string) ( $row['option_name'] ?? '' );
				if ( '' === $name || str_starts_with( $name, 'psm_bk_' ) ) {
					continue;
				}
				update_option( $name, maybe_unserialize( $row['option_value'] ?? '' ), false );
				$options_in++;
			}
		}

		$user_report = is_array( $user_rows ) ? self::import_users( $user_rows ) : array( 'created' => 0, 'updated' => 0, 'skipped' => 0 );

		delete_transient( 'psm_report_lock' );

		if ( class_exists( 'PSM_Audit_Log' ) ) {
			PSM_Audit_Log::log( 'backup_restore', sprintf( 'Backup restored (%d tables, %d users).', count( $table_report ), $user_report['created'] + $user_report['updated'] ) );
		}

		$summary = sprintf(
			/* translators: 1: date, 2: site url, 3: table count, 4: users created, 5: users updated, 6: users skipped */
			__( 'Backup from %1$s (%2$s): %3$d tables restored, %4$d users created, %5$d updated, %6$d skipped.', 'product-stock-management-backup' ),
			(string) ( $meta['created_at'] ?? '?' ),
			(string) ( $meta['site_url'] ?? '?' ),
			count( $table_report ),
			$user_report['created'],
			$user_report['updated'],
			$user_report['skipped']
		);
		if ( $safety['ok'] ) {
			$summary .= ' ' . sprintf( /* translators: %s: file name */ __( 'A safety backup of the previous data was saved as %s.', 'product-stock-management-backup' ), $safety['file'] );
		}

		return array( 'ok' => true, 'error' => '', 'summary' => $summary );
	}

	/**
	 * Upserts the backed-up plugin users on this site, matching by e-mail.
	 * The user performing the restore never has their own password overwritten.
	 *
	 * @return array{created:int,updated:int,skipped:int}
	 */
	private static function import_users( array $users ): array {
		global $wpdb;

		$report = array( 'created' => 0, 'updated' => 0, 'skipped' => 0 );
		$me     = get_current_user_id();

		foreach ( $users as $u ) {
			if ( ! is_array( $u ) || ! is_email( (string) ( $u['user_email'] ?? '' ) ) ) {
				$report['skipped']++;
				continue;
			}

			$existing = get_user_by( 'email', (string) $u['user_email'] );
			$uid      = $existing ? (int) $existing->ID : 0;

			if ( $uid ) {
				$update = array( 'display_name' => sanitize_text_field( (string) ( $u['display_name'] ?? '' ) ) );
				if ( $uid !== $me && ! empty( $u['user_pass'] ) ) {
					$update['user_pass'] = (string) $u['user_pass'];
				}
				$wpdb->update( $wpdb->users, $update, array( 'ID' => $uid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				clean_user_cache( $uid );
				$report['updated']++;
			} else {
				$uid = (int) wp_insert_user( array(
					'user_login'    => sanitize_user( (string) ( $u['user_login'] ?? '' ), true ),
					'user_email'    => (string) $u['user_email'],
					'user_pass'     => wp_generate_password( 24 ),
					'user_nicename' => sanitize_title( (string) ( $u['user_nicename'] ?? '' ) ),
					'display_name'  => sanitize_text_field( (string) ( $u['display_name'] ?? '' ) ),
				) );
				if ( ! $uid || is_wp_error( $uid ) ) {
					$report['skipped']++;
					continue;
				}
				if ( ! empty( $u['user_pass'] ) ) {
					$wpdb->update( $wpdb->users, array( 'user_pass' => (string) $u['user_pass'] ), array( 'ID' => $uid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					clean_user_cache( $uid );
				}
				$report['created']++;
			}

			$wp_user = new WP_User( $uid );
			foreach ( (array) ( $u['roles'] ?? array() ) as $role ) {
				if ( in_array( $role, PSM_BK_Backup::plugin_roles(), true ) ) {
					$wp_user->add_role( $role );
				}
			}

			$created_by = absint( $u['meta']['psm_created_by'] ?? 0 );
			if ( $created_by ) {
				update_user_meta( $uid, 'psm_created_by', $created_by );
			}
			if ( ! empty( $u['meta']['psm_disabled'] ) ) {
				update_user_meta( $uid, 'psm_disabled', 1 );
			} else {
				delete_user_meta( $uid, 'psm_disabled' );
			}
		}

		return $report;
	}
}
