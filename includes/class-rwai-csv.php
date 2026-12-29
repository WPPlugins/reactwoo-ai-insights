<?php
/**
 * CSV building with spreadsheet formula-injection protection.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure CSV helpers. Page titles are site content and could begin with `=`, `+`, `-` or `@`, which spreadsheets
 * execute as formulas. Such cells are prefixed with an apostrophe.
 */
final class RWAI_Csv {

	public const HEADER = array( 'date', 'kind', 'assistant', 'agent', 'purpose', 'via', 'page', 'post_id', 'counts_as_ai', 'hits' );

	/**
	 * Neutralise a cell. Pure.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function cell( $value ) {
		$s = (string) $value;
		if ( '' !== $s && 1 === preg_match( '/^[=+\-@\t\r]/', $s ) ) {
			$s = "'" . $s;
		}
		return $s;
	}

	/**
	 * One CSV line (RFC 4180 quoting) with a trailing CRLF. Pure.
	 *
	 * @param array<int, mixed> $cells Cells.
	 * @return string
	 */
	public static function line( array $cells ) {
		$out = array();
		foreach ( $cells as $cell ) {
			$s     = self::cell( $cell );
			$out[] = ( false !== strpbrk( $s, "\",\r\n" ) ) ? '"' . str_replace( '"', '""', $s ) . '"' : $s;
		}
		return implode( ',', $out ) . "\r\n";
	}

	/**
	 * Safe download filename for a window. Pure.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return string
	 */
	public static function filename( $start, $end ) {
		$ok = static fn( $d ) => 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $d ) ? $d : 'unknown';
		return 'ai-insights-' . $ok( $start ) . '-to-' . $ok( $end ) . '.csv';
	}
}
