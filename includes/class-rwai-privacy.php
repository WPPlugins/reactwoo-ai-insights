<?php
/**
 * Suggested privacy-policy text for the WordPress privacy policy guide.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the suggested text. Nothing personal is stored, so no exporter or eraser is registered.
 */
class RWAI_Privacy {

	/**
	 * Hook the policy guide.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );
	}

	/**
	 * Suggested text, as a plain HTML string.
	 *
	 * @return string
	 */
	public static function policy_text() {
		$text  = '<h2>' . esc_html__( 'AI traffic statistics', 'reactwoo-ai-insights' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'This site counts, per page and per day, how often known AI crawlers request a page and, if the site owner turned it on, how many visits arrive from an AI assistant. Only daily totals are kept: a date, the name of the crawler or assistant that was matched, the page, and a count. No IP address, cookie, full user-agent string, query string or user ID is stored, and no data is sent to another service.', 'reactwoo-ai-insights' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If the page script is enabled, the visitor\'s browser sends the referrer and the utm_source of the visit to this site once per tab session, and remembers that it did so in the tab\'s session storage. Visitors who send Global Privacy Control are not counted unless the site owner changed that setting.', 'reactwoo-ai-insights' ) . '</p>';
		return $text;
	}

	/**
	 * Add the suggested text.
	 *
	 * @return void
	 */
	public static function add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'ReactWoo AI Insights', wp_kses_post( wpautop( self::policy_text(), false ) ) );
	}
}
