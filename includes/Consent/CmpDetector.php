<?php
/**
 * Finds the site's consent signal: the WP Consent API or a known cookie banner.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * The sources the consent relay (Bridge) can read, in the order it asks them.
 * The WP Consent API comes first: Complianz, CookieYes, Borlabs and Cookiebot
 * feed it when it is installed, and it is the one documented, banner-neutral
 * signal. Each banner's own signal follows. Real Cookie Banner does not feed it
 * and is only read directly.
 *
 * The Cookiebot plugin runs two products. With a Usercentrics ID it shows the
 * Usercentrics banner, which has no window.Cookiebot and tells the WP Consent
 * API nothing about statistics: waiting for either would mean never recording.
 * Google Consent Mode is that banner's signal, and the recorder reads it itself.
 */
final class CmpDetector {

	/** Plugin folders (WordPress.org slugs) => source id. */
	const PLUGINS = array(
		'wp-consent-api'         => 'wp_consent_api',
		'complianz-gdpr'         => 'complianz',
		'complianz-gdpr-premium' => 'complianz',
		'cookie-law-info'        => 'cookieyes',
		'cookiebot'              => 'cookiebot',
		'borlabs-cookie'         => 'borlabs',
		'real-cookie-banner'     => 'real_cookie_banner',
		'real-cookie-banner-pro' => 'real_cookie_banner',
	);

	/** Source id => name shown to the admin. The order is the order the relay asks them in. */
	const NAMES = array(
		'wp_consent_api'     => 'WP Consent API',
		'complianz'          => 'Complianz',
		'cookieyes'          => 'CookieYes',
		'cookiebot'          => 'Cookiebot',
		'borlabs'            => 'Borlabs Cookie',
		'real_cookie_banner' => 'Real Cookie Banner',
	);

	/** The unique name of the service the site owner adds in Real Cookie Banner (Bridge asks for it). */
	const RCB_SERVICE = 'mousewitness';

	/** What a Cookiebot ID looks like, as the Cookiebot plugin tells it from a Usercentrics ID (not anchored there either). */
	const COOKIEBOT_ID = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/';

	/** Fragments of function and class names banners hook into wp_head with. The short ones only at the start of a word: "sticky" is no banner. */
	const CALLBACK_HINTS = '/cookiebot|cookieyes|cookie_law|complianz|cmplz|borlabs|realcookiebanner|wp_consent|(?<![a-z0-9])(?:cky|rcb)/';

	/** The active sources, in relay order. */
	public static function sources(): array {
		$found = array();
		foreach ( self::active_plugins() as $plugin ) {
			$slug = strtok( (string) $plugin, '/' );
			if ( isset( self::PLUGINS[ $slug ] ) ) {
				$found[] = self::PLUGINS[ $slug ];
			}
		}
		if ( function_exists( 'wp_has_consent' ) ) {
			$found[] = 'wp_consent_api';
		}
		if ( self::usercentrics() ) {
			$found = array_diff( $found, array( 'cookiebot', 'wp_consent_api' ) );
		}
		$ordered = array_values( array_intersect( array_keys( self::NAMES ), $found ) );
		/**
		 * The consent sources the relay reads, in order. Empty: the tag is printed as the payload says.
		 *
		 * @param string[] $sources Source ids (keys of CmpDetector::NAMES).
		 */
		$filtered = apply_filters( 'mousewitness_consent_sources', $ordered );
		return array_values( array_intersect( array_keys( self::NAMES ), (array) $filtered ) );
	}

	/** Names of the active sources, for the admin. */
	public static function names(): array {
		return array_map(
			static function ( $id ) {
				return self::NAMES[ $id ];
			},
			self::sources()
		);
	}

	/** Whether the Cookiebot plugin is active with a Usercentrics ID, so it shows the Usercentrics banner. */
	public static function usercentrics(): bool {
		$active = false;
		foreach ( self::active_plugins() as $plugin ) {
			$active = $active || 'cookiebot' === strtok( (string) $plugin, '/' );
		}
		if ( ! $active ) {
			return false;
		}
		// The site's ID, else the network's: the order the Cookiebot plugin reads them in.
		$id = get_option( 'cookiebot-cbid', '' );
		$id = empty( $id ) && is_multisite() ? get_site_option( 'cookiebot-cbid', '' ) : $id;
		return is_string( $id ) && '' !== $id && ! preg_match( self::COOKIEBOT_ID, $id );
	}

	/**
	 * What keeps the visitor's choice from reaching the recorder, or null. For the admin.
	 *
	 * @return string|null rcb_service, no_banner, usercentrics or null.
	 */
	public static function problem(): ?string {
		$sources = self::sources();
		if ( in_array( 'real_cookie_banner', $sources, true ) && ! self::rcb_service_exists() ) {
			return 'rcb_service';
		}
		if ( array( 'wp_consent_api' ) === $sources && function_exists( 'wp_get_consent_type' ) && ! wp_get_consent_type() ) {
			return 'no_banner';
		}
		return empty( $sources ) && self::usercentrics() ? 'usercentrics' : null;
	}

	/**
	 * What to tell the administrator about a problem.
	 *
	 * @param string|null $problem problem().
	 */
	public static function problem_message( ?string $problem ): string {
		switch ( $problem ) {
			case 'rcb_service':
				return __( 'Real Cookie Banner found, but it has no service for MouseWitness yet, so nothing is recorded. In Real Cookie Banner, add a service in the Statistics group with the unique name mousewitness. Recording then waits for the visitor’s consent.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
			case 'no_banner':
				return __( 'WP Consent API is active, but we found no cookie banner that uses it. Without one, nothing is recorded. Activate a cookie banner, or deactivate the WP Consent API.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
			case 'usercentrics':
				return __( 'Usercentrics banner found. MouseWitness reads the visitor’s choice through Google Consent Mode, so keep Consent Mode switched on in Usercentrics. Without it, nothing is recorded.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
			default:
				return '';
		}
	}

	/** Whether Real Cookie Banner has the service the relay asks for. Unknown counts as no: the admin then sees the hint. */
	private static function rcb_service_exists(): bool {
		if ( ! function_exists( 'wp_rcb_consent_given' ) ) {
			return false;
		}
		try {
			$answer = wp_rcb_consent_given( self::RCB_SERVICE );
		} catch ( \Throwable $e ) {
			return false; // Another plugin's code: its errors must not break this screen.
		}
		return is_array( $answer ) && ! empty( $answer['cookie'] );
	}

	/**
	 * Whether a plugin basename is a consent plugin.
	 *
	 * @param string $plugin Plugin basename (folder/file.php).
	 */
	public static function is_consent_plugin( string $plugin ): bool {
		return isset( self::PLUGINS[ strtok( $plugin, '/' ) ] );
	}

	/** Active plugins, network-wide ones included. */
	private static function active_plugins(): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return $active;
	}

	/**
	 * The wp_head priority of the recorder: after the banner, so its defaults
	 * (Consent Mode, the WP Consent API) exist when the recorder starts.
	 */
	public static function head_priority(): int {
		$priority = empty( self::sources() ) ? 1 : 10; // Banner scripts enqueued for <head> print at priority 9.
		$inline   = self::inline_banner_priority();
		if ( null !== $inline && $inline >= $priority ) {
			$priority = $inline < PHP_INT_MAX ? $inline + 1 : PHP_INT_MAX; // One more would be a float.
		}
		return $priority;
	}

	/** The highest wp_head priority a banner callback is registered at, or null. */
	private static function inline_banner_priority(): ?int {
		global $wp_filter;
		if ( ! isset( $wp_filter['wp_head'] ) || ! is_object( $wp_filter['wp_head'] ) ) {
			return null;
		}
		$found = null;
		foreach ( $wp_filter['wp_head']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$name = strtolower( self::callback_name( $callback['function'] ) );
				if ( ( null === $found || (int) $priority > $found ) && preg_match( self::CALLBACK_HINTS, $name ) ) {
					$found = (int) $priority;
				}
			}
		}
		return $found;
	}

	/**
	 * A readable name for a hooked callback.
	 *
	 * @param mixed $callback Callback.
	 */
	private static function callback_name( $callback ): string {
		if ( is_string( $callback ) ) {
			return $callback;
		}
		if ( is_array( $callback ) && 2 === count( $callback ) ) {
			$owner = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
			return $owner . '::' . (string) $callback[1];
		}
		return is_object( $callback ) && ! ( $callback instanceof \Closure ) ? get_class( $callback ) : '';
	}
}
