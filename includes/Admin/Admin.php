<?php
/**
 * The MouseWitness admin page: menu, return handling, the React screen.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Admin;

use MouseWitness\Connect\ConnectFlow;
use MouseWitness\Support\Environment;
use MouseWitness\Support\Options;
use MouseWitness\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * The screen is a React app (src/admin/, built into build/) that talks to the
 * REST routes in Rest.php. Without JavaScript the same page still works with
 * plain forms (admin-post.php, nonce and capability checked), in <noscript>.
 */
final class Admin {

	/** The screen's hook suffix and script handle prefix. */
	const HOOK   = 'toplevel_page_mousewitness';
	const HANDLE = 'mousewitness';

	/** Registers the admin hooks. */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_action( 'admin_init', array( ConnectFlow::class, 'maybe_handle_return' ) );
		add_action( 'admin_init', array( Sync::class, 'maybe_run_from_admin' ) );
		add_action( 'admin_init', array( self::class, 'privacy_text' ) );
		add_action( 'admin_post_mousewitness_connect', array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_mousewitness_disconnect', array( self::class, 'handle_disconnect' ) );
		add_action( 'admin_post_mousewitness_manual', array( self::class, 'handle_manual' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MOUSEWITNESS_FILE ), array( self::class, 'action_links' ) );
	}

	/** The top-level menu item. */
	public static function menu(): void {
		add_menu_page(
			__( 'MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			__( 'MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			'manage_options',
			ConnectFlow::PAGE,
			array( self::class, 'render' ),
			self::icon(),
			81
		);
	}

	/** The menu icon: the mascot's head, eyes cut out, as a data URI WordPress recolours. */
	public static function icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><ellipse fill="black" cx="5.4" cy="5.6" rx="3.2" ry="3.6" transform="rotate(-20 5.4 5.6)"/><ellipse fill="black" cx="14.6" cy="5.6" rx="3.2" ry="3.6" transform="rotate(20 14.6 5.6)"/><path fill="black" fill-rule="evenodd" d="M10 5c4.4 0 6.4 4 6.4 7.6 0 3.8-2.8 5.4-6.4 5.4s-6.4-1.6-6.4-5.4C3.6 9 5.6 5 10 5zM7.7 10.1a1.5 1.5 0 1 0 0 3 1.5 1.5 0 1 0 0-3zM12.3 10.1a1.5 1.5 0 1 0 0 3 1.5 1.5 0 1 0 0-3z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress requires menu icons as a data URI.
	}

	/**
	 * Our screen's body class: the white page and the band from edge to edge.
	 *
	 * @param string $classes Body classes.
	 */
	public static function body_class( $classes ): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && self::HOOK === $screen->id ) {
			$classes .= ' mousewitness-screen';
		}
		return (string) $classes;
	}

	/**
	 * The React app, on our screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ): void {
		if ( self::HOOK !== $hook || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! self::enqueue( 'admin' ) ) {
			return;
		}
		$api = untrailingslashit( MOUSEWITNESS_API_BASE );
		wp_add_inline_script(
			self::HANDLE . '-admin',
			'window.mousewitnessAdmin = ' . wp_json_encode(
				array(
					'status'  => Status::get( self::cached_remote() ),
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only code, looked up in a fixed list in JS.
					'notice'  => isset( $_GET['mousewitness_notice'] ) ? sanitize_key( wp_unslash( $_GET['mousewitness_notice'] ) ) : '',
					'home'    => home_url( '/' ),
					'host'    => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
					'mascot'  => MOUSEWITNESS_URL . 'assets/admin/mascot-white.svg',
					'logo'    => MOUSEWITNESS_URL . 'assets/admin/wordmark.svg',
					'plan'    => $api . '/plan',
					'service' => (string) wp_parse_url( $api, PHP_URL_HOST ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Enqueues one built entry (admin or widget) with Geist; false without a build.
	 *
	 * @param string $entry Entry name in build/.
	 */
	public static function enqueue( string $entry ): bool {
		$asset_file = MOUSEWITNESS_DIR . 'build/' . $entry . '.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return false;
		}
		$asset  = include $asset_file;
		$handle = self::HANDLE . '-' . $entry;
		wp_enqueue_script( $handle, MOUSEWITNESS_URL . 'build/' . $entry . '.js', $asset['dependencies'], $asset['version'], true );
		// Geist, shipped in the plugin (OFL), never fetched from a font service.
		wp_enqueue_style( self::HANDLE . '-fonts', MOUSEWITNESS_URL . 'assets/admin/fonts/fonts.css', array(), MOUSEWITNESS_VERSION );
		if ( file_exists( MOUSEWITNESS_DIR . 'build/' . $entry . '.css' ) ) {
			wp_enqueue_style( $handle, MOUSEWITNESS_URL . 'build/' . $entry . '.css', array( self::HANDLE . '-fonts' ), $asset['version'] );
			wp_style_add_data( $handle, 'rtl', 'replace' );
		}
		wp_set_script_translations( $handle, 'mousewitness-session-replay-recording-mouse-tracking-heatmaps', MOUSEWITNESS_DIR . 'languages' );
		return true;
	}

	/** MouseWitness's status of this site from the five-minute cache only, so the page never waits for it. */
	private static function cached_remote(): ?array {
		$cache = get_transient( Rest::CACHE_REMOTE );
		return is_array( $cache ) ? $cache : null;
	}

	/**
	 * "Settings" on the Plugins screen.
	 *
	 * @param array $links Action links.
	 */
	public static function action_links( $links ): array {
		$links = (array) $links;
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . ConnectFlow::PAGE ) ), esc_html__( 'Settings', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ) );
		return $links;
	}

	/** A notice code => [type, message]. */
	public static function notices(): array {
		return array(
			'connected'            => array( 'success', __( 'Connected. The recorder is on your pages.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'connect_cancelled'    => array( 'warning', __( 'Connect was cancelled. Nothing changed.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'connect_expired'      => array( 'error', __( 'That connection request expired or was not started here. Press Connect again.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'connect_again'        => array( 'error', __( 'That connection link was already used or has expired. Press Connect again.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'connect_blocked'      => array( 'error', __( 'Something between your site and mousewitness.com (a firewall or proxy) answered instead of MouseWitness. Ask your host to allow requests to mousewitness.com, or use the site key.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'connect_rate_limited' => array( 'error', __( 'Too many connection attempts. Wait a few minutes and press Connect again.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'connect_failed'       => array( 'error', __( 'Connecting did not work. Press Connect again, or use the site key.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'disconnected'         => array( 'success', __( 'Disconnected. The recorder is no longer on your pages.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'manual_saved'         => array( 'success', __( 'Site key saved. The recorder is now on your pages.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
			'key_invalid'          => array( 'error', __( 'This does not look like a MouseWitness site key (mw_ followed by 32 letters and digits).', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ),
		);
	}

	/** The message about a token this site can no longer read. The recorder keeps working, so it does not say otherwise. */
	public static function reconnect_message(): string {
		return __( 'WordPress’s security keys changed, so this site can no longer read its connection. Recording goes on with the last settings. Connect again to update settings and see odd sessions here.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
	}

	/** The message about a connection MouseWitness ended or that has to be renewed, or ''. */
	public static function ended_message(): string {
		$site  = Options::site();
		$error = $site['last_error'];
		if ( 'connected' === $site['mode'] && null === Sync::token() ) {
			return self::reconnect_message();
		}
		if ( is_array( $error ) && 'disconnected_revoked' === ( $error['code'] ?? '' ) && 'site_deleted' === ( $error['reason'] ?? '' ) ) {
			return __( 'This site was deleted in MouseWitness, so the recorder was removed from your pages. Connect again to keep recording.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
		}
		switch ( is_array( $error ) ? (string) ( $error['code'] ?? '' ) : '' ) {
			case 'disconnected_revoked':
			case 'disconnected_invalid':
				return __( 'MouseWitness ended this connection (disconnected in the app, or connected again elsewhere). The recorder was removed from your pages. Connect again to keep recording.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
			default:
				return '';
		}
	}

	/** The page: the React app's mount point, and the plain-form page for browsers without JavaScript. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// wp-header-end: WordPress moves other plugins' notices to this marker, above the app.
		echo '<div class="wrap mousewitness-wrap"><hr class="wp-header-end"><div id="mousewitness-app" class="mousewitness-root">';
		if ( ! file_exists( MOUSEWITNESS_DIR . 'build/admin.js' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The MouseWitness screen is missing its build files. Reinstall the plugin from WordPress.org.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) . '</p></div>';
		}
		echo '</div><noscript>';
		self::render_plain();
		echo '</noscript></div>';
	}

	/** The same page with plain forms, for browsers without JavaScript. */
	private static function render_plain(): void {
		$site    = Options::site();
		$notices = self::notices();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only code, looked up in a fixed list.
		$code = isset( $_GET['mousewitness_notice'] ) ? sanitize_key( wp_unslash( $_GET['mousewitness_notice'] ) ) : '';
		echo '<h1>' . esc_html__( 'MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) . '</h1>';
		if ( isset( $notices[ $code ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $notices[ $code ][0] ), esc_html( $notices[ $code ][1] ) );
		}
		$ended = self::ended_message();
		if ( '' !== $ended ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $ended ) );
		}
		echo '<div>';
		$problem = ConnectFlow::problem();
		if ( 'connected' === $site['mode'] ) {
			/* translators: %s: name of the MouseWitness site */
			echo '<p>' . esc_html( sprintf( __( 'Connected to %s.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), '' !== $site['site_name'] ? $site['site_name'] : (string) $site['site_key'] ) ) . '</p>';
			if ( '' !== $site['dashboard_url'] ) {
				echo '<p><a href="' . esc_url( $site['dashboard_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open in MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) . '</a></p>';
			}
			$moved = Environment::moved();
			if ( $moved ) {
				echo '<p>' . esc_html( Status::moved_message( (bool) $site['paused'] ) ) . '</p>';
			}
			if ( null === $problem && ( $moved || null === Sync::token() ) ) {
				self::form( 'mousewitness_connect', __( 'Connect again', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), 'primary' );
			}
			self::form( 'mousewitness_disconnect', __( 'Disconnect', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) );
		} else {
			if ( 'manual' === $site['mode'] ) {
				/* translators: %s: the site key, mw_… */
				echo '<p>' . esc_html( sprintf( __( 'Recording with the site key %s.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), (string) $site['site_key'] ) ) . '</p>';
			}
			if ( null === $problem ) {
				self::form( 'mousewitness_connect', __( 'Connect with MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), 'primary' );
			} else {
				echo '<p>' . esc_html( ConnectFlow::problem_message( $problem ) ) . '</p>';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'mousewitness_manual' );
			echo '<input type="hidden" name="action" value="mousewitness_manual">';
			echo '<p><label for="mousewitness-key">' . esc_html__( 'Or paste your site key', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) . '</label><br>';
			echo '<input type="text" class="regular-text code" id="mousewitness-key" name="mousewitness_key" autocomplete="off" spellcheck="false" placeholder="mw_…"> ';
			submit_button( __( 'Use this key', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), 'secondary', 'submit', false );
			echo '</p></form>';
		}
		echo '</div>';
	}

	/**
	 * A one-button form to admin-post.php.
	 *
	 * @param string $action Action (also the nonce action).
	 * @param string $label  Button label.
	 * @param string $type   Button type.
	 */
	private static function form( string $action, string $label, string $type = 'secondary' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( $action );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		submit_button( $label, $type, 'submit', false );
		echo '</form>';
	}

	/**
	 * Capability and nonce of an admin-post action, or stop.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can do this.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the page with a notice.
	 *
	 * @param string $notice Notice code.
	 */
	private static function back( string $notice ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                => ConnectFlow::PAGE,
					'mousewitness_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Connect: off to mousewitness.com (top-level navigation). */
	public static function handle_connect(): void {
		self::guard( 'mousewitness_connect' );
		$url = ConnectFlow::start();
		if ( is_wp_error( $url ) ) {
			self::back( 'connect_failed' );
		}
		$host = (string) wp_parse_url( MOUSEWITNESS_API_BASE, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				return array_merge( (array) $hosts, array( $host ) );
			}
		);
		wp_safe_redirect( $url );
		exit;
	}

	/** Disconnect. */
	public static function handle_disconnect(): void {
		self::guard( 'mousewitness_disconnect' );
		ConnectFlow::disconnect();
		self::back( 'disconnected' );
	}

	/** A pasted site key. */
	public static function handle_manual(): void {
		self::guard( 'mousewitness_manual' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guard(); the text is only matched against the key pattern (ManualKey), never stored or printed as given.
		$input = isset( $_POST['mousewitness_key'] ) ? (string) wp_unslash( $_POST['mousewitness_key'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$result = ConnectFlow::use_manual( $input );
		self::back( is_wp_error( $result ) ? 'key_invalid' : 'manual_saved' );
	}

	/** The suggested text for the site's privacy policy. */
	public static function privacy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			'<p>' . esc_html__( 'This site uses MouseWitness (mousewitness.com) to record how visitors use its pages: mouse movements, clicks, scrolling and the page as shown, so we can find and fix what goes wrong. Typed text is not recorded. With a cookie banner, recording starts only after you agree to statistics cookies.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) . '</p>'
		);
	}
}
