<?php
defined( 'ABSPATH' ) || exit;

/**
 * Daily backup on WP-Cron, following the main plugin's daily-report pattern:
 * one single event is always queued for the next run time in the site timezone.
 */
class PSM_BK_Cron {

	const HOOK = 'psm_bk_daily_event';

	public static function hooks(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/** Next occurrence of HH:MM in the site timezone strictly after $now. */
	public static function next_run_ts( string $hhmm, ?int $now = null ): int {
		$now = $now ?? time();
		$tz  = wp_timezone();
		list( $h, $m ) = array_map( 'intval', explode( ':', $hhmm ) + array( 0, 0 ) );
		$d = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( $h, $m, 0 );
		if ( $d->getTimestamp() <= $now ) {
			$d = $d->modify( '+1 day' )->setTime( $h, $m, 0 );
		}
		return $d->getTimestamp();
	}

	public static function enabled(): bool {
		return (bool) PSM_BK_Settings::get( 'daily_enabled' );
	}

	/** (Re)create the queued event from the current settings. */
	public static function schedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		if ( ! self::enabled() ) {
			delete_option( 'psm_bk_next_ts' );
			return;
		}
		$ts = self::next_run_ts( (string) PSM_BK_Settings::get( 'daily_time', '03:00' ) );
		wp_schedule_single_event( $ts, self::HOOK );
		update_option( 'psm_bk_next_ts', $ts, false );
	}

	public static function ensure_scheduled(): void {
		if ( self::enabled() && ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	public static function run(): void {
		if ( ! self::enabled() || get_transient( 'psm_bk_lock' ) ) {
			self::schedule();
			return;
		}
		set_transient( 'psm_bk_lock', 1, 15 * MINUTE_IN_SECONDS );

		$entry = array(
			'ts'    => time(),
			'ok'    => false,
			'file'  => '',
			'drive' => '',
			'error' => '',
		);

		$backup = PSM_BK_Backup::create();
		if ( ! $backup['ok'] ) {
			$entry['error'] = $backup['error'];
		} else {
			$entry['ok']   = true;
			$entry['file'] = $backup['file'];
			PSM_BK_Storage::enforce_retention( (int) PSM_BK_Settings::get( 'keep_local', 7 ) );

			if ( PSM_BK_Settings::get( 'drive_enabled' ) ) {
				$up = PSM_BK_Drive::upload( $backup['path'] );
				if ( $up['ok'] ) {
					$entry['drive'] = __( 'uploaded', 'product-stock-management-backup' );
					PSM_BK_Drive::enforce_retention( (int) PSM_BK_Settings::get( 'drive_keep', 30 ) );
				} else {
					$entry['drive'] = $up['error'];
				}
			}
		}

		update_option( 'psm_bk_last', $entry, false );
		delete_transient( 'psm_bk_lock' );
		self::schedule();
	}
}
