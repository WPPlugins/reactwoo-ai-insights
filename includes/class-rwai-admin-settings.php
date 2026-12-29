<?php
/**
 * Settings screen (WordPress Settings API: nonce and capability handled by core).
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu and settings form.
 */
final class RWAI_Admin_Settings {

	public const MENU_SLUG    = 'reactwoo-ai-insights-settings';
	public const CAPABILITY   = 'manage_options';
	public const OPTION_GROUP = 'rwai_settings_group';

	/**
	 * Hook the admin pieces.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/**
	 * Settings page under the AI Insights menu (the dashboard owns the top-level entry).
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_submenu_page(
			RWAI_Admin_Dashboard::MENU_SLUG,
			__( 'AI Insights settings', 'reactwoo-ai-insights' ),
			__( 'Settings', 'reactwoo-ai-insights' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register the option with its sanitiser.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			RWAI_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'RWAI_Settings', 'sanitize' ),
				'default'           => RWAI_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * A checkbox row inside a settings card.
	 *
	 * @param string $name    Option name.
	 * @param string $key     Setting key.
	 * @param bool   $checked Current value.
	 * @param string $label   Checkbox label.
	 * @return void
	 */
	private static function checkbox( $name, $key, $checked, $label ) {
		?>
		<label class="rwai-check">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?> />
			<span><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * Render the settings screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'reactwoo-ai-insights' ), '', array( 'response' => 403 ) );
		}
		$s      = RWAI_Settings::all();
		$name   = RWAI_Settings::OPTION;
		$notice = isset( $_GET['rwai_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['rwai_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only message choice.
		$saved  = isset( $_GET['settings-updated'] ) && 'true' === sanitize_text_field( wp_unslash( (string) $_GET['settings-updated'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Set by WordPress after options.php saves.
		?>
		<div class="wrap rwai-wrap">
			<?php RWAI_Admin_UI::header( __( 'Settings', 'reactwoo-ai-insights' ), '', false ); ?>
			<?php RWAI_Admin_UI::tabs( self::MENU_SLUG ); ?>

			<?php
			if ( $saved ) {
				RWAI_Admin_UI::notice( 'success', __( 'Settings saved.', 'reactwoo-ai-insights' ) );
			}
			if ( 'deleted' === $notice ) {
				RWAI_Admin_UI::notice( 'success', __( 'All AI Insights data was deleted.', 'reactwoo-ai-insights' ) );
			} elseif ( 'confirm' === $notice ) {
				RWAI_Admin_UI::notice( 'error', __( 'Nothing was deleted. Tick the box to confirm first.', 'reactwoo-ai-insights' ) );
			}
			?>

			<div class="rwai-layout rwai-layout--settings">
				<div class="rwai-main">
					<form method="post" action="options.php" class="rwai-form">
						<?php settings_fields( self::OPTION_GROUP ); ?>

						<section class="rwai-card rwai-section" aria-labelledby="rwai-counting-h">
							<h2 id="rwai-counting-h" class="rwai-card-title"><?php echo esc_html__( 'Counting', 'reactwoo-ai-insights' ); ?></h2>
							<p class="rwai-card-desc"><?php echo esc_html__( 'What AI Insights counts on this site. Crawler reads are always counted when a request reaches WordPress.', 'reactwoo-ai-insights' ); ?></p>
							<div class="rwai-row">
								<div class="rwai-row-label"><?php echo esc_html__( 'Count AI-referred visits with a script', 'reactwoo-ai-insights' ); ?></div>
								<div class="rwai-row-field">
									<label class="rwai-toggle">
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[beacon_enabled]" value="1" <?php checked( ! empty( $s['beacon_enabled'] ) ); ?> />
										<span class="rwai-toggle-track" aria-hidden="true"></span>
										<span class="rwai-toggle-text"><?php echo esc_html__( 'Enable the small page script (opt-in)', 'reactwoo-ai-insights' ); ?></span>
									</label>
									<p class="rwai-desc"><?php echo esc_html__( 'Counts visits that arrive from an AI assistant, including on cached pages. It sets no cookie and stores no IP address. It sends the referrer, the utm_source (if any) and the page ID to this site only, and the server does not also count the same visit in PHP. It reads utm_source in the browser, so it still works when a cache layer (for example LiteSpeed Cache "Drop Query String") strips utm_* before WordPress runs; without the script the PHP count cannot see utm_source. Off by default.', 'reactwoo-ai-insights' ); ?></p>
								</div>
							</div>
							<div class="rwai-row">
								<div class="rwai-row-label"><?php echo esc_html__( 'Privacy signals', 'reactwoo-ai-insights' ); ?></div>
								<div class="rwai-row-field"><?php self::checkbox( $name, 'respect_gpc', ! empty( $s['respect_gpc'] ), __( 'Do not count visitors who send Global Privacy Control', 'reactwoo-ai-insights' ) ); ?></div>
							</div>
							<div class="rwai-row">
								<div class="rwai-row-label"><?php echo esc_html__( 'Editors', 'reactwoo-ai-insights' ); ?></div>
								<div class="rwai-row-field"><?php self::checkbox( $name, 'exclude_editors', ! empty( $s['exclude_editors'] ), __( 'Do not count logged-in users who can edit content', 'reactwoo-ai-insights' ) ); ?></div>
							</div>
						</section>

						<section class="rwai-card rwai-section" aria-labelledby="rwai-data-h">
							<h2 id="rwai-data-h" class="rwai-card-title"><?php echo esc_html__( 'Data', 'reactwoo-ai-insights' ); ?></h2>
							<div class="rwai-row">
								<div class="rwai-row-label"><label for="rwai-retention"><?php echo esc_html__( 'Keep daily totals for', 'reactwoo-ai-insights' ); ?></label></div>
								<div class="rwai-row-field">
									<input id="rwai-retention" type="number" min="<?php echo esc_attr( (string) RWAI_Settings::RETENTION_MIN ); ?>" max="<?php echo esc_attr( (string) RWAI_Settings::RETENTION_MAX ); ?>" step="1" name="<?php echo esc_attr( $name ); ?>[retention_days]" value="<?php echo esc_attr( (string) $s['retention_days'] ); ?>" class="rwai-input rwai-input--small" />
									<span class="rwai-inline"><?php echo esc_html__( 'days (30 to 90)', 'reactwoo-ai-insights' ); ?></span>
									<p class="rwai-desc"><?php echo esc_html__( 'Daily totals older than this are removed by a daily clean-up task.', 'reactwoo-ai-insights' ); ?></p>
								</div>
							</div>
							<div class="rwai-row">
								<div class="rwai-row-label"><?php echo esc_html__( 'When the plugin is deleted', 'reactwoo-ai-insights' ); ?></div>
								<div class="rwai-row-field">
									<?php self::checkbox( $name, 'keep_data', ! empty( $s['keep_data'] ), __( 'Keep the collected data', 'reactwoo-ai-insights' ) ); ?>
									<p class="rwai-desc"><?php echo esc_html__( 'By default the data table and settings are removed when the plugin is deleted.', 'reactwoo-ai-insights' ); ?></p>
								</div>
							</div>
						</section>

						<p class="rwai-save"><button type="submit" class="rwai-btn rwai-btn--primary"><?php echo esc_html__( 'Save Changes', 'reactwoo-ai-insights' ); ?></button></p>
					</form>

					<section class="rwai-card rwai-section" aria-labelledby="rwai-export-h">
						<h2 id="rwai-export-h" class="rwai-card-title"><?php echo esc_html__( 'Export', 'reactwoo-ai-insights' ); ?></h2>
						<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rwai-row rwai-export">
							<input type="hidden" name="action" value="rwai_export_csv" />
							<?php wp_nonce_field( 'rwai_export_csv', '_wpnonce', false ); ?>
							<div class="rwai-row-label"><label for="rwai-export-range"><?php echo esc_html__( 'Download CSV', 'reactwoo-ai-insights' ); ?></label></div>
							<div class="rwai-row-field">
								<select id="rwai-export-range" name="range" class="rwai-input rwai-select">
									<?php foreach ( RWAI_Report::RANGES as $r ) : ?>
										<option value="<?php echo esc_attr( (string) $r ); ?>" <?php selected( RWAI_Report::DEFAULT_RANGE, $r ); ?>><?php echo esc_html( RWAI_Admin_Dashboard::range_label( $r ) ); ?></option>
									<?php endforeach; ?>
								</select>
								<button type="submit" class="rwai-btn rwai-btn--secondary"><?php echo RWAI_Admin_UI::icon_html( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup passed through wp_kses(). ?><span><?php echo esc_html__( 'Download CSV', 'reactwoo-ai-insights' ); ?></span></button>
								<p class="rwai-desc"><?php echo esc_html__( 'Exports the daily totals for the chosen range. No IP addresses or personal data are included.', 'reactwoo-ai-insights' ); ?></p>
							</div>
						</form>
					</section>

					<section class="rwai-card rwai-section rwai-danger" aria-labelledby="rwai-delete-h">
						<h2 id="rwai-delete-h" class="rwai-card-title"><?php echo RWAI_Admin_UI::icon_html( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup passed through wp_kses(). ?><?php echo esc_html__( 'Delete all data', 'reactwoo-ai-insights' ); ?></h2>
						<p class="rwai-card-desc"><?php echo esc_html__( 'Permanently deletes every count AI Insights has collected on this site. Your settings are kept. This cannot be undone.', 'reactwoo-ai-insights' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rwai-delete" data-rwai-delete>
							<input type="hidden" name="action" value="rwai_delete_data" />
							<?php wp_nonce_field( 'rwai_delete_data' ); ?>
							<label class="rwai-check"><input type="checkbox" name="rwai_confirm" value="1" required data-rwai-confirm /><span><?php echo esc_html__( 'I understand this permanently deletes all collected AI Insights data.', 'reactwoo-ai-insights' ); ?></span></label>
							<p class="rwai-delete-actions">
								<button type="submit" class="rwai-btn rwai-btn--danger" data-rwai-delete-button><?php echo esc_html__( 'Delete all data', 'reactwoo-ai-insights' ); ?></button>
								<span class="rwai-hint" data-rwai-delete-hint hidden><?php echo esc_html__( 'Tick the box to enable the button.', 'reactwoo-ai-insights' ); ?></span>
							</p>
						</form>
					</section>
				</div>

				<aside class="rwai-side">
					<section class="rwai-card rwai-about" aria-labelledby="rwai-about-h">
						<h2 id="rwai-about-h" class="rwai-card-title"><?php echo esc_html__( 'About AI Insights', 'reactwoo-ai-insights' ); ?></h2>
						<p><?php echo esc_html__( 'Counts are first-party and stored on this site only. No IP addresses or personal data are stored, and nothing is sent to ReactWoo.', 'reactwoo-ai-insights' ); ?></p>
						<p class="rwai-links">
							<a href="<?php echo esc_url( RWAI_Admin_UI::url( RWAI_Admin_UI::SLUG_DASHBOARD ) ); ?>"><?php echo esc_html__( 'Dashboard', 'reactwoo-ai-insights' ); ?></a>
							<a href="<?php echo esc_url( RWAI_Admin_UI::url( RWAI_Admin_UI::SLUG_ROBOTS ) ); ?>"><?php echo esc_html__( 'robots.txt Policy', 'reactwoo-ai-insights' ); ?></a>
						</p>
					</section>
				</aside>
			</div>
		</div>
		<?php
	}
}
