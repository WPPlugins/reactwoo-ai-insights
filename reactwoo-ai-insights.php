<?php
/**
 * Plugin Name:       ReactWoo AI Insights
 * Plugin URI:        https://reactwoo.com/ai-insights/
 * Description:       First-party stats on which pages AI crawlers read and how many human visits arrive from AI assistants. No IP addresses or personal data stored, no external services.
 * Version:           0.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            ReactWoo
 * Author URI:        https://reactwoo.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       reactwoo-ai-insights
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'RWAI_VERSION' ) ) {
	return;
}

define( 'RWAI_VERSION', '0.1.1' );
define( 'RWAI_FILE', __FILE__ );
define( 'RWAI_PATH', plugin_dir_path( __FILE__ ) );
define( 'RWAI_URL', plugin_dir_url( __FILE__ ) );

require_once RWAI_PATH . 'includes/class-rwai-plugin.php';

register_activation_hook( __FILE__, array( 'RWAI_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RWAI_Plugin', 'deactivate' ) );

RWAI_Plugin::boot();
