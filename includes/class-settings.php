<?php
defined( 'ABSPATH' ) || exit;

/** Add-on settings, kept in one autoload-disabled option. */
class PSM_BK_Settings {

	const OPTION = 'psm_bk_settings';

	public static function defaults(): array {
		return array(
			'daily_enabled'       => 0,
			'daily_time'          => '03:00',
			'keep_local'          => 7,
			'drive_enabled'       => 0,
			'drive_client_id'     => '',
			'drive_client_secret' => '',
			'drive_refresh_token' => '',
			'drive_folder_id'     => '',
			'drive_keep'          => 30,
		);
	}

	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( string $key, $default = null ) {
		$all = self::all();
		return $all[ $key ] ?? $default;
	}

	public static function save( array $values ): void {
		$clean = array();
		foreach ( self::defaults() as $key => $default ) {
			if ( in_array( $key, array( 'daily_enabled', 'drive_enabled' ), true ) ) {
				$clean[ $key ] = empty( $values[ $key ] ) ? 0 : 1;
				continue;
			}
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$v = $values[ $key ];
			if ( in_array( $key, array( 'keep_local', 'drive_keep' ), true ) ) {
				$clean[ $key ] = min( 999, max( 1, absint( $v ) ) );
			} elseif ( 'daily_time' === $key ) {
				$clean[ $key ] = preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : $default;
			} else {
				$clean[ $key ] = trim( sanitize_text_field( (string) $v ) );
			}
		}
		update_option( self::OPTION, array_merge( self::all(), $clean ), false );
	}
}
