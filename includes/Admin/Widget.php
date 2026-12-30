<?php
/**
 * The MouseWitness widget on the WordPress Dashboard.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Admin;

use MouseWitness\Connect\ConnectFlow;
use MouseWitness\Support\Options;
use MouseWitness\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * The three latest odd sessions, for administrators only (the odd sessions
 * come through the same capability- and nonce-checked REST route as the
 * screen). The widget draws itself from that route; PHP prints only the
 * mount point and what it needs to know without a request.
 */
final class Widget {

	const ID = 'mousewitness_odd_sessions';

	/** Registers the hooks. */
	public static function register(): void {
		add_action( 'wp_dashboard_setup', array( self::class, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/** Adds the widget, for administrators only. */
	public static function add(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( self::ID, __( 'MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), array( self::class, 'render' ) );
		self::to_top();
	}

	/**
	 * Puts the widget first in its column, as WordPress's handbook shows. An
	 * order the user dragged themselves (saved per user) still wins.
	 */
	private static function to_top(): void {
		global $wp_meta_boxes;
		$core = $wp_meta_boxes['dashboard']['normal']['core'] ?? null;
		if ( ! is_array( $core ) || ! isset( $core[ self::ID ] ) ) {
			return;
		}
		$wp_meta_boxes['dashboard']['normal']['core'] = array( self::ID => $core[ self::ID ] ) + $core; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the documented way to order Dashboard widgets.
	}

	/** The mount point. */
	public static function render(): void {
		echo '<div id="mousewitness-widget" class="mousewitness-root"></div><noscript><p style="padding:0 12px">';
		printf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=' . ConnectFlow::PAGE ) ),
			esc_html__( 'Open MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
		);
		echo '</p></noscript>';
	}

	/**
	 * The widget's script, on the Dashboard only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ): void {
		if ( 'index.php' !== $hook || ! current_user_can( 'manage_options' ) || ! Admin::enqueue( 'widget' ) ) {
			return;
		}
		$site = Options::site();
		$api  = untrailingslashit( MOUSEWITNESS_API_BASE );
		// A token this site can no longer read shows nothing: the widget then offers Connect, as the screen does.
		$mode = 'connected' === $site['mode'] && null === Sync::token() ? '' : $site['mode'];
		wp_add_inline_script(
			Admin::HANDLE . '-widget',
			'window.mousewitnessWidget = ' . wp_json_encode(
				array(
					'mode'      => $mode,
					'recording' => array(
						'state'  => $site['recording_state'],
						'reason' => $site['recording_reason'],
					),
					'site'      => array(
						'name'          => $site['site_name'],
						'dashboard_url' => $site['dashboard_url'],
					),
					'host'      => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
					'screen'    => admin_url( 'admin.php?page=' . ConnectFlow::PAGE ),
					'mascot'    => MOUSEWITNESS_URL . 'assets/admin/mascot-white.svg',
					'plan'      => $api . '/plan',
				)
			) . ';',
			'before'
		);
	}
}
