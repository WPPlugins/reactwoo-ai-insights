<?php
/**
 * Admin dashboard: "Website AI Reads".
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu, rendering, CSV export and data deletion. Every state-changing or data-exporting action checks the
 * capability and a nonce. Output is escaped at the point of printing.
 */
final class RWAI_Admin_Dashboard {

	public const MENU_SLUG  = 'reactwoo-ai-insights';
	public const CAPABILITY = 'manage_options';

	/**
	 * Hook admin pieces.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 10 );
		add_action( 'admin_enqueue_scripts', array( 'RWAI_Admin_UI', 'enqueue_assets' ) );
		add_action( 'admin_post_rwai_export_csv', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_rwai_delete_data', array( __CLASS__, 'handle_delete' ) );
	}

	/**
	 * Top-level menu with the dashboard as its first page.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'AI Insights', 'reactwoo-ai-insights' ),
			__( 'AI Insights', 'reactwoo-ai-insights' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-bar',
			58
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( 'AI Insights dashboard', 'reactwoo-ai-insights' ),
			__( 'Dashboard', 'reactwoo-ai-insights' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * URL of the dashboard for a range.
	 *
	 * @param int $days Range.
	 * @return string
	 */
	private static function url( $days ) {
		return RWAI_Admin_UI::url( self::MENU_SLUG, array( 'range' => (int) $days ) );
	}

	/**
	 * Signed URL of the CSV export for a range.
	 *
	 * @param int $days Range.
	 * @return string
	 */
	public static function export_url( $days ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'rwai_export_csv',
					'range'  => (int) $days,
				),
				admin_url( 'admin-post.php' )
			),
			'rwai_export_csv'
		);
	}

	/**
	 * Label for a range, such as "Past 30 Days".
	 *
	 * @param int $days Range.
	 * @return string
	 */
	public static function range_label( $days ) {
		return sprintf(
			/* translators: %d: number of days */
			_n( 'Past %d Day', 'Past %d Days', (int) $days, 'reactwoo-ai-insights' ),
			(int) $days
		);
	}

	/**
	 * Names of page caches detected on this install.
	 *
	 * @return string[]
	 */
	public static function detect_caching() {
		$found = array();
		if ( defined( 'LSCWP_V' ) ) {
			$found[] = 'LiteSpeed Cache';
		}
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$found[] = 'WP Rocket';
		}
		if ( defined( 'W3TC' ) ) {
			$found[] = 'W3 Total Cache';
		}
		if ( defined( 'WPCACHEHOME' ) ) {
			$found[] = 'WP Super Cache';
		}
		if ( isset( $_SERVER['HTTP_CF_RAY'] ) ) {
			$found[] = 'Cloudflare';
		}
		return $found;
	}

	/**
	 * Render the dashboard.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'reactwoo-ai-insights' ), '', array( 'response' => 403 ) );
		}
		// Read-only display choice; whitelisted below.
		$days     = RWAI_Report::sanitize_range( isset( $_GET['range'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['range'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data     = RWAI_Report::dashboard( $days );
		$settings = RWAI_Settings::all();
		$caches   = self::detect_caching();
		$svg_ok   = RWAI_Report::svg_allowed_html();
		$empty    = 0 === (int) $data['reads'] && 0 === (int) $data['visits'];

		$range_label = self::range_label( $days );
		$past        = sprintf(
			/* translators: %d: number of days */
			_n( 'In the past %d day', 'In the past %d days', $days, 'reactwoo-ai-insights' ),
			$days
		);

		ob_start();
		?>
		<nav class="rwai-ranges" aria-label="<?php echo esc_attr__( 'Date range', 'reactwoo-ai-insights' ); ?>">
			<?php foreach ( RWAI_Report::RANGES as $r ) : ?>
				<?php $active = ( $r === $days ); ?>
				<a class="rwai-pill<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::url( $r ) ); ?>"<?php echo $active ? ' aria-current="true"' : ''; ?>><?php echo esc_html( self::range_label( $r ) ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php if ( ! $empty ) : ?>
			<a class="rwai-btn rwai-btn--secondary" href="<?php echo esc_url( self::export_url( $days ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: range label */ __( 'Download CSV (%s)', 'reactwoo-ai-insights' ), $range_label ) ); ?>"><?php echo RWAI_Admin_UI::icon_html( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup passed through wp_kses(). ?><span><?php echo esc_html__( 'Download CSV', 'reactwoo-ai-insights' ); ?></span></a>
		<?php endif; ?>
		<?php
		$actions = (string) ob_get_clean();
		?>
		<div class="wrap rwai-wrap">
			<?php RWAI_Admin_UI::header( __( 'Website AI Reads', 'reactwoo-ai-insights' ), $actions ); ?>
			<?php RWAI_Admin_UI::tabs( self::MENU_SLUG ); ?>

			<section class="rwai-card rwai-strip" aria-label="<?php echo esc_attr__( 'Coverage', 'reactwoo-ai-insights' ); ?>">
				<span class="rwai-strip-label"><?php echo RWAI_Admin_UI::icon_html( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup passed through wp_kses(). ?><?php echo esc_html__( 'Coverage', 'reactwoo-ai-insights' ); ?></span>
				<span class="rwai-strip-chips">
					<?php echo RWAI_Admin_UI::pill( __( 'PHP-visible hits only', 'reactwoo-ai-insights' ), 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill(). ?>
					<?php
					if ( array() !== $caches ) {
						/* translators: %s: list of cache names */
						echo RWAI_Admin_UI::pill( sprintf( __( 'Caching detected: %s', 'reactwoo-ai-insights' ), implode( ', ', $caches ) ), 'warning' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill().
					} else {
						echo RWAI_Admin_UI::pill( __( 'No page cache detected', 'reactwoo-ai-insights' ), 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill().
					}
					if ( ! empty( $settings['beacon_enabled'] ) ) {
						echo RWAI_Admin_UI::pill( __( 'Page script: On', 'reactwoo-ai-insights' ), 'success' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill().
					} else {
						echo RWAI_Admin_UI::pill( __( 'Page script: Off', 'reactwoo-ai-insights' ), 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill().
					}
					?>
				</span>
				<a class="rwai-strip-link" href="#rwai-coverage-h"><?php echo esc_html__( 'How complete are these numbers?', 'reactwoo-ai-insights' ); ?></a>
			</section>

			<?php if ( $empty ) : ?>
				<?php self::render_empty_state( ! empty( $settings['beacon_enabled'] ) ); ?>
			<?php endif; ?>

			<section class="rwai-grid rwai-grid--3" aria-label="<?php echo esc_attr( $range_label ); ?>">
				<div class="rwai-card rwai-kpi<?php echo $empty ? ' is-empty' : ''; ?>">
					<h2 class="rwai-card-title"><?php echo esc_html__( 'AI Reads', 'reactwoo-ai-insights' ); ?> <?php echo RWAI_Admin_UI::help( __( 'Requests from AI crawlers and AI assistants fetching a page for a person, counted when they reached WordPress. The User-Agent is a claim, so these counts are not verified. General search crawlers such as Googlebot are not included.', 'reactwoo-ai-insights' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help(). ?></h2>
					<div class="rwai-big"><?php echo esc_html( number_format_i18n( $data['reads'] ) ); ?></div>
					<?php echo wp_kses( RWAI_Report::sparkline( $data['reads_series'], __( 'AI reads per day', 'reactwoo-ai-insights' ), 300, 40, 4, 10 ), $svg_ok ); ?>
					<p class="rwai-sub"><?php echo esc_html( $past ); ?></p>
				</div>
				<div class="rwai-card rwai-kpi<?php echo $empty ? ' is-empty' : ''; ?>">
					<h2 class="rwai-card-title"><?php echo esc_html__( 'Human Visits from AI', 'reactwoo-ai-insights' ); ?> <?php echo RWAI_Admin_UI::help( __( 'Visits that arrived from an AI assistant, recognised by the referrer or a utm_source tag. Some assistants and in-app browsers strip both, so this is a lower bound.', 'reactwoo-ai-insights' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help(). ?></h2>
					<div class="rwai-big"><?php echo esc_html( number_format_i18n( $data['visits'] ) ); ?></div>
					<?php echo wp_kses( RWAI_Report::sparkline( $data['visits_series'], __( 'Visits from AI per day', 'reactwoo-ai-insights' ), 300, 40, 4, 10 ), $svg_ok ); ?>
					<p class="rwai-sub"><?php echo esc_html( $past ); ?></p>
				</div>
				<div class="rwai-card rwai-assistants-card">
					<h2 class="rwai-card-title"><?php echo esc_html__( 'By Assistant', 'reactwoo-ai-insights' ); ?> <?php echo RWAI_Admin_UI::help( __( 'Reads and visits grouped by AI assistant. Crawlers are grouped by the assistant their operator runs; a training crawler counts toward its operator’s assistant.', 'reactwoo-ai-insights' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help(). ?></h2>
					<?php if ( array() === $data['assistants'] ) : ?>
						<p class="rwai-empty"><?php echo esc_html__( 'Nothing recorded yet.', 'reactwoo-ai-insights' ); ?></p>
					<?php else : ?>
						<?php $max_total = max( 1, (int) max( array_map( static function ( $row ) { return (int) $row['reads'] + (int) $row['visits']; }, $data['assistants'] ) ) ); ?>
						<table class="rwai-assistants">
							<thead><tr><th scope="col"><span class="screen-reader-text"><?php echo esc_html__( 'Assistant', 'reactwoo-ai-insights' ); ?></span></th><th scope="col" class="rwai-num"><?php echo esc_html__( 'Reads', 'reactwoo-ai-insights' ); ?></th><th scope="col" class="rwai-num"><?php echo esc_html__( 'Visits', 'reactwoo-ai-insights' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $data['assistants'] as $a ) : ?>
								<tr class="rwai-assistant-row">
									<th scope="row"><?php echo esc_html( $a['label'] ); ?></th>
									<td class="rwai-num rwai-num--reads"><?php echo esc_html( number_format_i18n( $a['reads'] ) ); ?></td>
									<td class="rwai-num"><?php echo esc_html( number_format_i18n( $a['visits'] ) ); ?></td>
								</tr>
								<?php $seg = RWAI_Admin_UI::bar_segments( (int) $a['reads'], (int) $a['visits'], $max_total ); ?>
								<tr class="rwai-bar-row" aria-hidden="true">
									<td colspan="3"><span class="rwai-bar"><span class="rwai-bar-fill rwai-bar-fill--reads" style="width:<?php echo (int) $seg['reads']; ?>%"></span><span class="rwai-bar-fill rwai-bar-fill--visits" style="width:<?php echo (int) $seg['visits']; ?>%"></span></span></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p class="rwai-legend" aria-hidden="true"><span class="rwai-legend-item"><span class="rwai-swatch rwai-swatch--reads"></span><?php echo esc_html__( 'Reads', 'reactwoo-ai-insights' ); ?></span><span class="rwai-legend-item"><span class="rwai-swatch rwai-swatch--visits"></span><?php echo esc_html__( 'Visits', 'reactwoo-ai-insights' ); ?></span></p>
						<p class="rwai-note"><?php echo esc_html__( 'Assistant names are data labels for the crawlers and referrers detected.', 'reactwoo-ai-insights' ); ?></p>
					<?php endif; ?>
				</div>
			</section>

			<?php if ( ! $empty ) : ?>
			<section class="rwai-grid rwai-grid--2">
				<?php self::render_pages_table( __( 'Top Pages AI Assistants Read', 'reactwoo-ai-insights' ), __( 'Pages AI crawlers and assistants fetched most, with the visits that came from AI to the same page.', 'reactwoo-ai-insights' ), $data['top_read'] ); ?>
				<?php self::render_pages_table( __( 'Top Pages Visited from AI', 'reactwoo-ai-insights' ), __( 'Pages that received the most human visits from AI assistants.', 'reactwoo-ai-insights' ), $data['top_visited'] ); ?>
			</section>
			<?php endif; ?>

			<section class="rwai-card rwai-coverage" aria-labelledby="rwai-coverage-h">
				<h2 id="rwai-coverage-h" class="rwai-card-title"><?php echo esc_html__( 'How complete are these numbers?', 'reactwoo-ai-insights' ); ?></h2>
				<p><strong><?php echo esc_html__( 'PHP-visible hits only.', 'reactwoo-ai-insights' ); ?></strong>
					<?php echo esc_html__( 'Crawler reads are counted when a request reaches WordPress. Pages served from a page cache or a CDN never reach it, so real crawler activity is higher than shown, and a caching site will show the largest gap.', 'reactwoo-ai-insights' ); ?></p>
				<?php if ( array() !== $caches ) : ?>
					<p class="rwai-warn"><?php echo RWAI_Admin_UI::icon_html( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup passed through wp_kses(). ?><span><?php echo esc_html( sprintf( /* translators: %s: list of cache names */ __( 'Caching detected: %s. Expect crawler reads to be undercounted.', 'reactwoo-ai-insights' ), implode( ', ', $caches ) ) ); ?></span></p>
				<?php endif; ?>
				<p>
					<?php if ( ! empty( $settings['beacon_enabled'] ) ) : ?>
						<?php echo esc_html__( 'Visits from AI are counted by the page script, which also works on cached pages and reads utm_source in the browser, so caches that strip utm_* do not hide it. A visitor who blocks JavaScript is not counted, and the same visit is never also counted in PHP.', 'reactwoo-ai-insights' ); ?>
					<?php else : ?>
						<?php echo esc_html__( 'Visits from AI are counted in PHP, so cached pages are missed. Caches that remove utm_* from the address (for example LiteSpeed Cache "Drop Query String") also hide utm_source from PHP; only the referrer still counts.', 'reactwoo-ai-insights' ); ?>
						<a href="<?php echo esc_url( RWAI_Admin_UI::url( RWAI_Admin_UI::SLUG_SETTINGS ) ); ?>"><?php echo esc_html__( 'Turn on the page script in Settings', 'reactwoo-ai-insights' ); ?></a>
					<?php endif; ?>
				</p>
				<p><?php echo esc_html__( 'Counts are first-party and unverified: a User-Agent or referrer can be faked. No IP address or personal data is stored.', 'reactwoo-ai-insights' ); ?></p>
				<?php if ( $data['other_crawls'] > 0 ) : ?>
					<p class="rwai-muted"><?php echo esc_html( sprintf( /* translators: %s: number of hits */ __( 'Also logged but not counted as AI reads: %s hits from general search crawlers (for example Googlebot, Bingbot, Applebot).', 'reactwoo-ai-insights' ), number_format_i18n( $data['other_crawls'] ) ) ); ?></p>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Empty state shown above the zero-value cards while nothing has been recorded.
	 *
	 * @param bool $beacon_on Whether the page script is already enabled.
	 * @return void
	 */
	private static function render_empty_state( $beacon_on ) {
		?>
		<section class="rwai-card rwai-emptystate" aria-labelledby="rwai-empty-h">
			<span class="rwai-emptystate-icon"><?php echo RWAI_Admin_UI::icon_html( 'chart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup passed through wp_kses(). ?></span>
			<h2 id="rwai-empty-h"><?php echo esc_html__( 'No AI reads recorded yet', 'reactwoo-ai-insights' ); ?></h2>
			<p><?php echo esc_html__( 'AI Insights is active and counting. Reads appear here when an AI crawler or assistant requests a page that reaches WordPress. Quiet sites can take a while to show their first reads.', 'reactwoo-ai-insights' ); ?></p>
			<div class="rwai-steps">
				<h3><?php echo esc_html__( 'Next steps', 'reactwoo-ai-insights' ); ?></h3>
				<ol>
					<li><?php echo esc_html__( 'Leave AI Insights active. Nothing else is needed to start counting crawler reads.', 'reactwoo-ai-insights' ); ?></li>
					<li>
						<?php
						echo esc_html(
							$beacon_on
								? __( 'The page script is on, so visits from AI assistants are counted on cached pages too.', 'reactwoo-ai-insights' )
								: __( 'Visits from AI assistants are counted in PHP when the request reaches WordPress. Turn on the page script to count them on cached pages too.', 'reactwoo-ai-insights' )
						);
						?>
					</li>
					<li><?php echo esc_html__( 'Check which AI crawlers your robots.txt allows or blocks.', 'reactwoo-ai-insights' ); ?></li>
				</ol>
			</div>
			<p class="rwai-emptystate-actions">
				<?php if ( ! $beacon_on ) : ?>
					<a class="rwai-btn rwai-btn--primary" href="<?php echo esc_url( RWAI_Admin_UI::url( RWAI_Admin_UI::SLUG_SETTINGS ) ); ?>"><?php echo esc_html__( 'Turn on the page script', 'reactwoo-ai-insights' ); ?></a>
				<?php endif; ?>
				<a class="rwai-btn rwai-btn--secondary" href="<?php echo esc_url( RWAI_Admin_UI::url( RWAI_Admin_UI::SLUG_ROBOTS ) ); ?>"><?php echo esc_html__( 'View robots.txt Policy', 'reactwoo-ai-insights' ); ?></a>
			</p>
		</section>
		<?php
	}

	/**
	 * A "Top pages" card.
	 *
	 * @param string                           $heading Heading.
	 * @param string                           $help    Help text.
	 * @param array<int, array<string, mixed>> $rows    Rows from RWAI_Report::top_pages().
	 * @return void
	 */
	private static function render_pages_table( $heading, $help, array $rows ) {
		?>
		<div class="rwai-card rwai-pages">
			<h2 class="rwai-card-title"><?php echo esc_html( $heading ); ?> <?php echo RWAI_Admin_UI::help( $help ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help(). ?></h2>
			<p class="rwai-card-desc"><?php echo esc_html( $help ); ?></p>
			<?php if ( array() === $rows ) : ?>
				<p class="rwai-empty"><?php echo esc_html__( 'Nothing recorded in this period yet.', 'reactwoo-ai-insights' ); ?></p>
			<?php else : ?>
				<table class="rwai-table">
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html__( 'Page Name', 'reactwoo-ai-insights' ); ?></th>
							<th scope="col" class="rwai-num"><?php echo esc_html__( 'Reads', 'reactwoo-ai-insights' ); ?></th>
							<th scope="col" class="rwai-num"><?php echo esc_html__( 'Visits from AI', 'reactwoo-ai-insights' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td>
								<?php if ( '' !== $row['url'] ) : ?>
									<a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['title'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $row['title'] ); ?>
								<?php endif; ?>
							</td>
							<td class="rwai-num"><strong><?php echo esc_html( number_format_i18n( (int) $row['reads'] ) ); ?></strong></td>
							<td class="rwai-num"><?php echo esc_html( number_format_i18n( (int) $row['visits'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * CSV export. Capability and nonce are checked first.
	 *
	 * @return void
	 */
	public static function handle_export() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to export this data.', 'reactwoo-ai-insights' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rwai_export_csv' );

		$days = RWAI_Report::sanitize_range( isset( $_GET['range'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['range'] ) ) : '' );
		list( $start, $end ) = RWAI_Report::window( $days, wp_date( 'Y-m-d' ) );
		$rows = RWAI_Report::export_rows( $start, $end );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . RWAI_Csv::filename( $start, $end ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo "\xEF\xBB\xBF"; // UTF-8 BOM so spreadsheets read accents correctly.
		echo RWAI_Csv::line( RWAI_Csv::HEADER ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, escaped by RWAI_Csv.
		foreach ( $rows as $r ) {
			echo RWAI_Csv::line( $r ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, escaped by RWAI_Csv.
		}
		exit;
	}

	/**
	 * Delete all collected data. Capability, nonce and an explicit confirmation are required.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to delete this data.', 'reactwoo-ai-insights' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'rwai_delete_data' );
		// The button is disabled until the box is ticked, but that is only a convenience: the server decides.
		if ( empty( $_POST['rwai_confirm'] ) ) {
			wp_safe_redirect( RWAI_Admin_UI::url( RWAI_Admin_UI::SLUG_SETTINGS, array( 'rwai_notice' => 'confirm' ) ) );
			exit;
		}
		global $wpdb;
		$table = RWAI_Schema::table();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		delete_option( RWAI_Admin_UI::DEMO_OPTION ); // The seeded demo history is gone, so the "Demo data" pill goes too.
		wp_safe_redirect( RWAI_Admin_UI::url( RWAI_Admin_UI::SLUG_SETTINGS, array( 'rwai_notice' => 'deleted' ) ) );
		exit;
	}
}
