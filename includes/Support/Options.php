<?php
/**
 * The plugin's options, each with its defaults and its sanitiser.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Three options, because they are read at three different times.
 *
 * Options:
 *   mousewitness_connection  the encrypted token and the URLs it was issued
 *                            for. Read only by the admin and the hourly
 *                            refresh, so NOT autoloaded.
 *   mousewitness_site        what the snippet is built from (the last good
 *                            payload, reduced) and the state shown to the
 *                            admin. Every front-end page needs it: autoloaded.
 *   mousewitness_settings    what the site owner chose.
 *
 * Nothing in here is trusted on read: the getters merge defaults over what is
 * stored and re-validate every value that reaches a page.
 */
final class Options {

	const CONNECTION = 'mousewitness_connection';
	const SITE       = 'mousewitness_site';
	const SETTINGS   = 'mousewitness_settings';

	/** Every option the plugin writes (uninstall deletes them). */
	const ALL = array( self::CONNECTION, self::SITE, self::SETTINGS );

	/** At most this many excluded paths, each at most this many characters. */
	const MAX_PATHS       = 50;
	const MAX_PATH_LENGTH = 200;

	/**
	 * The connection, or an empty array when the site is not connected.
	 *
	 * @return array{token?:string,connection_id?:string,site_url?:string,return_url?:string,connected_at?:int}
	 */
	public static function connection(): array {
		$value = get_option( self::CONNECTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Stores the connection. The token arrives already encrypted.
	 *
	 * @param array $connection Connection fields.
	 */
	public static function set_connection( array $connection ): void {
		update_option( self::CONNECTION, $connection, false );
	}

	/** Forgets the connection, token included. */
	public static function clear_connection(): void {
		delete_option( self::CONNECTION );
	}

	/** The defaults of the site option. `mode` is '' (nothing installed), 'connected' or 'manual'. */
	public static function default_site(): array {
		return array(
			'mode'             => '',
			'site_key'         => null,
			'src'              => null,
			'consent'          => 'consent_mode',
			'site_id'          => '',
			'site_name'        => '',
			'dashboard_url'    => '',
			'recording_state'  => 'active',
			'recording_reason' => null,
			'refresh_after'    => HOUR_IN_SECONDS,
			'synced_at'        => 0,
			'last_error'       => null,
			'invalid_since'    => 0,
			'self_check'       => null,
			'paused'           => false,
		);
	}

	/** What the snippet is built from, with defaults, re-validated. */
	public static function site(): array {
		$value = get_option( self::SITE, array() );
		$site  = array_merge( self::default_site(), is_array( $value ) ? $value : array() );
		// An option is writable by anything with database access, and these end up in every page.
		$site['site_key'] = Validate::site_key( $site['site_key'] );
		$site['src']      = Validate::src( $site['src'] );
		$site['consent']  = Validate::consent( $site['consent'] );
		$site['mode']     = in_array( $site['mode'], array( 'connected', 'manual' ), true ) ? $site['mode'] : '';
		return $site;
	}

	/**
	 * Drops what this request remembers of our options, so the next read sees the database.
	 *
	 * WordPress reads an option once per request. A request that waited for an
	 * HTTP answer would otherwise act on, and write back, what was true before
	 * someone pressed Disconnect in the meantime.
	 */
	public static function forget_cached(): void {
		foreach ( array( self::CONNECTION, self::SITE, 'alloptions', 'notoptions' ) as $key ) {
			wp_cache_delete( $key, 'options' );
		}
	}

	/**
	 * Merges changes into the site option as it is now, not as this request first read it.
	 *
	 * @param array $changes Fields to change.
	 */
	public static function update_site( array $changes ): array {
		self::forget_cached();
		$site = array_intersect_key( array_merge( self::site(), $changes ), self::default_site() );
		update_option( self::SITE, $site, true );
		return $site;
	}

	/** The site owner's choices, with defaults. */
	public static function settings(): array {
		$value = get_option( self::SETTINGS, array() );
		return self::sanitize_settings( is_array( $value ) ? $value : array() );
	}

	/** The defaults: logged-in visitors are not recorded, no path is excluded. */
	public static function default_settings(): array {
		return array(
			'record_logged_in' => false,
			'exclude_paths'    => array(),
		);
	}

	/**
	 * Saves the settings after sanitising them.
	 *
	 * @param array $settings Untrusted settings.
	 */
	public static function save_settings( array $settings ): array {
		$clean = self::sanitize_settings( array_merge( self::settings(), $settings ) );
		update_option( self::SETTINGS, $clean, true );
		return $clean;
	}

	/**
	 * Every setting forced into its allowed values.
	 *
	 * @param array $input Untrusted settings.
	 */
	public static function sanitize_settings( array $input ): array {
		$defaults = self::default_settings();
		$out      = array(
			'record_logged_in' => array_key_exists( 'record_logged_in', $input ) ? rest_sanitize_boolean( $input['record_logged_in'] ) : $defaults['record_logged_in'],
			'exclude_paths'    => array(),
		);
		$paths    = $input['exclude_paths'] ?? array();
		if ( is_string( $paths ) ) {
			$paths = preg_split( '/[\r\n,]+/', $paths );
		}
		foreach ( (array) $paths as $path ) {
			$path = self::sanitize_path( $path );
			if ( null !== $path && ! in_array( $path, $out['exclude_paths'], true ) ) {
				$out['exclude_paths'][] = $path;
			}
			if ( count( $out['exclude_paths'] ) >= self::MAX_PATHS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Lowercase, for paths: the same on both sides of a comparison. WordPress
	 * has no replacement for mb_strtolower(), so hosts without mbstring
	 * lowercase A to Z only.
	 *
	 * @param string $value Text.
	 */
	public static function lower( string $value ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/**
	 * What someone typed as an excluded page, as the path pattern it means, or
	 * null when it means none. Used on save only: decoding twice would change it.
	 *
	 * Accepts a full address of THIS site (also without https://) and an encoded
	 * path as copied from the address bar. Refuses other hosts, and anything
	 * with a query: only the path is compared, and `/?page_id=12` would exclude
	 * the home page.
	 *
	 * @param string $line One line of the field.
	 */
	public static function path_from_input( string $line ): ?string {
		$line = (string) strtok( trim( $line ) . '#', '#' ); // A page and its anchors are one page.
		if ( false !== strpos( $line, '?' ) ) {
			return null;
		}
		$home = (string) strtok( Environment::address_key( home_url() ), '/' );
		if ( preg_match( '~^(https?://)?(?:www\.)?([^/]+)(/.*)?$~iD', $line, $parts )
			&& ( '' !== $parts[1] || strtolower( $parts[2] ) === $home ) ) {
			if ( strtolower( $parts[2] ) !== $home ) {
				return null;
			}
			$line = $parts[3] ?? '/';
		}
		return self::sanitize_path( rawurldecode( $line ) );
	}

	/**
	 * One excluded path, decoded: starts with '/', letters and digits of any
	 * script, spaces and `/ - _ . ~ *` only. Runs on every read too, so its own
	 * result must pass unchanged.
	 *
	 * @param mixed $path Untrusted pattern.
	 */
	public static function sanitize_path( $path ): ?string {
		if ( ! is_string( $path ) ) {
			return null;
		}
		$path = trim( $path );
		if ( '' === $path ) {
			return null;
		}
		if ( '/' !== $path[0] ) {
			$path = '/' . $path;
		}
		$path = self::lower( $path );
		// No match for text that is not UTF-8 either (preg_match() returns false).
		return preg_match( '#^/[\p{L}\p{M}\p{N}/_.~* -]{0,' . ( self::MAX_PATH_LENGTH - 1 ) . '}$#uD', $path ) ? $path : null;
	}
}
