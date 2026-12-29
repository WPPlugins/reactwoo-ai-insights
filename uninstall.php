<?php
/**
 * Uninstall: remove the data table, options, scheduled events and transients unless the owner chose to keep data.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean one site.
 *
 * @return void
 */
function rwai_uninstall_site() {
	global $wpdb;

	$settings  = get_option( 'rwai_settings', array() );
	$keep_data = is_array( $settings ) && ! empty( $settings['keep_data'] );

	wp_clear_scheduled_hook( 'rwai_purge' );

	// Rate-limit transients (and their timeouts) are always safe to remove.
	$like_a = $wpdb->esc_like( '_transient_rwai_' ) . '%';
	$like_b = $wpdb->esc_like( '_transient_timeout_rwai_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like_a, $like_b ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( $keep_data ) {
		return;
	}

	$table = $wpdb->prefix . 'rwai_daily';
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SchemaChange
	delete_option( 'rwai_settings' );
	delete_option( 'rwai_db_version' );
	delete_option( 'rwai_demo_data' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $rwai_site_id ) {
		switch_to_blog( (int) $rwai_site_id );
		rwai_uninstall_site();
		restore_current_blog();
	}
} else {
	rwai_uninstall_site();
}
