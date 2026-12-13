<?php
defined( 'ABSPATH' ) || exit;

/**
 * Minimal Google Drive v3 client over the WordPress HTTP API, scoped to
 * drive.file: backups are uploaded with a resumable session so size is not
 * limited by a multipart request, and old backups are pruned by name prefix.
 */
class PSM_BK_Drive {

	const TOKEN_OPTION = 'psm_bk_drive_token';

	/** A valid access token, refreshing it with the stored credentials when needed. */
	public static function access_token(): array {
		$cached = get_option( self::TOKEN_OPTION, array() );
		if ( is_array( $cached ) && ! empty( $cached['token'] ) && ( $cached['expires'] ?? 0 ) > time() + 60 ) {
			return array( 'ok' => true, 'token' => (string) $cached['token'], 'error' => '' );
		}

		$s   = PSM_BK_Settings::all();
		$res = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
			'timeout' => 30,
			'body'    => array(
				'client_id'     => $s['drive_client_id'],
				'client_secret' => $s['drive_client_secret'],
				'refresh_token' => $s['drive_refresh_token'],
				'grant_type'    => 'refresh_token',
			),
		) );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'token' => '', 'error' => $res->get_error_message() );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			return array( 'ok' => false, 'token' => '', 'error' => (string) ( $body['error_description'] ?? $body['error'] ?? __( 'Google rejected the saved credentials.', 'product-stock-management-backup' ) ) );
		}
		update_option( self::TOKEN_OPTION, array(
			'token'   => (string) $body['access_token'],
			'expires' => time() + max( 60, (int) ( $body['expires_in'] ?? 3600 ) ) - 120,
		), false );
		return array( 'ok' => true, 'token' => (string) $body['access_token'], 'error' => '' );
	}

	/** Checks the saved credentials by reading the account's user info. */
	public static function test(): array {
		$auth = self::access_token();
		if ( ! $auth['ok'] ) {
			return array( 'ok' => false, 'error' => $auth['error'] );
		}
		$res = wp_remote_get( 'https://www.googleapis.com/drive/v3/about?fields=user', array(
			'timeout' => 30,
			'headers' => array( 'Authorization' => 'Bearer ' . $auth['token'] ),
		) );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'error' => $res->get_error_message() );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$user = $body['user'] ?? array();
		if ( empty( $user['emailAddress'] ) ) {
			return array( 'ok' => false, 'error' => self::api_error( $body, __( 'Google Drive did not return account information.', 'product-stock-management-backup' ) ) );
		}
		return array( 'ok' => true, 'error' => '', 'account' => (string) $user['emailAddress'] );
	}

	/** @return array{ok:bool,error:string,file_id:string} */
	public static function upload( string $path ): array {
		if ( ! is_file( $path ) ) {
			return array( 'ok' => false, 'error' => __( 'The local backup file is gone.', 'product-stock-management-backup' ), 'file_id' => '' );
		}

		$auth = self::access_token();
		if ( ! $auth['ok'] ) {
			return array( 'ok' => false, 'error' => $auth['error'], 'file_id' => '' );
		}

		$s    = PSM_BK_Settings::all();
		$meta = array( 'name' => basename( $path ) );
		if ( $s['drive_folder_id'] ) {
			$meta['parents'] = array( $s['drive_folder_id'] );
		}
		$size = (int) filesize( $path );

		$res = wp_remote_post( 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id,name', array(
			'timeout' => 60,
			'headers' => array(
				'Authorization'            => 'Bearer ' . $auth['token'],
				'Content-Type'             => 'application/json; charset=UTF-8',
				'X-Upload-Content-Type'    => 'application/zip',
				'X-Upload-Content-Length'  => (string) $size,
			),
			'body'    => wp_json_encode( $meta ),
		) );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'error' => $res->get_error_message(), 'file_id' => '' );
		}
		if ( wp_remote_retrieve_response_code( $res ) >= 300 ) {
			return array( 'ok' => false, 'error' => self::api_error( json_decode( (string) wp_remote_retrieve_body( $res ), true ), __( 'Google Drive refused to start the upload.', 'product-stock-management-backup' ) ), 'file_id' => '' );
		}

		$location = wp_remote_retrieve_header( $res, 'location' );
		if ( ! $location ) {
			return array( 'ok' => false, 'error' => __( 'Google Drive did not return an upload session.', 'product-stock-management-backup' ), 'file_id' => '' );
		}

		$up = wp_remote_request( $location, array(
			'method'  => 'PUT',
			'timeout' => 300,
			'headers' => array(
				'Content-Type'   => 'application/zip',
				'Content-Length' => (string) $size,
			),
			'body'    => (string) file_get_contents( $path ), // phpcs:ignore WordPress.WP.AlternativeFunctions
		) );
		if ( is_wp_error( $up ) ) {
			return array( 'ok' => false, 'error' => $up->get_error_message(), 'file_id' => '' );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $up ), true );
		if ( wp_remote_retrieve_response_code( $up ) >= 300 || empty( $body['id'] ) ) {
			return array( 'ok' => false, 'error' => self::api_error( $body, __( 'The backup upload to Google Drive failed.', 'product-stock-management-backup' ) ), 'file_id' => '' );
		}
		return array( 'ok' => true, 'error' => '', 'file_id' => (string) $body['id'] );
	}

	/** Deletes old psm-backup-*.zip files on Drive, keeping the newest $keep. */
	public static function enforce_retention( int $keep ): void {
		$auth = self::access_token();
		if ( ! $auth['ok'] ) {
			return;
		}
		$s  = PSM_BK_Settings::all();
		$qq = "name contains 'psm-backup-' and trashed = false";
		if ( $s['drive_folder_id'] ) {
			$qq .= sprintf( " and '%s' in parents", $s['drive_folder_id'] );
		}
		$res = wp_remote_get( add_query_arg( array(
			'q'        => $qq,
			'orderBy'  => 'createdTime desc',
			'pageSize' => 200,
			'fields'   => 'files(id,name)',
		), 'https://www.googleapis.com/drive/v3/files' ), array(
			'timeout' => 30,
			'headers' => array( 'Authorization' => 'Bearer ' . $auth['token'] ),
		) );
		if ( is_wp_error( $res ) ) {
			return;
		}
		$body  = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$files = (array) ( $body['files'] ?? array() );
		foreach ( array_slice( $files, max( 1, $keep ) ) as $f ) {
			if ( ! empty( $f['id'] ) ) {
				wp_remote_request( 'https://www.googleapis.com/drive/v3/files/' . rawurlencode( (string) $f['id'] ), array(
					'method'  => 'DELETE',
					'timeout' => 30,
					'headers' => array( 'Authorization' => 'Bearer ' . $auth['token'] ),
				) );
			}
		}
	}

	private static function api_error( $body, string $fallback ): string {
		$message = $body['error']['message'] ?? null;
		return is_string( $message ) && '' !== $message ? $message : $fallback;
	}
}
