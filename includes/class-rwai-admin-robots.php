<?php
/**
 * Admin screen: robots.txt Policy (read-only).
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use ReactWoo\AiInsights\Vendor\AiDetect\Catalogue;
use ReactWoo\AiInsights\Vendor\AiDetect\Detector;

/**
 * Shows what the site's robots.txt says about AI crawlers. The plugin never writes robots.txt.
 */
final class RWAI_Admin_Robots {

	public const MENU_SLUG  = 'reactwoo-ai-insights-robots';
	public const CAPABILITY = 'manage_options';

	/** Crawlers listed before "Show all". */
	public const COLLAPSED_ROWS = 12;

	/** Longest robots.txt excerpt printed in the side card. */
	public const MAX_PREVIEW_BYTES = 4096;

	/**
	 * Hook the submenu.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 15 );
	}

	/**
	 * Submenu under AI Insights.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_submenu_page(
			RWAI_Admin_Dashboard::MENU_SLUG,
			__( 'AI Insights robots.txt Policy', 'reactwoo-ai-insights' ),
			__( 'robots.txt Policy', 'reactwoo-ai-insights' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Label and tone for a policy. Pure.
	 *
	 * @param array{status: string, source: string, wp_admin_only?: bool} $policy Output of RWAI_Robots::policy_detail().
	 * @return array{label: string, tone: string}
	 */
	public static function status_view( array $policy ) {
		if ( ! empty( $policy['wp_admin_only'] ) ) {
			return array(
				'label' => __( 'Allowed (except wp-admin)', 'reactwoo-ai-insights' ),
				'tone'  => 'success',
			);
		}
		switch ( $policy['status'] ) {
			case 'blocked':
				return array(
					'label' => __( 'Blocked', 'reactwoo-ai-insights' ),
					'tone'  => 'danger',
				);
			case 'partial':
				return array(
					'label' => __( 'Partly blocked', 'reactwoo-ai-insights' ),
					'tone'  => 'warning',
				);
			default:
				return array(
					'label' => __( 'Allowed', 'reactwoo-ai-insights' ),
					'tone'  => 'success',
				);
		}
	}

	/**
	 * Short text for where the rule came from.
	 *
	 * @param string $source specific, default or none.
	 * @return string
	 */
	public static function source_label( $source ) {
		switch ( $source ) {
			case 'specific':
				return __( 'own rule', 'reactwoo-ai-insights' );
			case 'default':
				return __( 'inherits the * rule', 'reactwoo-ai-insights' );
			default:
				return __( 'no rule', 'reactwoo-ai-insights' );
		}
	}

	/**
	 * The documented, AI-dedicated crawlers this plugin counts, in catalogue order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function counted_crawlers() {
		$out = array();
		foreach ( Catalogue::crawlers() as $entry ) {
			if ( ! empty( $entry['ai_dedicated'] ) && ! empty( $entry['documented'] ) ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'reactwoo-ai-insights' ), '', array( 'response' => 403 ) );
		}
		$show_all = isset( $_GET['crawlers'] ) && 'all' === sanitize_key( wp_unslash( (string) $_GET['crawlers'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display choice.
		$robots   = RWAI_Robots::current_text();
		$groups   = RWAI_Robots::parse( $robots['text'] );
		$crawlers = self::counted_crawlers();
		$total    = count( $crawlers );
		$shown    = $show_all ? $crawlers : array_slice( $crawlers, 0, self::COLLAPSED_ROWS );
		$purpose  = array(
			'training'   => __( 'Training', 'reactwoo-ai-insights' ),
			'search'     => __( 'AI search', 'reactwoo-ai-insights' ),
			'user_fetch' => __( 'Fetch for a person', 'reactwoo-ai-insights' ),
			'ads'        => __( 'Ads', 'reactwoo-ai-insights' ),
			'other'      => __( 'Other', 'reactwoo-ai-insights' ),
			'index'      => __( 'Index', 'reactwoo-ai-insights' ),
		);
		$is_file  = 'file' === $robots['source'];
		$preview  = substr( (string) $robots['text'], 0, self::MAX_PREVIEW_BYTES );
		$actions  = '<span class="rwai-chip rwai-chip--info">' . esc_html__( 'Read-only', 'reactwoo-ai-insights' ) . '</span>'
			. '<a class="rwai-btn rwai-btn--secondary" href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener noreferrer"><span>' . esc_html__( 'View robots.txt', 'reactwoo-ai-insights' ) . '</span></a>';
		?>
		<div class="wrap rwai-wrap">
			<?php RWAI_Admin_UI::header( __( 'robots.txt Policy', 'reactwoo-ai-insights' ), $actions ); ?>
			<?php RWAI_Admin_UI::tabs( self::MENU_SLUG ); ?>

			<?php
			RWAI_Admin_UI::notice(
				'info',
				$is_file
					? __( 'Read from the robots.txt file in your site root. This plugin never changes it.', 'reactwoo-ai-insights' )
					: __( 'Read from the robots.txt WordPress generates (no physical file found). Other plugins or your CDN may change what visitors receive. This plugin never changes it.', 'reactwoo-ai-insights' )
			);
			?>

			<div class="rwai-layout rwai-layout--robots">
				<div class="rwai-main">
					<section class="rwai-card rwai-tokens" aria-labelledby="rwai-tokens-h">
						<h2 id="rwai-tokens-h" class="rwai-card-title"><?php echo esc_html__( 'Policy-only tokens (cannot be counted)', 'reactwoo-ai-insights' ); ?> <?php echo RWAI_Admin_UI::help( __( 'These tokens appear in robots.txt but never appear as a request’s User-Agent.', 'reactwoo-ai-insights' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help(). ?></h2>
						<p class="rwai-card-desc"><?php echo esc_html__( 'These two tokens are read from robots.txt but no crawler ever sends them as its name, so there are no visits to count. They only tell Google and Apple whether content they already crawled may be used for AI training.', 'reactwoo-ai-insights' ); ?></p>
						<div class="rwai-table-wrap">
							<table class="rwai-table rwai-table--stack rwai-table--tokens">
								<thead><tr>
									<th scope="col"><?php echo esc_html__( 'Token', 'reactwoo-ai-insights' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Your policy', 'reactwoo-ai-insights' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'What it does', 'reactwoo-ai-insights' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Counting', 'reactwoo-ai-insights' ); ?></th>
								</tr></thead>
								<tbody>
								<?php foreach ( Detector::robots_tokens() as $entry ) : ?>
									<?php
									$p    = RWAI_Robots::policy_detail( $groups, $entry['token'] );
									$view = self::status_view( $p );
									?>
									<tr>
										<td data-label="<?php echo esc_attr__( 'Token', 'reactwoo-ai-insights' ); ?>"><code class="rwai-token"><?php echo esc_html( $entry['token'] ); ?></code></td>
										<td data-label="<?php echo esc_attr__( 'Your policy', 'reactwoo-ai-insights' ); ?>">
											<?php echo RWAI_Admin_UI::pill( $view['label'], $view['tone'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill(). ?>
											<span class="rwai-source"><?php echo esc_html( self::source_label( $p['source'] ) ); ?></span>
										</td>
										<td data-label="<?php echo esc_attr__( 'What it does', 'reactwoo-ai-insights' ); ?>"><?php echo esc_html( $entry['note'] ); ?></td>
										<td data-label="<?php echo esc_attr__( 'Counting', 'reactwoo-ai-insights' ); ?>"><?php echo RWAI_Admin_UI::pill( __( 'Policy only, not counted', 'reactwoo-ai-insights' ), 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill(). ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</section>

					<section class="rwai-card rwai-crawlers" aria-labelledby="rwai-crawlers-h">
						<div class="rwai-card-head">
							<h2 id="rwai-crawlers-h" class="rwai-card-title"><?php echo esc_html__( 'Policy for AI crawlers this plugin counts', 'reactwoo-ai-insights' ); ?></h2>
							<span class="rwai-count"><?php echo esc_html( sprintf( /* translators: 1: rows shown, 2: total rows */ __( '%1$d of %2$d shown', 'reactwoo-ai-insights' ), count( $shown ), $total ) ); ?></span>
						</div>
						<p class="rwai-card-desc"><?php echo esc_html__( 'Each documented AI crawler and the rule that applies to it. A crawler with no group of its own follows the * group.', 'reactwoo-ai-insights' ); ?></p>
						<div class="rwai-table-wrap">
							<table class="rwai-table rwai-table--stack rwai-table--crawlers">
								<thead><tr>
									<th scope="col"><?php echo esc_html__( 'Crawler', 'reactwoo-ai-insights' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Operator', 'reactwoo-ai-insights' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Purpose', 'reactwoo-ai-insights' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Your policy', 'reactwoo-ai-insights' ); ?></th>
								</tr></thead>
								<tbody>
								<?php foreach ( $shown as $entry ) : ?>
									<?php
									$p    = RWAI_Robots::policy_detail( $groups, $entry['token'] );
									$view = self::status_view( $p );
									?>
									<tr>
										<td data-label="<?php echo esc_attr__( 'Crawler', 'reactwoo-ai-insights' ); ?>"><code class="rwai-token"><?php echo esc_html( $entry['token'] ); ?></code></td>
										<td data-label="<?php echo esc_attr__( 'Operator', 'reactwoo-ai-insights' ); ?>"><?php echo esc_html( RWAI_Admin_UI::operator_label( (string) $entry['operator'] ) ); ?></td>
										<td data-label="<?php echo esc_attr__( 'Purpose', 'reactwoo-ai-insights' ); ?>"><?php echo esc_html( isset( $purpose[ $entry['purpose'] ] ) ? $purpose[ $entry['purpose'] ] : $entry['purpose'] ); ?></td>
										<td data-label="<?php echo esc_attr__( 'Your policy', 'reactwoo-ai-insights' ); ?>">
											<?php echo RWAI_Admin_UI::pill( $view['label'], $view['tone'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill(). ?>
											<span class="rwai-source"><?php echo esc_html( self::source_label( $p['source'] ) ); ?></span>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<?php if ( $total > self::COLLAPSED_ROWS ) : ?>
							<p class="rwai-more">
								<?php if ( $show_all ) : ?>
									<a class="rwai-btn rwai-btn--secondary" href="<?php echo esc_url( RWAI_Admin_UI::url( self::MENU_SLUG ) ); ?>"><?php echo esc_html( sprintf( /* translators: %d: number of crawlers */ __( 'Show first %d crawlers', 'reactwoo-ai-insights' ), self::COLLAPSED_ROWS ) ); ?></a>
								<?php else : ?>
									<a class="rwai-btn rwai-btn--secondary" href="<?php echo esc_url( RWAI_Admin_UI::url( self::MENU_SLUG, array( 'crawlers' => 'all' ) ) ); ?>#rwai-crawlers-h"><?php echo esc_html( sprintf( /* translators: %d: number of crawlers */ __( 'Show all %d crawlers', 'reactwoo-ai-insights' ), $total ) ); ?></a>
								<?php endif; ?>
							</p>
						<?php endif; ?>
					</section>
				</div>

				<aside class="rwai-side">
					<section class="rwai-card rwai-file" aria-labelledby="rwai-file-h">
						<div class="rwai-card-head">
							<h2 id="rwai-file-h" class="rwai-card-title"><?php echo RWAI_Admin_UI::icon_html( 'file' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup passed through wp_kses(). ?><?php echo esc_html__( 'Your robots.txt', 'reactwoo-ai-insights' ); ?></h2>
							<?php echo RWAI_Admin_UI::pill( $is_file ? __( 'Physical file', 'reactwoo-ai-insights' ) : __( 'Generated by WordPress', 'reactwoo-ai-insights' ), 'neutral' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill(). ?>
						</div>
						<pre class="rwai-code rwai-code--block" tabindex="0"><?php echo esc_html( $preview ); ?></pre>
						<p class="rwai-note"><?php echo esc_html__( 'Edit robots.txt with your SEO plugin, your host or the file itself. Changes show here on the next page load.', 'reactwoo-ai-insights' ); ?></p>
					</section>

					<section class="rwai-card rwai-guidance" aria-labelledby="rwai-guidance-h">
						<h2 id="rwai-guidance-h" class="rwai-card-title"><?php echo esc_html__( 'Guidance', 'reactwoo-ai-insights' ); ?></h2>
						<p><?php echo esc_html__( 'robots.txt is a request, not a lock. Well-behaved crawlers follow it; assistants fetching a page because a person asked may not.', 'reactwoo-ai-insights' ); ?></p>
						<p><?php echo esc_html__( 'Blocking training crawlers keeps your content out of future model training. Blocking AI search or fetch crawlers can keep your pages out of AI answers.', 'reactwoo-ai-insights' ); ?></p>
						<p><?php echo esc_html__( 'To block a crawler, add a group to your robots.txt, for example:', 'reactwoo-ai-insights' ); ?></p>
						<pre class="rwai-code rwai-code--block">User-agent: GPTBot
Disallow: /</pre>
					</section>
				</aside>
			</div>
		</div>
		<?php
	}
}
