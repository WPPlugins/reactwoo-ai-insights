<?php
/**
 * Server-side logger for AI crawler hits and (when the script is off) AI-referred visits.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ReactWoo\AiInsights\Vendor\AiDetect\Detector;

/**
 * Hot-path rules: only requests that match an AI signal do anything. Every other request costs one regex
 * and two string checks, and zero database queries. Matching requests queue a row; `RWAI_Store` writes it with a
 * single upsert at shutdown.
 *
 * Coverage: this only sees requests that reach PHP. A full-page cache serves hits without running WordPress, so
 * counts here are "PHP-visible hits only". The dashboard says so.
 */
final class RWAI_Logger {

	/**
	 * Hook the capture. Front end only, early, after redirects have run.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'capture' ), 1 );
	}

	/**
	 * Decide what to log for one request. Pure: no WordPress calls, so it is fully unit tested.
	 *
	 * @param array<string, mixed> $env {
	 *     @type string $method     HTTP method.
	 *     @type string $ua         User-Agent (used for classification only, never stored).
	 *     @type string $referrer   Referer header (classification only, never stored).
	 *     @type string $utm_source utm_source query value.
	 *     @type string $home_host  Host of this site, to ignore internal navigation.
	 *     @type bool   $beacon     Whether the script is on (it then owns human referral counts).
	 *     @type int    $post_id    Queried post ID, or 0.
	 *     @type string $label      Context label when there is no post.
	 * }
	 * @return array<int, array<string, mixed>> Rows for RWAI_Store::add().
	 */
	public static function decide( array $env ) {
		if ( 'GET' !== ( $env['method'] ?? '' ) ) {
			return array();
		}
		$post_id = isset( $env['post_id'] ) ? max( 0, (int) $env['post_id'] ) : 0;
		$label   = isset( $env['label'] ) ? (string) $env['label'] : '(other)';

		$crawler = Detector::classify_user_agent( isset( $env['ua'] ) ? (string) $env['ua'] : '' );
		if ( null !== $crawler ) {
			return array(
				array(
					'kind'      => 'crawler',
					'agent'     => $crawler->key,
					'assistant' => $crawler->assistant,
					'via'       => '',
					'purpose'   => $crawler->purpose,
					'post_id'   => $post_id,
					'label'     => $label,
				),
			);
		}

		if ( ! empty( $env['beacon'] ) ) {
			return array();
		}

		$referrer = isset( $env['referrer'] ) ? (string) $env['referrer'] : '';
		$utm      = isset( $env['utm_source'] ) ? (string) $env['utm_source'] : '';
		if ( '' === $referrer && '' === $utm ) {
			return array();
		}
		if ( self::is_internal_referrer( $referrer, isset( $env['home_host'] ) ? (string) $env['home_host'] : '' ) ) {
			return array();
		}

		$match = Detector::classify_referral( $referrer, $utm );
		if ( null === $match ) {
			return array();
		}
		return array(
			array(
				'kind'      => 'referral',
				'agent'     => $match->assistant,
				'assistant' => $match->assistant,
				'via'       => $match->via,
				'purpose'   => '',
				'post_id'   => $post_id,
				'label'     => $label,
			),
		);
	}

	/**
	 * True when the Referer is this site (internal navigation, not an arrival).
	 *
	 * @param string $referrer  Referer header.
	 * @param string $home_host This site's host.
	 * @return bool
	 */
	public static function is_internal_referrer( $referrer, $home_host ) {
		if ( '' === $referrer || '' === $home_host ) {
			return false;
		}
		$host = wp_parse_url( $referrer, PHP_URL_HOST );
		return is_string( $host ) && strtolower( rtrim( $host, '.' ) ) === strtolower( $home_host );
	}

	/**
	 * Map WordPress query state to a post ID or a fixed context label. Pure.
	 *
	 * Returns null for requests that are not content reads (robots.txt, sitemaps, previews, embeds).
	 *
	 * @param array<string, mixed> $q Flags: preview, robots, sitemap, embed, trackback, feed, search, not_found, singular, post_id, front_or_home, archive.
	 * @return array{post_id: int, label: string}|null
	 */
	public static function resolve_context( array $q ) {
		foreach ( array( 'preview', 'robots', 'sitemap', 'embed', 'trackback' ) as $skip ) {
			if ( ! empty( $q[ $skip ] ) ) {
				return null;
			}
		}
		if ( ! empty( $q['feed'] ) ) {
			return array( 'post_id' => 0, 'label' => '(feed)' );
		}
		if ( ! empty( $q['search'] ) ) {
			return array( 'post_id' => 0, 'label' => '(search)' );
		}
		if ( ! empty( $q['not_found'] ) ) {
			return array( 'post_id' => 0, 'label' => '(404)' );
		}
		if ( ! empty( $q['singular'] ) && ! empty( $q['post_id'] ) ) {
			return array( 'post_id' => (int) $q['post_id'], 'label' => '' );
		}
		if ( ! empty( $q['front_or_home'] ) ) {
			return array( 'post_id' => 0, 'label' => '/' );
		}
		if ( ! empty( $q['archive'] ) ) {
			return array( 'post_id' => 0, 'label' => '(archive)' );
		}
		return array( 'post_id' => 0, 'label' => '(other)' );
	}

	/**
	 * `template_redirect` callback.
	 *
	 * @return void
	 */
	public static function capture() {
		// Cheapest checks first. Admin and non-GET requests never reach the classifier.
		if ( is_admin() || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only analytics, no state change.
		$utm = ( isset( $_GET['utm_source'] ) && is_string( $_GET['utm_source'] ) ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : '';

		if ( '' === $ua && '' === $referrer && '' === $utm ) {
			return;
		}

		$settings = RWAI_Settings::all();
		$home     = wp_parse_url( home_url(), PHP_URL_HOST );

		$rows = self::decide(
			array(
				'method'     => 'GET',
				'ua'         => $ua,
				'referrer'   => $referrer,
				'utm_source' => $utm,
				'home_host'  => is_string( $home ) ? $home : '',
				'beacon'     => ! empty( $settings['beacon_enabled'] ),
				'post_id'    => 0,
				'label'      => '(other)',
			)
		);
		if ( array() === $rows ) {
			return;
		}

		// A row exists, so this is an AI hit. Only now do the heavier checks.
		if ( ! empty( $settings['exclude_editors'] ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( ! empty( $settings['respect_gpc'] ) && isset( $_SERVER['HTTP_SEC_GPC'] ) && '1' === $_SERVER['HTTP_SEC_GPC'] && 'referral' === $rows[0]['kind'] ) {
			return;
		}

		$ctx = self::resolve_context(
			array(
				'preview'       => is_preview(),
				'robots'        => is_robots(),
				'sitemap'       => '' !== (string) get_query_var( 'sitemap' ) || '' !== (string) get_query_var( 'sitemap-stylesheet' ),
				'embed'         => is_embed(),
				'trackback'     => is_trackback(),
				'feed'          => is_feed(),
				'search'        => is_search(),
				'not_found'     => is_404(),
				'singular'      => is_singular(),
				'post_id'       => is_singular() ? (int) get_queried_object_id() : 0,
				'front_or_home' => is_front_page() || is_home(),
				'archive'       => is_archive(),
			)
		);
		if ( null === $ctx ) {
			return;
		}

		/**
		 * Veto or adjust what is logged for this request.
		 *
		 * @param array<int, array<string, mixed>> $rows Rows about to be queued.
		 */
		$rows = apply_filters( 'rwai_log_rows', $rows );
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row['post_id'] = $ctx['post_id'];
			$row['label']   = $ctx['label'];
			RWAI_Store::add( $row );
		}
	}
}
