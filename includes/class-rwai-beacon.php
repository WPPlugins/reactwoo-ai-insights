<?php
/**
 * Opt-in JS beacon and its public REST endpoint for human AI-referral visits.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ReactWoo\AiInsights\Vendor\AiDetect\Detector;

/**
 * Script enqueue and `POST /wp-json/reactwoo-ai-insights/v1/hit`.
 *
 * The endpoint has to be public: a nonce cannot be valid on a cached page. It is defended instead by strict
 * validation, same-site checks, a per-client and a global rate limit (no IP stored), a crawler-UA drop, a
 * server-side classifier (the client never names the assistant) and a bounded row key.
 * The resulting number is first-party and unauthenticated: anyone can inflate it within the rate limits.
 */
final class RWAI_Beacon {

	public const REST_NAMESPACE = 'reactwoo-ai-insights/v1';
	public const REST_ROUTE     = '/hit';

	/**
	 * Hook the script and the route.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * Enqueue the script on public content pages when the owner enabled it.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$settings = RWAI_Settings::all();
		if ( empty( $settings['beacon_enabled'] ) ) {
			return;
		}
		if ( ! empty( $settings['exclude_editors'] ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}
		$ctx = self::page_context();
		if ( null === $ctx ) {
			return;
		}

		wp_enqueue_script(
			'rwai-beacon',
			RWAI_URL . 'assets/js/rwai-beacon.js',
			array(),
			RWAI_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			'rwai-beacon',
			'window.rwaiBeacon=' . wp_json_encode(
				array(
					'url' => esc_url_raw( rest_url( self::REST_NAMESPACE . self::REST_ROUTE ) ),
					'pid' => $ctx['pid'],
					'ctx' => $ctx['ctx'],
					'gpc' => ! empty( $settings['respect_gpc'] ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Post ID and context of the page being rendered, or null for pages that are not counted.
	 *
	 * @return array{pid: int, ctx: string}|null
	 */
	public static function page_context() {
		if ( is_preview() || is_embed() || is_robots() || is_feed() || is_trackback() ) {
			return null;
		}
		if ( is_404() ) {
			return array( 'pid' => 0, 'ctx' => '404' );
		}
		if ( is_search() ) {
			return array( 'pid' => 0, 'ctx' => 'search' );
		}
		if ( is_singular() ) {
			$id = (int) get_queried_object_id();
			return $id > 0 ? array( 'pid' => $id, 'ctx' => 'singular' ) : array( 'pid' => 0, 'ctx' => 'other' );
		}
		if ( is_front_page() || is_home() ) {
			return array( 'pid' => 0, 'ctx' => 'home' );
		}
		if ( is_archive() ) {
			return array( 'pid' => 0, 'ctx' => 'archive' );
		}
		return array( 'pid' => 0, 'ctx' => 'other' );
	}

	/**
	 * Context label stored in the table for a beacon context.
	 *
	 * @param string $ctx Beacon context.
	 * @return string
	 */
	public static function label_for_context( $ctx ) {
		$map = array(
			'home'    => '/',
			'archive' => '(archive)',
			'search'  => '(search)',
			'404'     => '(404)',
		);
		return isset( $map[ $ctx ] ) ? $map[ $ctx ] : '(other)';
	}

	/**
	 * Register the public route.
	 *
	 * @return void
	 */
	public static function register_route() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle' ),
				// Public by necessity (see class comment). Every real check happens in handle().
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle one beacon.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( $request ) {
		$settings = RWAI_Settings::all();
		if ( empty( $settings['beacon_enabled'] ) ) {
			return self::done();
		}

		$content_type = $request->get_content_type();
		if ( ! is_array( $content_type ) || 'application/json' !== strtolower( (string) $content_type['value'] ) ) {
			return self::error( 'rwai_unsupported_media_type', 415 );
		}
		if ( strlen( (string) $request->get_body() ) > RWAI_Beacon_Validator::MAX_BODY ) {
			return self::error( 'rwai_payload_too_large', 413 );
		}

		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$home_host = is_string( $home_host ) ? $home_host : '';
		if ( ! RWAI_Beacon_Validator::origin_allowed( $request->get_header( 'origin' ), $request->get_header( 'sec_fetch_site' ), $home_host ) ) {
			return self::error( 'rwai_forbidden', 403 );
		}

		if ( ! empty( $settings['respect_gpc'] ) && '1' === trim( (string) $request->get_header( 'sec_gpc' ) ) ) {
			return self::done();
		}

		// Bots do not run JavaScript. A crawler User-Agent here is a spoof or a headless fetch; do not count it as human.
		if ( null !== Detector::classify_user_agent( (string) $request->get_header( 'user_agent' ) ) ) {
			return self::done();
		}

		$limit = self::rate_limit();
		if ( ! $limit['allowed'] ) {
			$response = new WP_REST_Response( array( 'code' => 'rwai_rate_limited' ), 429 );
			$response->header( 'Retry-After', (string) $limit['retry_after'] );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}

		$clean = RWAI_Beacon_Validator::validate( $request->get_json_params() );
		if ( null === $clean ) {
			return self::error( 'rwai_invalid_payload', 400 );
		}

		if ( RWAI_Logger::is_internal_referrer( $clean['referrer'], $home_host ) ) {
			return self::done();
		}
		$match = Detector::classify_referral( $clean['referrer'], $clean['utm'] );
		if ( null === $match ) {
			return self::done();
		}

		$post_id = 0;
		$label   = self::label_for_context( $clean['ctx'] );
		if ( 'singular' === $clean['ctx'] && self::is_public_post( $clean['pid'] ) ) {
			$post_id = $clean['pid'];
			$label   = '';
		} elseif ( 'singular' === $clean['ctx'] ) {
			$label = '(other)';
		}

		RWAI_Store::add(
			array(
				'kind'      => 'referral',
				'agent'     => $match->assistant,
				'assistant' => $match->assistant,
				'via'       => 'beacon',
				'purpose'   => '',
				'post_id'   => $post_id,
				'label'     => $label,
			)
		);
		return self::done();
	}

	/**
	 * Apply the rate limits. Limits are filterable for busy sites.
	 *
	 * @return array{allowed: bool, retry_after: int, scope: string}
	 */
	public static function rate_limit() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * The address used only to derive a short-lived rate-limit key. Behind a CDN or proxy, return the real client
		 * address here (for example from CF-Connecting-IP). It is hashed and never stored.
		 *
		 * @param string $ip Client IP.
		 */
		$ip      = (string) apply_filters( 'rwai_client_ip', $ip );
		$limits  = apply_filters(
			'rwai_rate_limits',
			array(
				'per_client' => 60,
				'global'     => 600,
			)
		);
		$limiter = new RWAI_Rate_Limiter(
			new RWAI_WP_Counter_Store(),
			isset( $limits['per_client'] ) ? (int) $limits['per_client'] : 60,
			isset( $limits['global'] ) ? (int) $limits['global'] : 600
		);
		return $limiter->hit( RWAI_Beacon_Validator::client_key( $ip, wp_salt( 'auth' ), gmdate( 'Y-m-d' ) ), time() );
	}

	/**
	 * Whether a post ID is a published, publicly viewable post. Anything else is stored as "(other)".
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_public_post( $post_id ) {
		if ( $post_id <= 0 ) {
			return false;
		}
		$type = get_post_type( $post_id );
		return false !== $type && 'publish' === get_post_status( $post_id ) && is_post_type_viewable( $type );
	}

	/**
	 * Empty success response that must never be cached.
	 *
	 * @return WP_REST_Response
	 */
	private static function done() {
		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Error response (the browser ignores it; the status code is for tests and monitoring).
	 *
	 * @param string $code   Error code.
	 * @param int    $status HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $status ) {
		return new WP_Error( $code, $code, array( 'status' => $status ) );
	}
}
