<?php
/**
 * Prints the MouseWitness recorder in <head>.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Snippet;

use MouseWitness\Consent\Bridge;
use MouseWitness\Consent\CmpDetector;
use MouseWitness\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * ── THE TAG IS THE PAYLOAD'S, REBUILT FROM VALIDATED VALUES ────────────────
 *
 * MouseWitness sends `snippet.html` (the install guide's tag) together with
 * its parts: `src`, `site_key`, `consent`. The plugin prints the same tag from
 * those parts, each validated (src one of two fixed URLs, the key
 * `^mw_[a-f0-9]{32}$`), through wp_print_script_tag(), which escapes every
 * attribute: never remote HTML echoed into every page.
 *
 *   <script async src="https://mousewitness.com/mw.js" data-site="mw_…"
 *           [data-consent="api"] + attributes that keep optimisers away>
 *
 * ── CONSENT ────────────────────────────────────────────────────────────────
 *
 * With the WP Consent API or a readable cookie banner on the site, the tag gets
 * `data-consent="api"` (the loader then waits) and a small inline script before
 * it relays the banner's statistics choice: window.mousewitness('consent',
 * true|false). Without any, the tag is exactly as the payload says. With the
 * Usercentrics banner of the Cookiebot plugin it has no attribute: the recorder
 * then waits for Google Consent Mode, the signal that banner gives.
 *
 * ── WHERE ──────────────────────────────────────────────────────────────────
 *
 * Public front-end pages only: never the admin, login, REST, AJAX, cron,
 * feeds, embeds, the customizer preview or a page builder's editor; not for
 * logged-in visitors unless the setting says so, and never for those who edit
 * the site; never on an excluded path.
 */
final class Loader {

	/**
	 * Whether the tag was printed on this request (it is printed once).
	 *
	 * @var bool
	 */
	private static $printed = false;

	/** Hooks the printer once WordPress knows what page this is. */
	public static function register(): void {
		add_action( 'wp', array( self::class, 'hook_head' ) );
		// A banner switched on or off changes the tag: cached pages must follow.
		add_action( 'activated_plugin', array( self::class, 'plugin_toggled' ) );
		add_action( 'deactivated_plugin', array( self::class, 'plugin_toggled' ) );
	}

	/** Adds the wp_head callback at the right priority. */
	public static function hook_head(): void {
		if ( ! self::should_output() ) {
			return;
		}
		$priority = (int) apply_filters( 'mousewitness_head_priority', CmpDetector::head_priority() );
		add_action( 'wp_head', array( self::class, 'print' ), $priority );
	}

	/**
	 * Purges page caches when a consent plugin is switched on or off.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public static function plugin_toggled( $plugin ): void {
		if ( CmpDetector::is_consent_plugin( (string) $plugin ) && self::prints( Options::site() ) ) {
			CachePurge::all();
		}
	}

	/**
	 * Whether a site state prints a tag at all (on a page that qualifies).
	 *
	 * @param array $site Options::site().
	 */
	public static function prints( array $site ): bool {
		return in_array( $site['mode'], array( 'connected', 'manual' ), true )
			&& null !== $site['site_key']
			&& null !== $site['src']
			&& ! $site['paused'];
	}

	/**
	 * What the printed tag depends on; a change means cached pages are stale.
	 *
	 * @param array $site Options::site().
	 */
	public static function fingerprint( array $site ): string {
		return self::prints( $site ) ? $site['src'] . '|' . $site['site_key'] . '|' . $site['consent'] : '';
	}

	/** Whether this request gets the recorder. */
	public static function should_output(): bool {
		$ok = self::prints( Options::site() ) && self::is_public_page();
		if ( $ok ) {
			$settings = Options::settings();
			// edit_others_posts: administrators, editors and shop managers. They see drafts and the admin bar here.
			if ( is_user_logged_in() && ( ! $settings['record_logged_in'] || current_user_can( 'edit_others_posts' ) ) ) {
				$ok = false;
			} elseif ( self::is_excluded( self::request_path(), $settings['exclude_paths'] ) ) {
				$ok = false;
			}
		}
		/**
		 * Whether the MouseWitness recorder is printed on this request.
		 *
		 * @param bool $ok Default decision.
		 */
		return (bool) apply_filters( 'mousewitness_output_snippet', $ok );
	}

	/** A page a visitor sees: not the admin, login, REST, AJAX, cron, a feed, an embed or an editor preview. */
	public static function is_public_page(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_login() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || wp_is_json_request() ) {
			return false;
		}
		if ( is_feed() || is_embed() || is_robots() || is_trackback() || is_favicon() || is_customize_preview() ) {
			return false;
		}
		if ( function_exists( 'amp_is_request' ) && amp_is_request() ) {
			return false;
		}
		// Page builders render the page inside their editor; recording it would replay every edit.
		foreach ( array( 'elementor-preview', 'et_fb', 'fl_builder', 'ct_builder', 'bricks', 'breakdance', 'brizy-edit-iframe', 'vc_editable', 'tve', 'customize_changeset_uuid' ) as $flag ) {
			if ( isset( $_GET[ $flag ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only, nothing is read or stored.
				return false;
			}
		}
		return true;
	}

	/** The path of this request, decoded and lowercased, for the exclusion patterns. */
	public static function request_path(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with the patterns, never stored or printed.
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		return Options::lower( rawurldecode( is_string( $path ) && '' !== $path ? $path : '/' ) );
	}

	/**
	 * Whether a path matches one of the excluded patterns.
	 *
	 * Patterns are paths as in the address bar; `*` stands for anything, and a
	 * trailing slash does not matter. `/checkout/*` also covers `/checkout`.
	 *
	 * @param string   $path     Request path.
	 * @param string[] $patterns Options::sanitize_path() results.
	 */
	public static function is_excluded( string $path, array $patterns ): bool {
		$trim = static function ( string $value ): string {
			return strlen( $value ) > 1 ? rtrim( $value, '/' ) : $value;
		};
		$path = $trim( '/' . ltrim( Options::lower( $path ), '/' ) );
		foreach ( $patterns as $pattern ) {
			$pattern = $trim( Options::lower( (string) $pattern ) );
			if ( '' === $pattern ) {
				continue;
			}
			$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#D';
			if ( preg_match( $regex, $path ) || ( '/*' === substr( $pattern, -2 ) && $path === $trim( substr( $pattern, 0, -2 ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The consent attribute: `api` when a banner's choice is relayed, else the
	 * payload's (`api` or `none`; Consent Mode has no attribute). The Usercentrics
	 * banner can only be read through Consent Mode, whatever the payload says.
	 *
	 * @param array    $site    Options::site().
	 * @param string[] $sources CmpDetector::sources().
	 */
	public static function consent_attribute( array $site, array $sources ): ?string {
		if ( ! empty( $sources ) ) {
			return 'api';
		}
		if ( CmpDetector::usercentrics() ) {
			return null;
		}
		return in_array( $site['consent'], array( 'api', 'none' ), true ) ? $site['consent'] : null;
	}

	/**
	 * The attributes of the recorder's tag.
	 *
	 * @param array       $site    Options::site().
	 * @param string|null $consent consent_attribute().
	 */
	public static function tag_attributes( array $site, ?string $consent ): array {
		$attributes = array(
			'async'     => true,
			'src'       => $site['src'],
			'data-site' => $site['site_key'],
		);
		if ( 'api' === $consent || 'none' === $consent ) {
			$attributes['data-consent'] = $consent;
		}
		return array_merge( $attributes, self::opt_out_attributes() );
	}

	/** Prints the consent relay (when a banner is there) and the recorder, once. */
	public static function print(): void {
		$site = Options::site();
		if ( self::$printed || ! self::prints( $site ) ) {
			return;
		}
		self::$printed = true;
		$sources       = CmpDetector::sources();
		if ( ! empty( $sources ) ) {
			wp_print_inline_script_tag( Bridge::javascript( $sources ), self::opt_out_attributes() );
		}
		wp_print_script_tag( self::tag_attributes( $site, self::consent_attribute( $site, $sources ) ) );
	}

	/**
	 * Attributes that tell performance plugins to leave the scripts alone.
	 *
	 * Delaying the recorder "until interaction" loses exactly the visits that
	 * leave without one; bundling it breaks the self-check. Each attribute is
	 * one tool's documented opt-out (Cloudflare Rocket Loader, LiteSpeed, WP
	 * Rocket, PageSpeed, Jetpack Boost, WP Meteor, NitroPack, WP Fastest Cache).
	 */
	public static function opt_out_attributes(): array {
		/**
		 * Attributes added to the scripts the plugin prints.
		 *
		 * @param array $attributes Attribute name => value (true for a bare attribute).
		 */
		return (array) apply_filters(
			'mousewitness_script_attributes',
			array(
				'data-cfasync'             => 'false',
				'data-no-optimize'         => '1',
				'data-no-defer'            => '1',
				'data-no-minify'           => '1',
				'data-pagespeed-no-defer'  => true,
				'data-jetpack-boost'       => 'ignore',
				'data-wpmeteor-nooptimize' => 'true',
				'data-wpfc-render'         => 'false',
				'nowprocket'               => true,
				'nitro-exclude'            => true,
			)
		);
	}
}
