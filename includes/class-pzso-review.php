<?php
/**
 * Discreet, dismissible review request shown on the Pinzell Sync for Odoo settings screen after 7 days of use.
 *
 * No incentives, no blocking, no repeated nagging: "Not now" hides it for 30 days and
 * "I already did" hides it permanently. Complies with the WordPress.org plugin guidelines.
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Review request notice.
 */
class PZSO_Review {

	const OPT_SINCE  = 'pzso_review_since';
	const OPT_STATE  = 'pzso_review_state';
	const DELAY      = 7 * DAY_IN_SECONDS;
	const LATER      = 30 * DAY_IN_SECONDS;
	const REVIEW_URL = 'https://wordpress.org/support/plugin/pinzell-sync-for-odoo/reviews/#new-post';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_set_since' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_pzso_review', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Stores the activation time on activation (kept if it already exists, e.g. on reactivation).
	 */
	public static function activate() {
		if ( ! get_option( self::OPT_SINCE ) ) {
			add_option( self::OPT_SINCE, time(), '', false );
		}
	}

	/**
	 * For sites where the plugin was already active before this feature existed: start counting on the first admin load.
	 */
	public static function maybe_set_since() {
		if ( ! get_option( self::OPT_SINCE ) ) {
			add_option( self::OPT_SINCE, time(), '', false );
		}
	}

	/**
	 * Whether the current screen belongs to this plugin.
	 *
	 * @return bool
	 */
	private static function is_plugin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return 'woocommerce_page_pzso' === $screen->id;
	}

	/**
	 * Whether the notice should be shown now.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_plugin_screen() ) {
			return false;
		}
		$since = (int) get_option( self::OPT_SINCE );
		if ( ! $since || time() < $since + self::DELAY ) {
			return false;
		}
		$state = get_option( self::OPT_STATE, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		if ( ! empty( $state['done'] ) ) {
			return false;
		}
		if ( ! empty( $state['later_until'] ) && time() < (int) $state['later_until'] ) {
			return false;
		}
		return true;
	}

	/**
	 * URL of an action, protected with a nonce.
	 *
	 * @param string $do Action name.
	 * @return string
	 */
	private static function action_url( $do ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'    => 'pzso_review',
					'pzso_review' => $do,
				),
				admin_url( 'admin-post.php' )
			),
			'pzso_review_' . $do
		);
	}

	/**
	 * Prints the notice.
	 */
	public static function notice() {
		if ( ! self::should_show() ) {
			return;
		}
		echo '<div class="notice notice-info pzso-review-notice"><p>';
		echo esc_html__( 'You have been using Pinzell Sync for Odoo for a week. If it is useful to your store, would you leave a short review on WordPress.org? It helps other stores find the plugin.', 'pinzell-sync-for-odoo' );
		echo '</p><p>';
		echo '<a class="button" href="' . esc_url( self::action_url( 'review' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Leave a review', 'pinzell-sync-for-odoo' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( self::action_url( 'later' ) ) . '">' . esc_html__( 'Not now', 'pinzell-sync-for-odoo' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( self::action_url( 'done' ) ) . '">' . esc_html__( 'I already did', 'pinzell-sync-for-odoo' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Handles the three buttons.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pinzell-sync-for-odoo' ), 403 );
		}
		$do = isset( $_GET['pzso_review'] ) ? sanitize_key( wp_unslash( $_GET['pzso_review'] ) ) : '';
		if ( ! in_array( $do, array( 'review', 'later', 'done' ), true ) ) {
			wp_die( esc_html__( 'Unknown action.', 'pinzell-sync-for-odoo' ), 400 );
		}
		check_admin_referer( 'pzso_review_' . $do );

		$state = get_option( self::OPT_STATE, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		if ( 'later' === $do ) {
			$state['later_until'] = time() + self::LATER;
			update_option( self::OPT_STATE, $state, false );
		} else {
			// "I already did", or "Leave a review" (which opens the review form): the notice is not shown again.
			$state['done'] = 1;
			update_option( self::OPT_STATE, $state, false );
		}

		if ( 'review' === $do ) {
			wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- external WordPress.org URL, constant.
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=pzso' ) );
		exit;
	}
}
