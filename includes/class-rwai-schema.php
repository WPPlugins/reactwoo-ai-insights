<?php
/**
 * Database schema: one table of daily aggregates.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates, upgrades and drops the aggregate table. No IP addresses, user agents or personal data are stored.
 */
final class RWAI_Schema {

	public const DB_VERSION        = '1';
	public const DB_VERSION_OPTION = 'rwai_db_version';
	public const TABLE_SUFFIX      = 'rwai_daily';

	/**
	 * Full table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * CREATE TABLE statement in the shape dbDelta() expects.
	 *
	 * Row key: day, kind (crawler or referral), agent (crawler key or assistant key), via, post_id, path_hash.
	 * `path` holds a context label for non-post requests such as "/", "(archive)" or "(404)", never a raw URL,
	 * so the number of rows is bounded by the site's content.
	 *
	 * @param string $table           Table name.
	 * @param string $charset_collate Charset and collation clause.
	 * @return string
	 */
	public static function create_sql( $table, $charset_collate ) {
		return "CREATE TABLE {$table} (
  day date NOT NULL,
  kind varchar(10) NOT NULL,
  agent varchar(64) NOT NULL,
  assistant varchar(32) NOT NULL,
  via varchar(12) NOT NULL DEFAULT '',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  path_hash char(32) NOT NULL,
  path varchar(255) NOT NULL DEFAULT '',
  purpose varchar(16) NOT NULL DEFAULT '',
  hits int(10) unsigned NOT NULL DEFAULT 0,
  last_seen datetime NOT NULL,
  PRIMARY KEY  (day,kind,agent,via,post_id,path_hash),
  KEY kind_day (kind,day)
) {$charset_collate};";
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::create_sql( self::table(), $wpdb->get_charset_collate() ) );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Install when the stored version is older than the code. Cheap: one autoloaded option read.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Drop the table and version option for the current site.
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;
		// Table name is built from $wpdb->prefix and a constant; no user input.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SchemaChange
		delete_option( self::DB_VERSION_OPTION );
	}
}
