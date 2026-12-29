<?php
/**
 * Retention: a daily cron job deletes aggregates older than the configured window, in small batches.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scheduling and purge.
 */
final class RWAI_Retention {

	public const HOOK       = 'rwai_purge';
	public const BATCH_SIZE = 5000;
	public const MAX_BATCHES = 20;

	/**
	 * Hook scheduling and the purge action.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'purge' ) );
		add_action( 'rwai_activated', array( __CLASS__, 'schedule' ) );
		add_action( 'rwai_deactivated', array( __CLASS__, 'unschedule' ) );
		// Sites that updated the plugin without re-activating still get the job.
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Schedule the daily job when missing.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Remove the job.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * First day to keep. Rows with `day` before this are deleted. Pure.
	 *
	 * @param int    $days  Days to keep (at least 1, at most RWAI_Settings::RETENTION_MAX).
	 * @param string $today Y-m-d.
	 * @return string Y-m-d.
	 */
	public static function cutoff( $days, $today ) {
		// Never keep more than the uniform ceiling, whatever the caller passes.
		$days = max( 1, min( RWAI_Settings::RETENTION_MAX, (int) $days ) );
		$d    = new DateTimeImmutable( $today . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		return $d->modify( '-' . $days . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Delete old rows in batches, with a time budget so a busy cron run cannot hang.
	 *
	 * @return int Rows deleted.
	 */
	public static function purge() {
		global $wpdb;
		$table   = RWAI_Schema::table();
		$cutoff  = self::cutoff( (int) RWAI_Settings::get( 'retention_days' ), wp_date( 'Y-m-d' ) );
		$deleted = 0;
		$started = microtime( true );

		for ( $i = 0; $i < self::MAX_BATCHES; $i++ ) {
			$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s LIMIT %d', $table, $cutoff, self::BATCH_SIZE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( false === $n ) {
				break;
			}
			$deleted += (int) $n;
			if ( $n < self::BATCH_SIZE || ( microtime( true ) - $started ) > 10 ) {
				break;
			}
		}
		return $deleted;
	}
}
