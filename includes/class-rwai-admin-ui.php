<?php
/**
 * Shared admin UI pieces: page header, tabs, pills, notices, icons and assets.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markup helpers for the three AI Insights screens. Everything returned is escaped HTML or static markup that is
 * printed through wp_kses() with svg_allowed_html(). No fonts, scripts or images are loaded from the network.
 */
final class RWAI_Admin_UI {

	public const SLUG_DASHBOARD = 'reactwoo-ai-insights';
	public const SLUG_ROBOTS    = 'reactwoo-ai-insights-robots';
	public const SLUG_SETTINGS  = 'reactwoo-ai-insights-settings';

	/** Honest credit link used only on this plugin's admin screens. */
	public const FOOTER_URL = 'https://reactwoo.com/?utm_source=ai-insights&utm_medium=plugin&utm_campaign=admin-footer';

	/** Bundled ReactWoo wordmark (path relative to the plugin root). */
	public const LOGO_REL = 'assets/images/reactwoo-logo.svg';

	public const LOGO_WIDTH  = 123;
	public const LOGO_HEIGHT = 26;

	/** Option that the localhost demo seed (tests/seed-demo.php) sets. The plugin never sets it. */
	public const DEMO_OPTION = 'rwai_demo_data';

	/** Smallest width, in percent of the track, of a non-zero bar segment. */
	public const MIN_SEGMENT = 3;

	/**
	 * Hook the admin-footer credit. Safe to call only in wp-admin.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}
		add_filter( 'admin_footer_text', array( __CLASS__, 'filter_admin_footer_text' ) );
	}

	/**
	 * Load the stylesheet and the small admin script on this plugin's screens only.
	 *
	 * @param string $hook Admin page hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG_DASHBOARD ) ) {
			return;
		}
		wp_enqueue_style( 'rwai-admin', RWAI_URL . 'assets/css/rwai-admin.css', array(), RWAI_VERSION );
		wp_enqueue_script( 'rwai-admin', RWAI_URL . 'assets/js/rwai-admin.js', array(), RWAI_VERSION, true );
	}

	/**
	 * The three screens, in tab order.
	 *
	 * @return array<string, string> Slug => label.
	 */
	public static function tabs_list() {
		return array(
			self::SLUG_DASHBOARD => __( 'Dashboard', 'reactwoo-ai-insights' ),
			self::SLUG_ROBOTS    => __( 'robots.txt Policy', 'reactwoo-ai-insights' ),
			self::SLUG_SETTINGS  => __( 'Settings', 'reactwoo-ai-insights' ),
		);
	}

	/**
	 * Widths (percent of the track) for the two segments of a "By Assistant" bar.
	 *
	 * The bar is scaled to the busiest assistant's reads plus visits, so an assistant with visits but no reads still
	 * draws a bar. Any non-zero part gets at least MIN_SEGMENT percent so it stays visible, and the two parts never
	 * exceed the track. Pure: no WordPress calls.
	 *
	 * @param int $reads     Reads for this assistant.
	 * @param int $visits    Human visits for this assistant.
	 * @param int $max_total The largest reads + visits of any listed assistant.
	 * @return array{reads: int, visits: int} Whole percentages.
	 */
	public static function bar_segments( $reads, $visits, $max_total ) {
		$reads     = max( 0, (int) $reads );
		$visits    = max( 0, (int) $visits );
		$max_total = max( 1, (int) $max_total );
		$total     = $reads + $visits;
		if ( 0 === $total ) {
			return array( 'reads' => 0, 'visits' => 0 );
		}
		$whole = min( 100.0, max( 0.0, $total / $max_total * 100 ) );
		$r_pct = $reads / $total * $whole;
		$v_pct = $visits / $total * $whole;
		if ( $reads > 0 && $r_pct < self::MIN_SEGMENT ) {
			$r_pct = (float) self::MIN_SEGMENT;
		}
		if ( $visits > 0 && $v_pct < self::MIN_SEGMENT ) {
			$v_pct = (float) self::MIN_SEGMENT;
		}
		$r = (int) round( $r_pct );
		$v = (int) round( $v_pct );
		if ( $r + $v > 100 ) {
			// Shave the larger part; the smaller one keeps its minimum.
			if ( $r >= $v ) {
				$r = 100 - $v;
			} else {
				$v = 100 - $r;
			}
		}
		return array( 'reads' => $r, 'visits' => $v );
	}

	/**
	 * Admin URL of one of the screens.
	 *
	 * @param string              $slug Screen slug.
	 * @param array<string,mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( $slug, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Whether the "Demo data" pill is shown: only when the localhost demo seed has run.
	 *
	 * @return bool
	 */
	public static function is_demo() {
		return (bool) get_option( self::DEMO_OPTION, false );
	}

	/**
	 * A status pill.
	 *
	 * @param string $text Label.
	 * @param string $tone One of info, success, warning, danger, neutral.
	 * @return string Escaped HTML.
	 */
	public static function pill( $text, $tone = 'neutral' ) {
		$tone = in_array( $tone, array( 'info', 'success', 'warning', 'danger', 'neutral' ), true ) ? $tone : 'neutral';
		return '<span class="rwai-chip rwai-chip--' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Page header: eyebrow, title (with the demo pill when seeded) and an actions slot.
	 *
	 * @param string $title        Page title.
	 * @param string $actions_html Already-escaped HTML for the right-hand side.
	 * @param bool   $show_demo    Whether this screen can show the "Demo data" pill.
	 * @return void
	 */
	public static function header( $title, $actions_html = '', $show_demo = true ) {
		?>
		<div class="rwai-head">
			<div class="rwai-head-main">
				<p class="rwai-eyebrow"><?php echo esc_html__( 'ReactWoo AI Insights', 'reactwoo-ai-insights' ); ?></p>
				<h1 class="rwai-title">
					<?php echo esc_html( $title ); ?>
					<?php if ( $show_demo && self::is_demo() ) : ?>
						<?php echo self::pill( __( 'Demo data', 'reactwoo-ai-insights' ), 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill(). ?>
					<?php endif; ?>
				</h1>
			</div>
			<?php if ( '' !== $actions_html ) : ?>
				<div class="rwai-head-actions"><?php echo $actions_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts by the caller. ?></div>
			<?php endif; ?>
		</div>
		<hr class="wp-header-end" />
		<?php
	}

	/**
	 * Dashboard / robots.txt Policy / Settings tabs.
	 *
	 * @param string $current Slug of the current screen.
	 * @return void
	 */
	public static function tabs( $current ) {
		?>
		<nav class="rwai-tabs" aria-label="<?php echo esc_attr__( 'AI Insights sections', 'reactwoo-ai-insights' ); ?>">
			<?php foreach ( self::tabs_list() as $slug => $label ) : ?>
				<a class="rwai-tab<?php echo $slug === $current ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::url( $slug ) ); ?>"<?php echo $slug === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * A notice strip.
	 *
	 * @param string $tone success, info, warning or error.
	 * @param string $text Plain text.
	 * @return void
	 */
	public static function notice( $tone, $text ) {
		$tone = in_array( $tone, array( 'success', 'info', 'warning', 'error' ), true ) ? $tone : 'info';
		?>
		<div class="rwai-notice rwai-notice--<?php echo esc_attr( $tone ); ?>" role="<?php echo 'error' === $tone ? 'alert' : 'status'; ?>"><p><?php echo esc_html( $text ); ?></p></div>
		<?php
	}

	/**
	 * Help badge with an accessible tooltip.
	 *
	 * @param string $text Help text.
	 * @return string Escaped HTML.
	 */
	public static function help( $text ) {
		return '<span class="rwai-help" tabindex="0" role="note" aria-label="' . esc_attr( $text ) . '" title="' . esc_attr( $text ) . '">?</span>';
	}

	/**
	 * Inline icon. Static markup; print through wp_kses() with svg_allowed_html().
	 *
	 * @param string $name info, alert, check, download, trash, chart, file or external.
	 * @return string
	 */
	public static function icon( $name ) {
		$paths = array(
			'info'     => '<circle cx="8" cy="8" r="6.25"/><path d="M8 7.25v3.5"/><path d="M8 5.1v.01"/>',
			'alert'    => '<path d="M8 2.2 14.3 13H1.7L8 2.2Z"/><path d="M8 6.4v3"/><path d="M8 11.2v.01"/>',
			'check'    => '<path d="m3.2 8.4 3 3 6.6-6.8"/>',
			'download' => '<path d="M8 2.5v8"/><path d="m4.7 7.6 3.3 3.2 3.3-3.2"/><path d="M2.8 13h10.4"/>',
			'trash'    => '<path d="M2.8 4.2h10.4"/><path d="M6.2 4.2V2.8h3.6v1.4"/><path d="m4 4.2.6 8.6h6.8l.6-8.6"/><path d="M6.6 6.8v3.8"/><path d="M9.4 6.8v3.8"/>',
			'chart'    => '<path d="M2.5 13.5h11"/><path d="M4.5 13V8.5"/><path d="M8 13V3.5"/><path d="M11.5 13V6.5"/>',
			'file'     => '<path d="M4 1.8h5.2L12.4 5v9.2H4V1.8Z"/><path d="M9 1.9v3.3h3.3"/>',
			'external' => '<path d="M9 2.5h4.5V7"/><path d="M13.5 2.5 7.5 8.5"/><path d="M11.5 9.5v3.2a.8.8 0 0 1-.8.8H3.3a.8.8 0 0 1-.8-.8V5.3a.8.8 0 0 1 .8-.8h3.2"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="rwai-icon rwai-icon--' . esc_attr( $name ) . '" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Allowed tags for printing icon() output through wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_allowed_html() {
		return array(
			'svg'    => array(
				'class'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'   => array( 'd' => true ),
			'circle' => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
		);
	}

	/**
	 * Icon, already passed through wp_kses().
	 *
	 * @param string $name Icon name.
	 * @return string
	 */
	public static function icon_html( $name ) {
		return wp_kses( self::icon( $name ), self::svg_allowed_html() );
	}

	/**
	 * Operator display name for the robots.txt table. Names, not translatable text.
	 *
	 * @param string $operator Catalogue operator key.
	 * @return string
	 */
	public static function operator_label( $operator ) {
		$map = array(
			'openai'      => 'OpenAI',
			'anthropic'   => 'Anthropic',
			'perplexity'  => 'Perplexity',
			'google'      => 'Google',
			'meta'        => 'Meta',
			'amazon'      => 'Amazon',
			'bytedance'   => 'ByteDance',
			'commoncrawl' => 'Common Crawl',
			'duckduckgo'  => 'DuckDuckGo',
			'mistral'     => 'Mistral',
			'diffbot'     => 'Diffbot',
			'ai2'         => 'Ai2',
			'apple'       => 'Apple',
			'microsoft'   => 'Microsoft',
			'xai'         => 'xAI',
			'deepseek'    => 'DeepSeek',
		);
		$key = strtolower( (string) $operator );
		return isset( $map[ $key ] ) ? $map[ $key ] : ucfirst( $key );
	}

	/**
	 * Whether this request is one of this plugin's registered admin pages.
	 *
	 * Matches the screen id / hook suffix of the dashboard, robots.txt Policy, and Settings
	 * pages (`toplevel_page_{slug}` or `*_page_{slug}`).
	 *
	 * @param string|null $hook Optional hook suffix or screen id. When omitted, uses get_current_screen().
	 * @return bool
	 */
	public static function is_own_admin_page( $hook = null ) {
		if ( ! is_string( $hook ) || '' === $hook ) {
			$hook = '';
			if ( function_exists( 'get_current_screen' ) ) {
				$screen = get_current_screen();
				if ( is_object( $screen ) && isset( $screen->id ) ) {
					$hook = (string) $screen->id;
				}
			}
		}
		if ( '' === $hook ) {
			return false;
		}
		// Longer slugs first so "...-robots" is not confused with the dashboard slug as a prefix.
		foreach ( array( self::SLUG_ROBOTS, self::SLUG_SETTINGS, self::SLUG_DASHBOARD ) as $slug ) {
			$suffix = '_page_' . $slug;
			if ( $hook === $slug || $hook === 'toplevel_page_' . $slug || substr( $hook, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Replace the left-hand admin footer credit on this plugin's screens only.
	 *
	 * @param string      $text Default footer text.
	 * @param string|null $hook Optional hook suffix for tests. WordPress does not pass this.
	 * @return string
	 */
	public static function filter_admin_footer_text( $text, $hook = null ) {
		if ( ! self::is_own_admin_page( $hook ) ) {
			return $text;
		}
		return self::footer_markup();
	}

	/**
	 * Escaped "Developed by ReactWoo" credit with the bundled wordmark.
	 *
	 * @return string
	 */
	public static function footer_markup() {
		$base = defined( 'RWAI_URL' ) ? RWAI_URL : '';
		return sprintf(
			'<a class="rwai-admin-footer" href="%1$s"><img src="%2$s" alt="%3$s" width="%4$d" height="%5$d" /> %6$s</a>',
			esc_url( self::FOOTER_URL ),
			esc_url( $base . self::LOGO_REL ),
			esc_attr__( 'ReactWoo', 'reactwoo-ai-insights' ),
			(int) self::LOGO_WIDTH,
			(int) self::LOGO_HEIGHT,
			esc_html__( 'Developed by ReactWoo', 'reactwoo-ai-insights' )
		);
	}
}
