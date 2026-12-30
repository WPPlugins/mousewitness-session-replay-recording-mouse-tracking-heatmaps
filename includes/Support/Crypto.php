<?php
/**
 * Encryption of the connection token at rest.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Support;

defined( 'ABSPATH' ) || exit;

/**
 * The token is stored encrypted with a key derived from this site's own salts,
 * so a copy of the options table alone is not a working credential.
 *
 * It is not a vault: anything that can read wp-config.php can decrypt it. When
 * the salts rotate the token becomes unreadable; the plugin keeps printing the
 * last good snippet and asks for Connect again. `MOUSEWITNESS_TOKEN_KEY` in
 * wp-config.php pins the key for sites that rotate salts on a schedule.
 *
 * libsodium is part of PHP since 7.2, and WordPress ships sodium_compat for
 * hosts that compiled it out, so `sodium_crypto_secretbox` is always present.
 */
final class Crypto {

	/** Version prefix, so a future format can be told apart. */
	const PREFIX = 'v1:';

	/** The 32-byte key. */
	private static function key(): string {
		$material = defined( 'MOUSEWITNESS_TOKEN_KEY' ) && is_string( MOUSEWITNESS_TOKEN_KEY ) && '' !== MOUSEWITNESS_TOKEN_KEY
			? MOUSEWITNESS_TOKEN_KEY
			: wp_salt( 'auth' );
		return sodium_crypto_generichash( $material . '|mousewitness-connection-token', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Encrypts a value.
	 *
	 * @param string $plain Value to encrypt.
	 */
	public static function encrypt( string $plain ): string {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, self::key() );
		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext stored as text, not obfuscation.
	}

	/**
	 * Decrypts a value, or null when it cannot be (wrong key, damaged value).
	 *
	 * @param mixed $stored Stored value.
	 */
	public static function decrypt( $stored ): ?string {
		if ( ! is_string( $stored ) || 0 !== strpos( $stored, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see encrypt().
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		} catch ( \SodiumException $e ) {
			return null;
		}
		return false === $plain ? null : $plain;
	}
}
