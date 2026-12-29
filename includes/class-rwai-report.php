<?php
/**
 * Read side: the numbers behind the dashboard, the CSV and (later) the monthly report.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ReactWoo\AiInsights\Vendor\AiDetect\Catalogue;

/**
 * Pure helpers (ranges, series, sparkline, labels) plus three small queries. Queries read the daily table only.
 */
final class RWAI_Report {

	/** Selectable windows. The longest matches the retention ceiling: older daily totals are not kept. */
	public const RANGES        = array( 7, 30, 90 );
	public const DEFAULT_RANGE = 30;

	/**
	 * Whitelist a requested range.
	 *
	 * @param mixed $value Raw value (for example from the query string).
	 * @return int Days.
	 */
	public static function sanitize_range( $value ) {
		$days = ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) ? (int) $value : 0;
		return in_array( $days, self::RANGES, true ) ? $days : self::DEFAULT_RANGE;
	}

	/**
	 * First and last day of a window ending today, inclusive. Pure.
	 * The window is never longer than the retention ceiling (RWAI_Settings::RETENTION_MAX).
	 *
	 * @param int    $days  Window length.
	 * @param string $today Y-m-d.
	 * @return array{0: string, 1: string} Start and end, Y-m-d.
	 */
	public static function window( $days, $today ) {
		$days  = max( 1, min( RWAI_Settings::RETENTION_MAX, (int) $days ) );
		$end   = new DateTimeImmutable( $today . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		$start = $end->modify( '-' . ( $days - 1 ) . ' days' );
		return array( $start->format( 'Y-m-d' ), $end->format( 'Y-m-d' ) );
	}

	/**
	 * One integer per day in the window, zero where there is no row. Pure.
	 *
	 * @param array<string, int|string> $by_day Hits keyed by Y-m-d.
	 * @param string                    $start  Y-m-d.
	 * @param int                       $days   Window length.
	 * @return int[]
	 */
	public static function series( array $by_day, $start, $days ) {
		$out = array();
		$d   = new DateTimeImmutable( $start . ' 00:00:00', new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < max( 1, (int) $days ); $i++ ) {
			$key   = $d->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
			$out[] = isset( $by_day[ $key ] ) ? (int) $by_day[ $key ] : 0;
		}
		return $out;
	}

	/**
	 * Inline SVG bar sparkline. Numbers only, so it is safe to print after wp_kses with the allow-list below. Pure.
	 *
	 * With $max_bar above zero, bars are capped at that width and the gaps widen so the bars still span $width
	 * (a 7-day chart then looks like a sparse 30-day one instead of seven fat blocks).
	 *
	 * @param int[]  $values  Daily values.
	 * @param string $label   Accessible label.
	 * @param int    $width   Width in px.
	 * @param int    $height  Height in px.
	 * @param int    $gap     Gap between bars in px.
	 * @param int    $max_bar Widest bar in px; 0 for no cap.
	 * @return string
	 */
	public static function sparkline( array $values, $label, $width = 180, $height = 36, $gap = 1, $max_bar = 0 ) {
		$n    = max( 1, count( $values ) );
		$max  = max( 1, (int) max( array_merge( array( 0 ), array_map( 'intval', $values ) ) ) );
		$gap  = max( 0, (int) $gap );
		$bw   = max( 1, (int) floor( ( $width - ( $n - 1 ) * $gap ) / $n ) );
		$step = $bw + $gap;
		if ( (int) $max_bar > 0 && $bw > (int) $max_bar ) {
			$bw   = max( 1, (int) $max_bar );
			$step = $n > 1 ? ( $width - $bw ) / ( $n - 1 ) : 0;
		}
		$svg = '<svg class="rwai-spark" width="' . (int) $width . '" height="' . (int) $height . '" viewBox="0 0 ' . (int) $width . ' ' . (int) $height . '" role="img" aria-label="' . rwai_esc_attr_fallback( $label ) . '" focusable="false">';
		foreach ( array_values( $values ) as $i => $v ) {
			$v    = max( 0, (int) $v );
			$h    = $v > 0 ? max( 2, (int) round( $v / $max * $height ) ) : 1; // A 1px stub keeps empty days visible.
			$svg .= '<rect x="' . (int) round( $i * $step ) . '" y="' . (int) ( $height - $h ) . '" width="' . (int) $bw . '" height="' . (int) $h . '"/>';
		}
		return $svg . '</svg>';
	}

	/**
	 * Allowed tags for printing sparkline() output through wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_allowed_html() {
		return array(
			'svg'  => array(
				'class'       => true,
				'width'       => true,
				'height'      => true,
				'viewbox'     => true,
				'role'        => true,
				'aria-label'  => true,
				'focusable'   => true,
			),
			'rect' => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
			),
		);
	}

	/**
	 * Crawler keys that count as "AI reads" (ai_dedicated in the catalogue).
	 *
	 * @return string[]
	 */
	public static function ai_crawler_keys() {
		$keys = array();
		foreach ( Catalogue::crawlers() as $key => $entry ) {
			if ( ! empty( $entry['ai_dedicated'] ) ) {
				$keys[] = (string) $key;
			}
		}
		return $keys;
	}

	/**
	 * Display label for a context label stored when there is no post. Pure.
	 *
	 * @param string $path Stored path/label.
	 * @return string
	 */
	public static function context_title( $path ) {
		$map = array(
			'/'         => 'Home (posts page)',
			'(archive)' => 'Archives',
			'(search)'  => 'Search results',
			'(404)'     => 'Not found (404)',
			'(feed)'    => 'Feeds',
			'(other)'   => 'Other pages',
		);
		return isset( $map[ $path ] ) ? $map[ $path ] : (string) $path;
	}

	/**
	 * SQL fragment and arguments limiting rows to AI-relevant ones: referrals, plus crawlers that are AI-dedicated.
	 *
	 * @return array{0: string, 1: string[]}
	 */
	private static function ai_filter() {
		$keys = self::ai_crawler_keys();
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		return array( "(kind = 'referral' OR (kind = 'crawler' AND agent IN ({$in})))", $keys );
	}

	/**
	 * Daily totals per kind inside the window.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array{crawler: array<string, int>, referral: array<string, int>}
	 */
	public static function totals_by_day( $start, $end ) {
		global $wpdb;
		$t                  = RWAI_Schema::table();
		list( $where, $keys ) = self::ai_filter();
		$sql                = "SELECT day, kind, SUM(hits) AS hits FROM {$t} WHERE day >= %s AND day <= %s AND {$where} GROUP BY day, kind";
		$rows               = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $start, $end ), $keys ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table name; placeholders built from a fixed list.
		$out                = array(
			'crawler'  => array(),
			'referral' => array(),
		);
		foreach ( (array) $rows as $r ) {
			$out[ 'referral' === $r['kind'] ? 'referral' : 'crawler' ][ (string) $r['day'] ] = (int) $r['hits'];
		}
		return $out;
	}

	/**
	 * Reads and visits per assistant inside the window.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array<int, array{assistant: string, label: string, reads: int, visits: int}> Sorted by reads then visits.
	 */
	public static function by_assistant( $start, $end ) {
		global $wpdb;
		$t                  = RWAI_Schema::table();
		list( $where, $keys ) = self::ai_filter();
		$sql                = "SELECT assistant, kind, SUM(hits) AS hits FROM {$t} WHERE day >= %s AND day <= %s AND {$where} GROUP BY assistant, kind";
		$rows               = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $start, $end ), $keys ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table name; placeholders built from a fixed list.
		return self::roll_up_assistants( (array) $rows );
	}

	/**
	 * Merge (assistant, kind, hits) rows into one row per assistant. Pure.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array<int, array{assistant: string, label: string, reads: int, visits: int}>
	 */
	public static function roll_up_assistants( array $rows ) {
		$by = array();
		foreach ( $rows as $r ) {
			$a = (string) ( $r['assistant'] ?? '' );
			if ( '' === $a ) {
				continue;
			}
			if ( ! isset( $by[ $a ] ) ) {
				$by[ $a ] = array(
					'assistant' => $a,
					'label'     => Catalogue::assistant_label( $a ),
					'reads'     => 0,
					'visits'    => 0,
				);
			}
			$field          = 'referral' === ( $r['kind'] ?? '' ) ? 'visits' : 'reads';
			$by[ $a ][ $field ] += (int) ( $r['hits'] ?? 0 );
		}
		$list = array_values( $by );
		usort(
			$list,
			static function ( array $x, array $y ): int {
				return array( $y['reads'], $y['visits'], $x['label'] ) <=> array( $x['reads'], $x['visits'], $y['label'] );
			}
		);
		return $list;
	}

	/**
	 * Hits from general search crawlers (Googlebot, Bingbot, Applebot) that are logged but not counted as AI reads.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return int
	 */
	public static function other_crawler_hits( $start, $end ) {
		global $wpdb;
		$t    = RWAI_Schema::table();
		$keys = self::ai_crawler_keys();
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$sql  = "SELECT SUM(hits) FROM {$t} WHERE day >= %s AND day <= %s AND kind = 'crawler' AND agent NOT IN ({$in})";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( $start, $end ), $keys ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table name; placeholders built from a fixed list.
	}

	/**
	 * Top pages by AI reads (or by AI visits).
	 *
	 * @param string $start  Y-m-d.
	 * @param string $end    Y-m-d.
	 * @param string $sort   `reads` or `visits`.
	 * @param int    $limit  Rows.
	 * @return array<int, array{post_id: int, title: string, url: string, reads: int, visits: int, last_seen: string}>
	 */
	public static function top_pages( $start, $end, $sort = 'reads', $limit = 10 ) {
		global $wpdb;
		$t                  = RWAI_Schema::table();
		list( $where, $keys ) = self::ai_filter();
		$order              = 'visits' === $sort ? 'visit_hits DESC, read_hits DESC' : 'read_hits DESC, visit_hits DESC';
		$having             = 'visits' === $sort ? 'visit_hits > 0' : 'read_hits > 0';
		$sql                = "SELECT post_id, path, SUM(CASE WHEN kind = 'crawler' THEN hits ELSE 0 END) AS read_hits, SUM(CASE WHEN kind = 'referral' THEN hits ELSE 0 END) AS visit_hits, MAX(last_seen) AS last_seen FROM {$t} WHERE day >= %s AND day <= %s AND {$where} GROUP BY post_id, path HAVING {$having} ORDER BY {$order} LIMIT %d";
		$rows               = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $start, $end ), $keys, array( max( 1, (int) $limit ) ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table name and fixed ORDER BY/HAVING strings.
		$out                = array();
		foreach ( (array) $rows as $r ) {
			$post_id = (int) $r['post_id'];
			$page    = self::describe_page( $post_id, (string) $r['path'] );
			$out[]   = array(
				'post_id'   => $post_id,
				'title'     => $page['title'],
				'url'       => $page['url'],
				'reads'     => (int) $r['read_hits'],
				'visits'    => (int) $r['visit_hits'],
				'last_seen' => (string) $r['last_seen'],
			);
		}
		return $out;
	}

	/**
	 * Title and URL for a stored page key.
	 *
	 * @param int    $post_id Post ID or 0.
	 * @param string $path    Context label when there is no post.
	 * @return array{title: string, url: string}
	 */
	public static function describe_page( $post_id, $path ) {
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post ) {
				$title = get_the_title( $post );
				return array(
					'title' => '' !== $title ? $title : __( '(no title)', 'reactwoo-ai-insights' ),
					'url'   => (string) get_permalink( $post ),
				);
			}
			return array(
				'title' => sprintf(
					/* translators: %d: post ID */
					__( '(deleted post #%d)', 'reactwoo-ai-insights' ),
					$post_id
				),
				'url'   => '',
			);
		}
		$title = self::context_title( $path );
		return array(
			'title' => $title,
			'url'   => '/' === $path ? home_url( '/' ) : '',
		);
	}

	/**
	 * Rows for the CSV export: one per stored aggregate in the window.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array<int, array<int, string|int>> Cells in RWAI_Csv::HEADER order.
	 */
	public static function export_rows( $start, $end ) {
		global $wpdb;
		$t    = RWAI_Schema::table();
		$ai   = array_flip( self::ai_crawler_keys() );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT day, kind, assistant, agent, purpose, via, post_id, path, hits FROM %i WHERE day >= %s AND day <= %s ORDER BY day, kind, agent, post_id LIMIT 100000', $t, $start, $end ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out    = array();
		$titles = array();
		foreach ( (array) $rows as $r ) {
			$post_id = (int) $r['post_id'];
			$key     = $post_id . '|' . $r['path'];
			if ( ! isset( $titles[ $key ] ) ) {
				$titles[ $key ] = self::describe_page( $post_id, (string) $r['path'] )['title'];
			}
			$counts = 'referral' === $r['kind'] || isset( $ai[ $r['agent'] ] );
			$out[]  = array( $r['day'], $r['kind'], $r['assistant'], $r['agent'], $r['purpose'], $r['via'], $titles[ $key ], $post_id, $counts ? 'yes' : 'no', (int) $r['hits'] );
		}
		return $out;
	}

	/**
	 * Everything the dashboard shows for one window.
	 *
	 * @param int $days Window length.
	 * @return array<string, mixed>
	 */
	public static function dashboard( $days ) {
		list( $start, $end ) = self::window( $days, wp_date( 'Y-m-d' ) );
		$totals              = self::totals_by_day( $start, $end );
		$reads_series        = self::series( $totals['crawler'], $start, $days );
		$visits_series       = self::series( $totals['referral'], $start, $days );
		return array(
			'days'          => (int) $days,
			'start'         => $start,
			'end'           => $end,
			'reads'         => array_sum( $reads_series ),
			'visits'        => array_sum( $visits_series ),
			'reads_series'  => $reads_series,
			'visits_series' => $visits_series,
			'assistants'    => self::by_assistant( $start, $end ),
			'top_read'      => self::top_pages( $start, $end, 'reads', 10 ),
			'top_visited'   => self::top_pages( $start, $end, 'visits', 10 ),
			'other_crawls'  => self::other_crawler_hits( $start, $end ),
		);
	}
}

/**
 * esc_attr() when WordPress is loaded; a minimal equivalent in unit tests.
 *
 * @param string $text Text.
 * @return string
 */
function rwai_esc_attr_fallback( $text ) {
	return function_exists( 'esc_attr' ) ? esc_attr( $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
