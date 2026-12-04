<?php
/**
 * Free edition: one polite, dismissible request for a WordPress.org review, shown only to
 * admins, only on the Dashboard, Plugins and this plugin's own page, and only after the
 * plugin has been in use for a week and has done some work.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Review {

	const OPTION   = 'sc_review';
	const URL      = 'https://wordpress.org/support/plugin/miyuru-ai-content-assistant/reviews/#new-post';
	const MIN_DAYS = 7;
	const MIN_USES = 10;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	private static function state() {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		if ( empty( $s['since'] ) ) {
			$s['since'] = time();
			update_option( self::OPTION, $s, false );
		}
		return $s;
	}

	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked below.
		$do = isset( $_GET['sc_review'] ) ? sanitize_key( $_GET['sc_review'] ) : '';
		if ( ! $do || ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'sc_review' ) ) {
			return;
		}
		$s = self::state();
		if ( 'later' === $do ) {
			$s['snooze'] = time() + 30 * DAY_IN_SECONDS;
		} else {
			$s['done'] = 1;
		}
		update_option( self::OPTION, $s, false );
		if ( 'rate' === $do ) {
			wp_redirect( self::URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Fixed WordPress.org URL.
			exit;
		}
		wp_safe_redirect( remove_query_arg( array( 'sc_review', '_wpnonce' ) ) );
		exit;
	}

	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'toplevel_page_' . SC_Admin::PAGE ), true ) ) {
			return;
		}
		$s = self::state();
		if ( ! empty( $s['done'] ) || ( ! empty( $s['snooze'] ) && time() < $s['snooze'] ) || time() - (int) $s['since'] < self::MIN_DAYS * DAY_IN_SECONDS ) {
			return;
		}
		$uses = count( (array) get_option( SC_Log::OPTION, array() ) );
		if ( $uses < self::MIN_USES ) {
			return;
		}
		$link = function ( $do ) {
			return wp_nonce_url( add_query_arg( 'sc_review', $do ), 'sc_review' );
		};
		?>
		<div class="notice notice-info">
			<p>
				<?php
				printf(
					/* translators: %d: number of AI actions. */
					esc_html__( 'Your AI has done %d things on this site with Miyuru AI Content Assistant. If it saves you time, a short review on WordPress.org helps other people find it.', 'site-commander' ),
					(int) $uses
				);
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $link( 'rate' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Leave a review', 'site-commander' ); ?></a>
				<a class="button" href="<?php echo esc_url( $link( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'site-commander' ); ?></a>
				<a href="<?php echo esc_url( $link( 'done' ) ); ?>" style="margin-left:8px"><?php esc_html_e( 'I already did / don\'t ask again', 'site-commander' ); ?></a>
			</p>
		</div>
		<?php
	}
}
