<?php
/**
 * Read-only robots.txt policy display for AI crawler tokens.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses robots.txt text and reports the policy for named tokens. The plugin never edits robots.txt.
 */
final class RWAI_Robots {

	public const MAX_BYTES = 102400;

	/**
	 * Parse robots.txt into groups. Pure.
	 *
	 * @param string $text robots.txt contents.
	 * @return array<string, array{allow: string[], disallow: string[]}> Keyed by lowercase user-agent token.
	 */
	public static function parse( $text ) {
		$groups  = array();
		$current = array();
		$in_rules = false;
		foreach ( preg_split( '/\r\n|\r|\n/', substr( (string) $text, 0, self::MAX_BYTES ) ) as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field                 = strtolower( $field );
			if ( 'user-agent' === $field ) {
				if ( $in_rules ) {
					$current  = array();
					$in_rules = false;
				}
				$token = strtolower( $value );
				if ( '' === $token ) {
					continue;
				}
				$current[] = $token;
				if ( ! isset( $groups[ $token ] ) ) {
					$groups[ $token ] = array(
						'allow'    => array(),
						'disallow' => array(),
					);
				}
				continue;
			}
			if ( ( 'allow' === $field || 'disallow' === $field ) && array() !== $current ) {
				$in_rules = true;
				foreach ( $current as $token ) {
					$groups[ $token ][ $field ][] = $value;
				}
			}
		}
		return $groups;
	}

	/**
	 * Policy for a token. Pure.
	 *
	 * Status is one of `blocked` (whole site disallowed), `partial` (some paths disallowed), `allowed`.
	 * Source is `specific` (a group names the token), `default` (inherits the `*` group) or `none`.
	 *
	 * @param array<string, array{allow: string[], disallow: string[]}> $groups Output of parse().
	 * @param string                                                    $token  Product token, any case.
	 * @return array{status: string, source: string}
	 */
	public static function policy_for( array $groups, $token ) {
		$key    = strtolower( (string) $token );
		$source = 'specific';
		if ( isset( $groups[ $key ] ) ) {
			$group = $groups[ $key ];
		} elseif ( isset( $groups['*'] ) ) {
			$group  = $groups['*'];
			$source = 'default';
		} else {
			return array(
				'status' => 'allowed',
				'source' => 'none',
			);
		}
		$disallow = array_values( array_filter( $group['disallow'], static fn( $v ) => '' !== $v ) );
		if ( in_array( '/', $disallow, true ) && ! in_array( '/', $group['allow'], true ) ) {
			return array(
				'status' => 'blocked',
				'source' => $source,
			);
		}
		return array(
			'status' => array() === $disallow ? 'allowed' : 'partial',
			'source' => $source,
		);
	}

	/**
	 * Policy for a token plus a flag for the WordPress default.
	 *
	 * `wp_admin_only` is true when the only thing the applicable group restricts is the WordPress admin area
	 * (`Disallow: <path>/wp-admin/`, optionally with `Allow: <path>/wp-admin/admin-ajax.php`). The dashboard shows that as
	 * "Allowed (except wp-admin)" instead of "Partly blocked", because the front end is open to the crawler. Pure.
	 *
	 * @param array<string, array{allow: string[], disallow: string[]}> $groups Output of parse().
	 * @param string                                                    $token  Product token, any case.
	 * @return array{status: string, source: string, wp_admin_only: bool}
	 */
	public static function policy_detail( array $groups, $token ) {
		$p     = self::policy_for( $groups, $token );
		$p['wp_admin_only'] = false;
		if ( 'partial' !== $p['status'] ) {
			return $p;
		}
		$key   = strtolower( (string) $token );
		$group = isset( $groups[ $key ] ) ? $groups[ $key ] : ( $groups['*'] ?? null );
		if ( null === $group ) {
			return $p;
		}
		$disallow = array_values( array_filter( $group['disallow'], static fn( $v ) => '' !== $v ) );
		if ( 1 !== count( $disallow ) || ! self::is_wp_admin_path( $disallow[0] ) ) {
			return $p;
		}
		foreach ( $group['allow'] as $allow ) {
			if ( '' !== $allow && ! self::is_wp_admin_path( $allow ) ) {
				return $p; // An extra Allow elsewhere means the group is doing something other than the WordPress default.
			}
		}
		$p['wp_admin_only'] = true;
		return $p;
	}

	/**
	 * Whether a robots.txt path is the WordPress admin area (or its AJAX endpoint), with an optional sub-directory prefix.
	 *
	 * @param string $path Path from a Disallow or Allow line.
	 * @return bool
	 */
	private static function is_wp_admin_path( $path ) {
		return 1 === preg_match( '#^(?:/[A-Za-z0-9._~-]+)*/wp-admin/(?:admin-ajax\.php)?$#', (string) $path );
	}

	/**
	 * The robots.txt a visitor would receive: a physical file when present, otherwise what WordPress generates.
	 * Reads local state only; it does not request the site over HTTP.
	 *
	 * @return array{text: string, source: string} Source is `file` or `virtual`.
	 */
	public static function current_text() {
		$file = ABSPATH . 'robots.txt';
		if ( is_readable( $file ) && is_file( $file ) ) {
			$text = file_get_contents( $file, false, null, 0, self::MAX_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, not a URL.
			return array(
				'text'   => is_string( $text ) ? $text : '',
				'source' => 'file',
			);
		}
		$public = '0' !== (string) get_option( 'blog_public' );
		$output = "User-agent: *\n";
		if ( $public ) {
			$path    = (string) wp_parse_url( site_url(), PHP_URL_PATH );
			$output .= 'Disallow: ' . $path . "/wp-admin/\n";
			$output .= 'Allow: ' . $path . "/wp-admin/admin-ajax.php\n";
		} else {
			$output .= "Disallow: /\n";
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, applied to mirror what do_robots() serves.
		$output = (string) apply_filters( 'robots_txt', $output, $public );
		return array(
			'text'   => $output,
			'source' => 'virtual',
		);
	}
}
