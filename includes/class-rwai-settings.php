<?php
/**
 * Plugin settings: one option, validated on save.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings storage and sanitising. `sanitize()` has no WordPress dependency so it is unit tested directly.
 */
final class RWAI_Settings {

	public const OPTION = 'rwai_settings';

	public const RETENTION_MIN = 30;

	/**
	 * Longest retention, in days. A fixed technical ceiling for every site, so the local daily-totals
	 * table stays bounded. Nothing extends it.
	 */
	public const RETENTION_MAX = 90;

	/**
	 * Defaults. Everything that sends or stores more than the base logger is off.
	 *
	 * @return array<string, bool|int>
	 */
	public static function defaults() {
		return array(
			// Count human AI-referred visits with a small script (works on cached pages). Off until the owner opts in.
			'beacon_enabled'  => false,
			// Do not count visitors who send Global Privacy Control.
			'respect_gpc'     => true,
			// Do not count logged-in users who can edit content.
			'exclude_editors' => true,
			'retention_days'  => 90,
			// Keep the table when the plugin is deleted.
			'keep_data'       => false,
		);
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @return array<string, bool|int>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? array_merge( self::defaults(), $saved ) : self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return bool|int|null
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Store defaults without overwriting existing values.
	 *
	 * @return void
	 */
	public static function ensure_defaults() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Validate raw input. Unknown keys are dropped; booleans come from checkbox presence; retention is clamped.
	 *
	 * @param mixed $input Raw input (for example from the Settings API).
	 * @return array<string, bool|int>
	 */
	public static function sanitize( $input ) {
		$in       = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		foreach ( array( 'beacon_enabled', 'respect_gpc', 'exclude_editors', 'keep_data' ) as $key ) {
			$out[ $key ] = ! empty( $in[ $key ] ) && 'false' !== $in[ $key ] && '0' !== $in[ $key ];
		}

		$days = isset( $in['retention_days'] ) && is_numeric( $in['retention_days'] ) ? (int) $in['retention_days'] : $defaults['retention_days'];
		// Clamped to RETENTION_MIN..RETENTION_MAX. No filter can raise it past the ceiling.
		$out['retention_days'] = max( self::RETENTION_MIN, min( self::RETENTION_MAX, $days ) );

		return $out;
	}
}
