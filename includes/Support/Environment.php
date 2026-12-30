<?php
/**
 * Where this site is, and whether Connect can work here.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Support;

defined( 'ABSPATH' ) || exit;

/**
 * ── WHAT MOUSEWITNESS ACCEPTS AS site_url AND return_url ───────────────────
 *
 * The site_url is home_url() without its trailing slash: https, a public domain, no
 * port, query, fragment or credentials. Dev hosts (localhost, *.localhost,
 * *.test, *.local, 127.0.0.1; no IPv6) may use http and a port. return_url is
 * this plugin's page on the SAME origin, under the site's path. When the admin
 * lives on another origin than the site (WordPress Address ≠ Site Address),
 * Connect cannot work and the manual site key is the way.
 *
 * ── A COPIED SITE MUST NOT RECORD AS THE ORIGINAL ──────────────────────────
 *
 * Staging tools clone the database, connection included. The URL the site was
 * connected under is kept and compared with the current one: moved on a
 * non-production environment, the recorder stops ("paused on this copy");
 * moved on production, it keeps recording and refreshing (a domain change must
 * not switch it off) and the admin is asked to connect again. The copy holds
 * the original's token, so it never revokes it: it only forgets it.
 */
final class Environment {

	/** This site's URL as MouseWitness expects it: no trailing slash. */
	public static function home(): string {
		return untrailingslashit( home_url() );
	}

	/**
	 * Whether a host may use http and a port.
	 *
	 * @param string $host Lowercase host.
	 */
	public static function is_dev_host( string $host ): bool {
		return in_array( $host, array( 'localhost', '127.0.0.1' ), true )
			|| (bool) preg_match( '/\.(localhost|test|local)$/D', $host );
	}

	/**
	 * Scheme, host and port, lowercased, default ports dropped.
	 *
	 * @param string $url A URL.
	 */
	public static function origin( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		$port   = ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ? 0 : $port;
		return $scheme . '://' . strtolower( $parts['host'] ) . ( $port ? ':' . $port : '' );
	}

	/**
	 * Why Connect cannot work on this site, or null when it can.
	 *
	 * @param string $return_url The return URL that would be sent.
	 * @return string|null One of site_url, ipv6_address, not_https, port, ip_address, own_domain, admin_origin, admin_path, too_long.
	 */
	public static function connect_problem( string $return_url ): ?string {
		$home  = self::home();
		$parts = wp_parse_url( $home );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return 'site_url';
		}
		$host   = strtolower( $parts['host'] );
		$scheme = strtolower( $parts['scheme'] );
		$dev    = self::is_dev_host( $host );
		// Before https: a certificate would not help here, and neither would the site key (a site's domains hold no IPv6 address).
		if ( false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return 'ipv6_address';
		}
		if ( 'https' !== $scheme && ! ( $dev && 'http' === $scheme ) ) {
			return 'not_https';
		}
		if ( isset( $parts['port'] ) && ! $dev && 443 !== (int) $parts['port'] ) {
			return 'port';
		}
		if ( ! $dev && false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
			return 'ip_address';
		}
		if ( preg_match( '/(^|\.)mousewitness\.(com|app)$/D', $host ) ) {
			return 'own_domain';
		}
		if ( self::origin( $home ) !== self::origin( $return_url ) ) {
			return 'admin_origin';
		}
		$site_path = untrailingslashit( (string) ( $parts['path'] ?? '' ) );
		$admin     = wp_parse_url( $return_url );
		$path      = is_array( $admin ) ? (string) ( $admin['path'] ?? '' ) : '';
		if ( ( '' !== $site_path && 0 !== strpos( $path, $site_path . '/' ) )
			|| ! preg_match( '#/wp-admin/admin\.php$#D', $path )
			|| preg_match( '#[%\\\\\s]|/\.\.?(/|$)#', $path ) ) {
			return 'admin_path';
		}
		if ( strlen( $home ) > 255 || strlen( $return_url ) > 255 ) {
			return 'too_long';
		}
		return null;
	}

	/**
	 * Host plus path, lowercased, without `www.`: the identity of a site address.
	 *
	 * @param string $url A URL.
	 */
	public static function address_key( string $url ): string {
		$parts = wp_parse_url( strtolower( $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = preg_replace( '/^www\./', '', $parts['host'] );
		$port = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
		return $host . $port . $path;
	}

	/** Whether the site now lives somewhere other than where it was connected. */
	public static function moved(): bool {
		$connection = Options::connection();
		if ( empty( $connection['site_url'] ) ) {
			return false;
		}
		return self::address_key( (string) $connection['site_url'] ) !== self::address_key( self::home() );
	}

	/** WordPress's own environment type, so a staging copy can be told apart. */
	public static function is_production(): bool {
		return 'production' === wp_get_environment_type();
	}
}
