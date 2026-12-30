<?php
/**
 * Validators for every value that crosses a trust boundary.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Each returns the value when it is exactly what it should be, else null. The
 * patterns are the server contract's (docs/wordpress-plugin-contract.md).
 */
final class Validate {

	/** Where the recorder loads from (contract: snippet.src). Nothing else is ever printed. */
	const SRCS = array( 'https://mousewitness.com/mw.js' );

	/** The default source, for a pasted site key. */
	const DEFAULT_SRC = 'https://mousewitness.com/mw.js';

	/** How the loader learns about consent (sites.consent_source). */
	const CONSENTS = array( 'consent_mode', 'api', 'none' );

	/**
	 * A public site key: `mw_` + 32 lowercase hex.
	 *
	 * @param mixed $value Untrusted value.
	 */
	public static function site_key( $value ): ?string {
		return is_string( $value ) && preg_match( '/^mw_[a-f0-9]{32}$/D', $value ) ? $value : null;
	}

	/**
	 * The recorder's URL, one of SRCS exactly.
	 *
	 * @param mixed $value Untrusted value.
	 */
	public static function src( $value ): ?string {
		return is_string( $value ) && in_array( $value, self::SRCS, true ) ? $value : null;
	}

	/**
	 * A consent source; anything unknown is the default, Consent Mode.
	 *
	 * @param mixed $value Untrusted value.
	 */
	public static function consent( $value ): string {
		return is_string( $value ) && in_array( $value, self::CONSENTS, true ) ? $value : 'consent_mode';
	}

	/**
	 * A connection token: `mwc_` + 43 base64url characters (may contain `_` and `-`).
	 *
	 * @param mixed $value Untrusted value.
	 */
	public static function token( $value ): ?string {
		return is_string( $value ) && preg_match( '/^mwc_[A-Za-z0-9_-]{43}$/D', $value ) ? $value : null;
	}

	/**
	 * A one-time code from the redirect: `mwa_` + 43 base64url characters.
	 *
	 * @param mixed $value Untrusted value.
	 */
	public static function code( $value ): ?string {
		return is_string( $value ) && preg_match( '/^mwa_[A-Za-z0-9_-]{43}$/D', $value ) ? $value : null;
	}

	/**
	 * A UUID.
	 *
	 * @param mixed $value Untrusted value.
	 */
	public static function uuid( $value ): string {
		return is_string( $value ) && preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/Di', $value ) ? strtolower( $value ) : '';
	}

	/**
	 * A short plain string.
	 *
	 * @param mixed $value  Untrusted value.
	 * @param int   $length Maximum length in characters.
	 */
	public static function text( $value, int $length ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = sanitize_text_field( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
	}

	/**
	 * A link into MouseWitness (https, the API host), or '' for anything else.
	 *
	 * @param mixed $value Untrusted value.
	 */
	public static function mw_url( $value ): string {
		if ( ! is_string( $value ) || strlen( $value ) > 500 ) {
			return '';
		}
		$url  = esc_url_raw( $value, array( 'https' ) );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$base = wp_parse_url( MOUSEWITNESS_API_BASE, PHP_URL_HOST );
		return '' !== $url && is_string( $host ) && strtolower( $host ) === strtolower( (string) $base ) ? $url : '';
	}
}
