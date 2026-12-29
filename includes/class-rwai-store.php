<?php
/**
 * Write path: buffered upserts into the daily aggregate table.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects hits during a request and writes them in one multi-row upsert at shutdown. `merge()` and
 * `build_upsert()` are pure so they are unit tested; `flush()` is the only method that touches the database.
 */
final class RWAI_Store {

	/**
	 * Hits waiting for shutdown.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $buffer = array();

	/**
	 * Whether the shutdown hook is registered.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Queue one hit. No database work happens here.
	 *
	 * @param array<string, mixed> $row Row from the logger or beacon: kind, agent, assistant, via, purpose, post_id, label.
	 * @return void
	 */
	public static function add( array $row ) {
		self::$buffer[] = $row;
		if ( ! self::$hooked && function_exists( 'add_action' ) ) {
			self::$hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );
		}
	}

	/**
	 * Rows waiting to be written (tests and diagnostics).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function pending() {
		return self::$buffer;
	}

	/**
	 * Forget queued rows (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$buffer = array();
	}

	/**
	 * Collapse identical keys into one row with a summed `hits`, and clamp every field to its column size.
	 *
	 * @param array<int, array<string, mixed>> $rows Raw rows.
	 * @param string                           $day  Y-m-d.
	 * @return array<string, array<string, mixed>> Keyed by the row's primary key.
	 */
	public static function merge( array $rows, $day ) {
		$out = array();
		foreach ( $rows as $r ) {
			$kind = isset( $r['kind'] ) ? (string) $r['kind'] : '';
			if ( 'crawler' !== $kind && 'referral' !== $kind ) {
				continue;
			}
			$agent = substr( (string) ( $r['agent'] ?? '' ), 0, 64 );
			if ( '' === $agent ) {
				continue;
			}
			$post_id = isset( $r['post_id'] ) ? max( 0, (int) $r['post_id'] ) : 0;
			$path    = $post_id > 0 ? '' : substr( (string) ( $r['label'] ?? '' ), 0, 255 );
			$via     = substr( (string) ( $r['via'] ?? '' ), 0, 12 );
			$hash    = md5( $path );
			$key     = implode( '|', array( $day, $kind, $agent, $via, $post_id, $hash ) );
			if ( isset( $out[ $key ] ) ) {
				$out[ $key ]['hits'] += isset( $r['hits'] ) ? max( 1, (int) $r['hits'] ) : 1;
				continue;
			}
			$out[ $key ] = array(
				'day'       => $day,
				'kind'      => $kind,
				'agent'     => $agent,
				'assistant' => substr( (string) ( $r['assistant'] ?? '' ), 0, 32 ),
				'via'       => $via,
				'post_id'   => $post_id,
				'path_hash' => $hash,
				'path'      => $path,
				'purpose'   => substr( (string) ( $r['purpose'] ?? '' ), 0, 16 ),
				'hits'      => isset( $r['hits'] ) ? max( 1, (int) $r['hits'] ) : 1,
			);
		}
		return $out;
	}

	/**
	 * Build one multi-row `INSERT ... ON DUPLICATE KEY UPDATE`.
	 *
	 * @param string                           $table Table name.
	 * @param array<string, array<string, mixed>> $merged Output of merge().
	 * @param string                           $now   Y-m-d H:i:s for last_seen.
	 * @return array{0: string, 1: array<int, string|int>}|null Template for $wpdb->prepare() and its arguments, or null when empty.
	 */
	public static function build_upsert( $table, array $merged, $now ) {
		if ( array() === $merged ) {
			return null;
		}
		$tuples = array();
		$args   = array();
		foreach ( $merged as $r ) {
			$tuples[] = '(%s,%s,%s,%s,%s,%d,%s,%s,%s,%d,%s)';
			array_push(
				$args,
				$r['day'],
				$r['kind'],
				$r['agent'],
				$r['assistant'],
				$r['via'],
				$r['post_id'],
				$r['path_hash'],
				$r['path'],
				$r['purpose'],
				$r['hits'],
				$now
			);
		}
		$sql = "INSERT INTO {$table} (day,kind,agent,assistant,via,post_id,path_hash,path,purpose,hits,last_seen) VALUES "
			. implode( ',', $tuples )
			. ' ON DUPLICATE KEY UPDATE hits = hits + VALUES(hits), last_seen = VALUES(last_seen)';
		return array( $sql, $args );
	}

	/**
	 * Write the buffer. One query, never throws, never shows a database error to visitors.
	 *
	 * @return void
	 */
	public static function flush() {
		if ( array() === self::$buffer ) {
			return;
		}
		global $wpdb;
		$rows         = self::$buffer;
		self::$buffer = array();

		$merged = self::merge( $rows, wp_date( 'Y-m-d' ) );
		$built  = self::build_upsert( RWAI_Schema::table(), $merged, wp_date( 'Y-m-d H:i:s' ) );
		if ( null === $built ) {
			return;
		}
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( $built[0], $built[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is $wpdb->prefix plus a constant; every value is a placeholder.
		$wpdb->suppress_errors( $suppress );
	}
}
