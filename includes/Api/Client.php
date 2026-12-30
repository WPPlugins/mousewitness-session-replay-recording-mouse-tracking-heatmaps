<?php
/**
 * MouseWitness's WordPress API: token, payload, status, odd sessions, disconnect.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Api;

use MouseWitness\Support\Http;

defined( 'ABSPATH' ) || exit;

/**
 * The calls the plugin makes. Nothing is sent before the site owner presses
 * Connect; what is sent is listed in readme.txt ("External services").
 */
final class Client {

	/**
	 * Redeems the one-time code for a connection token (server to server).
	 *
	 * @param string $code       Code from the redirect.
	 * @param string $verifier   PKCE verifier kept by this site.
	 * @param string $site_url   The site_url sent when Connect started.
	 * @param string $return_url The return_url sent when Connect started.
	 */
	public static function exchange( string $code, string $verifier, string $site_url, string $return_url ): array {
		return Http::request(
			'POST',
			'/api/wordpress/v1/token',
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'code_verifier' => $verifier,
				'site_url'      => $site_url,
				'return_url'    => $return_url,
			)
		);
	}

	/**
	 * The install payload.
	 *
	 * @param string $token Connection token.
	 */
	public static function payload( string $token ): array {
		return Http::request( 'GET', '/api/wordpress/v1/payload', null, $token );
	}

	/**
	 * Whether the recorder has been seen, and this month's replays.
	 *
	 * @param string $token Connection token.
	 */
	public static function status( string $token ): array {
		return Http::request( 'GET', '/api/wordpress/v1/status', null, $token, 10 );
	}

	/**
	 * The newest odd sessions.
	 *
	 * @param string $token Connection token.
	 * @param int    $limit 1 to 20.
	 */
	public static function odd_sessions( string $token, int $limit ): array {
		return Http::request( 'GET', '/api/wordpress/v1/odd-sessions?limit=' . max( 1, min( 20, $limit ) ), null, $token, 10 );
	}

	/**
	 * Revokes the token. Best effort: used on disconnect and uninstall.
	 *
	 * @param string $token   Connection token.
	 * @param int    $timeout Seconds.
	 */
	public static function disconnect( string $token, int $timeout = 10 ): array {
		return Http::request( 'POST', '/api/wordpress/v1/disconnect', null, $token, $timeout );
	}
}
