<?php
/**
 * PKCE (RFC 7636, S256) for the Connect flow.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Connect;

defined( 'ABSPATH' ) || exit;

/**
 * The verifier never leaves this server until the code exchange, which is
 * server to server. MouseWitness only sees its SHA-256 (the challenge) in the
 * browser, so a code intercepted on its way back is worthless on its own.
 */
final class Pkce {

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $bytes Raw bytes.
	 */
	public static function base64url( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 encoding.
	}

	/** A fresh verifier: 32 random bytes, 43 characters. */
	public static function verifier(): string {
		return self::base64url( random_bytes( 32 ) );
	}

	/**
	 * The S256 challenge for a verifier: 43 characters.
	 *
	 * @param string $verifier PKCE verifier.
	 */
	public static function challenge( string $verifier ): string {
		return self::base64url( hash( 'sha256', $verifier, true ) );
	}

	/** An unguessable state value: 32 random bytes, 43 characters of [A-Za-z0-9_-]. */
	public static function state(): string {
		return self::base64url( random_bytes( 32 ) );
	}
}
