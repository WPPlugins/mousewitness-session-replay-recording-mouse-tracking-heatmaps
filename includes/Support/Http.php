<?php
/**
 * The one way the plugin calls MouseWitness.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Support;

defined( 'ABSPATH' ) || exit;

/**
 * A thin wrapper over the WordPress HTTP API with the contract's rules:
 *
 *   - `redirection => 0`: a redirect is never followed. A 3xx, or a body that
 *     is not JSON (a firewall's challenge page, a host's maintenance page), is
 *     reported as `blocked`, and the callers change nothing on it.
 *   - `Accept: application/json` and a descriptive User-Agent.
 */
final class Http {

	/**
	 * Calls MouseWitness.
	 *
	 * @param string      $method  HTTP method.
	 * @param string      $path    Path under the API base, starting with '/'.
	 * @param array|null  $body    JSON body.
	 * @param string|null $token   Connection token for the Authorization header.
	 * @param int         $timeout Seconds.
	 * @return array{status:int,json:?array,code:?string,blocked:bool,retry_after:int,error:?string}
	 */
	public static function request( string $method, string $path, ?array $body = null, ?string $token = null, int $timeout = 15 ): array {
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => self::user_agent(),
		);
		if ( null !== $body ) {
			$headers['Content-Type'] = 'application/json';
		}
		if ( null !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_remote_request(
			untrailingslashit( MOUSEWITNESS_API_BASE ) . $path,
			array(
				'method'      => $method,
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => null === $body ? null : wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status'      => 0,
				'json'        => null,
				'code'        => null,
				'blocked'     => false,
				'retry_after' => 0,
				'error'       => $response->get_error_message(),
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );
		$json   = '' === $raw ? null : json_decode( $raw, true );
		$json   = is_array( $json ) ? $json : null;
		$retry  = isset( $json['retry_after'] ) && is_numeric( $json['retry_after'] )
			? (int) $json['retry_after']
			: (int) wp_remote_retrieve_header( $response, 'retry-after' );

		return array(
			'status'      => $status,
			'json'        => $json,
			'code'        => isset( $json['code'] ) && is_string( $json['code'] ) ? $json['code'] : null,
			// Something between this site and MouseWitness answered instead of MouseWitness.
			'blocked'     => null === $json || ( $status >= 300 && $status < 400 ),
			'retry_after' => max( 0, $retry ),
			'error'       => null === $json ? 'non_json_response' : null,
		);
	}

	/** Identifies the plugin, so MouseWitness support can read its logs. */
	private static function user_agent(): string {
		return sprintf( 'MouseWitness-WordPress/%s; WordPress/%s; +%s', MOUSEWITNESS_VERSION, get_bloginfo( 'version' ), home_url( '/' ) );
	}
}
