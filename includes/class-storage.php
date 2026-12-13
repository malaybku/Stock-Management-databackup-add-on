<?php
defined( 'ABSPATH' ) || exit;

/** Local backup files in a private uploads subfolder (never web-readable). */
class PSM_BK_Storage {

	public static function dir(): string {
		$u   = wp_upload_dir();
		$dir = trailingslashit( $u['basedir'] ) . 'psm-backups/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . 'index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	public static function valid_name( string $name ): bool {
		return (bool) preg_match( '/^(psm-backup|psm-pre-restore)-[0-9]{8}-[0-9]{6}\.zip$/', $name );
	}

	/** @return array<int,array{name:string,path:string,size:int,created:int}> newest first */
	public static function list_backups(): array {
		$items = array();
		foreach ( (array) glob( self::dir() . '*.zip' ) as $f ) {
			$name = basename( $f );
			if ( ! self::valid_name( $name ) ) {
				continue;
			}
			$items[] = array(
				'name'    => $name,
				'path'    => $f,
				'size'    => (int) filesize( $f ),
				'created' => (int) filemtime( $f ),
			);
		}
		usort( $items, static fn( $a, $b ) => $b['created'] <=> $a['created'] );
		return $items;
	}

	public static function delete( string $name ): bool {
		if ( ! self::valid_name( $name ) ) {
			return false;
		}
		$file = self::dir() . $name;
		if ( ! is_file( $file ) ) {
			return false;
		}
		wp_delete_file( $file );
		return ! is_file( $file );
	}

	/** Keep only the $keep newest backups. */
	public static function enforce_retention( int $keep ): void {
		$items = self::list_backups();
		foreach ( array_slice( $items, max( 1, $keep ) ) as $item ) {
			wp_delete_file( $item['path'] );
		}
	}

	public static function human_size( int $bytes ): string {
		if ( $bytes >= 1048576 ) {
			return round( $bytes / 1048576, 1 ) . ' MB';
		}
		if ( $bytes >= 1024 ) {
			return round( $bytes / 1024, 1 ) . ' KB';
		}
		return $bytes . ' B';
	}
}
