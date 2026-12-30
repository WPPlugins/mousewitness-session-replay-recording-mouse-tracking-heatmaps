<?php
/**
 * The admin screen's REST API.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Admin;

use MouseWitness\Api\Client;
use MouseWitness\Api\Errors;
use MouseWitness\Api\Payload;
use MouseWitness\Connect\ConnectFlow;
use MouseWitness\Snippet\CachePurge;
use MouseWitness\Snippet\SelfCheck;
use MouseWitness\Support\Options;
use MouseWitness\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * `mousewitness/v1`, for administrators only. Every route checks the
 * capability (`manage_options`) AND the REST nonce itself, on top of
 * WordPress's own cookie check: a route that changes something must never be
 * reachable by a request the admin did not make from their own screen.
 */
final class Rest {

	const NS = 'mousewitness/v1';

	/** Short caches of what MouseWitness answers (odd sessions, status). */
	const CACHE_ODD    = 'mousewitness_odd_sessions';
	const CACHE_REMOTE = 'mousewitness_remote_status';
	const CACHE_TTL    = 5 * MINUTE_IN_SECONDS;

	/** Registers the routes. */
	public static function register(): void {
		$routes = array(
			array( 'status', 'GET', 'status', array() ),
			array(
				'settings',
				'POST',
				'settings',
				array(
					'record_logged_in' => array( 'type' => 'boolean' ),
					'exclude_paths'    => array(
						'type'  => array( 'array', 'string' ),
						'items' => array( 'type' => 'string' ),
					),
				),
			),
			array( 'connect', 'POST', 'connect', array() ),
			array( 'disconnect', 'POST', 'disconnect', array() ),
			array(
				'manual',
				'POST',
				'manual',
				array(
					'key' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 2000,
					),
				),
			),
			array( 'self-check', 'POST', 'self_check', array() ),
			array( 'refresh', 'POST', 'refresh', array() ),
			array(
				'odd-sessions',
				'GET',
				'odd_sessions',
				array(
					'limit' => array(
						'type'    => 'integer',
						'default' => 5,
						'minimum' => 1,
						'maximum' => 20,
					),
				),
			),
		);
		foreach ( $routes as list( $path, $method, $callback, $args ) ) {
			register_rest_route(
				self::NS,
				'/' . $path,
				array(
					'methods'             => $method,
					'callback'            => array( self::class, $callback ),
					'permission_callback' => array( self::class, 'permission' ),
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * Administrators, from their own screen: the capability and the REST nonce.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function permission( \WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'mousewitness_forbidden', __( 'Only administrators can do this.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$nonce = $request->get_header( 'X-WP-Nonce' );
		$nonce = is_string( $nonce ) && '' !== $nonce ? $nonce : (string) $request->get_param( '_wpnonce' );
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error( 'mousewitness_nonce', __( 'Your session expired. Reload the page and try again.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/** The status, with MouseWitness's own (cached for five minutes) when connected. */
	public static function status(): \WP_REST_Response {
		return new \WP_REST_Response( Status::get( self::remote_status() ) );
	}

	/**
	 * Saves settings; purges page caches when the printed tag may change. A
	 * page that cannot be excluded is said, never dropped: the owner would
	 * believe it is not recorded.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function settings( \WP_REST_Request $request ): \WP_REST_Response {
		$changes = array();
		foreach ( array( 'record_logged_in', 'exclude_paths' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}
		if ( isset( $changes['exclude_paths'] ) ) {
			$paths = self::exclude_paths( $changes['exclude_paths'] );
			if ( is_wp_error( $paths ) ) {
				return new \WP_REST_Response( array( 'message' => $paths->get_error_message() ), 400 );
			}
			$changes['exclude_paths'] = $paths;
		}
		$before = Options::settings();
		$after  = Options::save_settings( $changes );
		if ( $before !== $after ) {
			CachePurge::all();
		}
		return self::status();
	}

	/**
	 * The excluded pages as typed, as path patterns, or an error naming what cannot be used.
	 *
	 * @param mixed $input Lines, or one text with a line each.
	 * @return string[]|\WP_Error
	 */
	private static function exclude_paths( $input ) {
		$paths   = array();
		$refused = array();
		foreach ( is_string( $input ) ? (array) preg_split( '/[\r\n,]+/', $input ) : (array) $input as $line ) {
			$line = is_scalar( $line ) ? trim( (string) $line ) : '';
			if ( '' === $line ) {
				continue;
			}
			$path = Options::path_from_input( $line );
			if ( null === $path ) {
				$refused[] = $line;
			} else {
				$paths[] = $path;
			}
		}
		if ( ! empty( $refused ) ) {
			$named = array();
			foreach ( array_slice( $refused, 0, 5 ) as $line ) {
				$named[] = wp_html_excerpt( $line, 80, '…' );
			}
			/* translators: %s: the lines that cannot be used, separated by commas */
			return new \WP_Error( 'mousewitness_exclude_paths', sprintf( __( 'Nothing was saved, because this cannot be excluded: %s. Enter the part after your domain, like /my-account/*, with no question mark and at most 200 characters.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), implode( ', ', $named ) ) );
		}
		$paths = array_values( array_unique( $paths ) );
		if ( count( $paths ) > Options::MAX_PATHS ) {
			/* translators: %d: the highest number of excluded pages */
			return new \WP_Error( 'mousewitness_exclude_paths', sprintf( __( 'Nothing was saved, because at most %d pages can be excluded. Use * to cover several pages with one line, like /my-account/*.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), Options::MAX_PATHS ) );
		}
		return $paths;
	}

	/** Where to send the browser to connect. */
	public static function connect(): \WP_REST_Response {
		$url = ConnectFlow::start();
		if ( is_wp_error( $url ) ) {
			return new \WP_REST_Response( array( 'message' => $url->get_error_message() ), 400 );
		}
		return new \WP_REST_Response( array( 'url' => $url ) );
	}

	/** Disconnects. */
	public static function disconnect(): \WP_REST_Response {
		ConnectFlow::disconnect();
		return self::status();
	}

	/**
	 * Uses a pasted site key.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function manual( \WP_REST_Request $request ): \WP_REST_Response {
		$result = ConnectFlow::use_manual( (string) $request->get_param( 'key' ) );
		if ( is_wp_error( $result ) ) {
			return new \WP_REST_Response( array( 'message' => $result->get_error_message() ), 400 );
		}
		SelfCheck::run();
		return self::status();
	}

	/** Checks the home page now. */
	public static function self_check(): \WP_REST_Response {
		SelfCheck::run();
		return self::status();
	}

	/** Fetches the payload now. */
	public static function refresh(): \WP_REST_Response {
		Sync::run();
		delete_transient( self::CACHE_REMOTE );
		return self::status();
	}

	/**
	 * The newest odd sessions, from MouseWitness, cached for five minutes.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function odd_sessions( \WP_REST_Request $request ): \WP_REST_Response {
		$limit = max( 1, min( 20, (int) $request->get_param( 'limit' ) ) );
		$cache = get_transient( self::CACHE_ODD );
		if ( is_array( $cache ) && isset( $cache[ $limit ] ) && is_array( $cache[ $limit ] ) ) {
			return new \WP_REST_Response( array( 'sessions' => $cache[ $limit ] ) );
		}
		$token = 'connected' === Options::site()['mode'] ? Sync::token() : null;
		if ( null === $token ) {
			return new \WP_REST_Response( array( 'message' => __( 'Connect MouseWitness to see odd sessions here.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ), 409 );
		}
		$response = Client::odd_sessions( $token, $limit );
		$sessions = 200 === $response['status'] && ! $response['blocked'] ? Payload::odd_sessions( $response['json'] ) : null;
		if ( null === $sessions ) {
			return self::api_error( $response, $token );
		}
		if ( ! Sync::still_uses( $token ) ) {
			return self::connection_ended(); // Another site's sessions by now: neither shown nor kept.
		}
		$cache           = is_array( $cache ) ? $cache : array();
		$cache[ $limit ] = $sessions;
		set_transient( self::CACHE_ODD, $cache, self::CACHE_TTL );
		return new \WP_REST_Response( array( 'sessions' => $sessions ) );
	}

	/** MouseWitness's status of this site (recorder seen, replays this month), cached; null when unknown. */
	private static function remote_status(): ?array {
		$cache = get_transient( self::CACHE_REMOTE );
		if ( is_array( $cache ) ) {
			return $cache;
		}
		$token = 'connected' === Options::site()['mode'] ? Sync::token() : null;
		if ( null === $token ) {
			return null;
		}
		$response = Client::status( $token );
		$status   = 200 === $response['status'] && ! $response['blocked'] ? Payload::status( $response['json'] ) : null;
		if ( null === $status ) {
			Sync::handle_auth_error( $response, $token ); // A revoked token (site deleted included) ends the connection here too.
			return null;
		}
		if ( ! Sync::still_uses( $token ) ) {
			return null;
		}
		set_transient( self::CACHE_REMOTE, $status, self::CACHE_TTL );
		return $status;
	}

	/**
	 * An answer for a failed call to MouseWitness.
	 *
	 * @param array  $response Http::request() result.
	 * @param string $token    The token the call was made with.
	 */
	private static function api_error( array $response, string $token ): \WP_REST_Response {
		Sync::handle_auth_error( $response, $token );
		if ( 401 === $response['status'] || ( 410 === $response['status'] && Errors::SITE_DELETED === $response['code'] ) ) {
			return self::connection_ended();
		}
		if ( 429 === $response['status'] ) {
			return new \WP_REST_Response( array( 'message' => __( 'Too many requests. Try again in a few minutes.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ), 429 );
		}
		return new \WP_REST_Response( array( 'message' => __( 'MouseWitness could not be reached. Try again later.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ), 502 );
	}

	/** The answer when the connection a call was made with is not valid any more. */
	private static function connection_ended(): \WP_REST_Response {
		return new \WP_REST_Response( array( 'message' => __( 'MouseWitness no longer accepts this connection. Connect again.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) ), 409 );
	}

	/** Forgets the cached answers (after a disconnect or a new connection). */
	public static function forget_cache(): void {
		delete_transient( self::CACHE_ODD );
		delete_transient( self::CACHE_REMOTE );
	}
}
