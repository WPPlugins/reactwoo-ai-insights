<?php
/**
 * Validation for the public beacon endpoint. Pure PHP so it is unit tested without WordPress.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The browser sends only what the server needs to classify a visit: the referrer, utm_source, the page's post ID
 * and a page context. Nothing is trusted: every field is type-checked and length-capped, and the assistant is
 * decided by the server's classifier, never by the client.
 */
final class RWAI_Beacon_Validator {

	public const MAX_BODY     = 1024;
	public const MAX_REFERRER = 300;
	public const MAX_UTM      = 100;

	public const CONTEXTS = array( 'singular', 'home', 'archive', 'search', '404', 'other' );

	/**
	 * Validate a decoded JSON payload.
	 *
	 * @param mixed $payload Decoded JSON.
	 * @return array{referrer: string, utm: string, pid: int, ctx: string}|null Null when invalid.
	 */
	public static function validate( $payload ) {
		if ( ! is_array( $payload ) || array() === $payload || array_keys( $payload ) === range( 0, count( $payload ) - 1 ) ) {
			return null;
		}

		$referrer = self::text( $payload['r'] ?? '', self::MAX_REFERRER );
		$utm      = self::text( $payload['u'] ?? '', self::MAX_UTM );
		if ( null === $referrer || null === $utm ) {
			return null;
		}
		// A beacon with nothing to classify has no reason to exist.
		if ( '' === $referrer && '' === $utm ) {
			return null;
		}

		$pid = $payload['pid'] ?? 0;
		if ( is_string( $pid ) && 1 === preg_match( '/^[0-9]{1,12}$/', $pid ) ) {
			$pid = (int) $pid;
		}
		if ( ! is_int( $pid ) || $pid < 0 || $pid > 999999999999 ) {
			return null;
		}

		$ctx = $payload['x'] ?? 'other';
		if ( ! is_string( $ctx ) || ! in_array( $ctx, self::CONTEXTS, true ) ) {
			return null;
		}
		if ( 'singular' === $ctx && 0 === $pid ) {
			$ctx = 'other';
		}
		if ( 'singular' !== $ctx ) {
			$pid = 0;
		}

		return array(
			'referrer' => $referrer,
			'utm'      => $utm,
			'pid'      => $pid,
			'ctx'      => $ctx,
		);
	}

	/**
	 * A string field: must be a string, within the cap, with no control characters.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum bytes.
	 * @return string|null Trimmed value, or null when invalid.
	 */
	private static function text( $value, $max ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		if ( strlen( $value ) > $max || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return null;
		}
		if ( ! mb_check_encoding( $value, 'UTF-8' ) ) {
			return null;
		}
		return trim( $value );
	}

	/**
	 * Same-site check on request headers. Browsers always send Origin on a POST, so a request with neither
	 * Origin nor Sec-Fetch-Site is not a browser beacon. This reduces noise; it is not authentication.
	 *
	 * @param string|null $origin         Origin header.
	 * @param string|null $sec_fetch_site Sec-Fetch-Site header.
	 * @param string      $home_host      This site's host (no port).
	 * @return bool
	 */
	public static function origin_allowed( $origin, $sec_fetch_site, $home_host ) {
		$sfs = is_string( $sec_fetch_site ) ? strtolower( trim( $sec_fetch_site ) ) : '';
		if ( '' !== $sfs && 'same-origin' !== $sfs ) {
			return false;
		}
		$origin = is_string( $origin ) ? trim( $origin ) : '';
		if ( '' !== $origin ) {
			$host = wp_parse_url( $origin, PHP_URL_HOST );
			if ( ! is_string( $host ) || strtolower( rtrim( $host, '.' ) ) !== strtolower( $home_host ) ) {
				return false;
			}
			return true;
		}
		return 'same-origin' === $sfs;
	}

	/**
	 * Hash that identifies a client for rate limiting only. It lives in a 60-second cache entry, never in the
	 * database, and it changes every day because the day is part of the key.
	 *
	 * @param string $ip     Client IP.
	 * @param string $secret Site secret.
	 * @param string $day    Y-m-d.
	 * @return string 16 hex characters.
	 */
	public static function client_key( $ip, $secret, $day ) {
		return substr( hash_hmac( 'sha256', $ip, $secret . '|' . $day ), 0, 16 );
	}
}
