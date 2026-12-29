<?php
/**
 * Plugin bootstrap.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads classes and wires hooks. No work happens on a normal front-end request beyond adding hooks.
 */
final class RWAI_Plugin {

	/**
	 * Load the vendored detection library and plugin classes, then register hooks.
	 *
	 * @return void
	 */
	public static function boot() {
		require_once RWAI_PATH . 'includes/vendor/ai-detect/autoload.php';
		require_once RWAI_PATH . 'includes/class-rwai-settings.php';
		require_once RWAI_PATH . 'includes/class-rwai-schema.php';
		require_once RWAI_PATH . 'includes/class-rwai-store.php';
		require_once RWAI_PATH . 'includes/class-rwai-logger.php';
		require_once RWAI_PATH . 'includes/class-rwai-retention.php';
		require_once RWAI_PATH . 'includes/class-rwai-beacon-validator.php';
		require_once RWAI_PATH . 'includes/class-rwai-rate-limiter.php';
		require_once RWAI_PATH . 'includes/class-rwai-beacon.php';

		RWAI_Logger::init();
		RWAI_Retention::init();
		RWAI_Beacon::init();

		// Create or upgrade the table lazily so network-activated and updated sites need no activation hook.
		add_action( 'admin_init', array( 'RWAI_Schema', 'maybe_upgrade' ) );

		if ( is_admin() ) {
			require_once RWAI_PATH . 'includes/class-rwai-report.php';
			require_once RWAI_PATH . 'includes/class-rwai-robots.php';
			require_once RWAI_PATH . 'includes/class-rwai-csv.php';
			require_once RWAI_PATH . 'includes/class-rwai-admin-ui.php';
			require_once RWAI_PATH . 'includes/class-rwai-admin-dashboard.php';
			require_once RWAI_PATH . 'includes/class-rwai-admin-robots.php';
			require_once RWAI_PATH . 'includes/class-rwai-admin-settings.php';
			require_once RWAI_PATH . 'includes/class-rwai-privacy.php';
			RWAI_Privacy::init();
			RWAI_Admin_UI::init();
			RWAI_Admin_Dashboard::init();
			RWAI_Admin_Robots::init();
			RWAI_Admin_Settings::init();
		}

		/**
		 * Fires after the plugin has registered its core hooks. Feature classes attach here.
		 */
		do_action( 'rwai_loaded' );
	}

	/**
	 * Activation: create the table and default settings.
	 *
	 * @return void
	 */
	public static function activate() {
		require_once RWAI_PATH . 'includes/class-rwai-settings.php';
		require_once RWAI_PATH . 'includes/class-rwai-schema.php';
		RWAI_Schema::install();
		RWAI_Settings::ensure_defaults();
		/**
		 * Fires on activation after the table exists.
		 */
		do_action( 'rwai_activated' );
	}

	/**
	 * Deactivation: stop scheduled work. Data and settings are kept.
	 *
	 * @return void
	 */
	public static function deactivate() {
		/**
		 * Fires on deactivation.
		 */
		do_action( 'rwai_deactivated' );
	}

}
