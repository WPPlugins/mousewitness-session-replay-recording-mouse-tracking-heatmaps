<?php
/**
 * "Connect with MouseWitness": start, return, disconnect, manual key.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Connect;

use MouseWitness\Api\Client;
use MouseWitness\Api\Errors;
use MouseWitness\Api\Payload;
use MouseWitness\Snippet\CachePurge;
use MouseWitness\Support\Crypto;
use MouseWitness\Support\Environment;
use MouseWitness\Support\Options;
use MouseWitness\Support\Validate;
use MouseWitness\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * The flow, end to end (docs/wordpress-plugin-contract.md, section 1):
 *
 *   1. An administrator presses Connect. This server makes a PKCE verifier and
 *      a state value, keeps them for this administrator for twelve hours, and
 *      the browser goes to mousewitness.com (top-level navigation, never a frame).
 *   2. The person signs in, picks or creates the site and presses Connect.
 *      MouseWitness sends the browser back to this plugin's page with a
 *      one-time code (five minutes, one use) and the state.
 *   3. This server checks the nonce and the state, redeems the code with the
 *      verifier (server to server), stores the token encrypted and redirects to
 *      its own page, which drops the code from the URL and the history.
 */
final class ConnectFlow {

	const PAGE  = 'mousewitness';
	const NONCE = 'mousewitness_connect_return';

	/*
	 * How long a started connection waits for the browser. Twelve hours because
	 * somebody new may sign up and confirm an email on the way, and that is the
	 * shortest a WordPress nonce is guaranteed to stay valid (the return URL
	 * carries one): a longer wait would fail on the nonce anyway.
	 */
	const PENDING_TTL = 12 * HOUR_IN_SECONDS;

	/** The transient prefix of the pending connections, one per administrator. */
	const PENDING_PREFIX = 'mousewitness_pkce_';

	/** The transient holding this administrator's verifier and state. */
	private static function pending_key(): string {
		return self::PENDING_PREFIX . get_current_user_id();
	}

	/** This plugin's page with exactly `page` and `_wpnonce`: MouseWitness refuses anything else. */
	public static function return_url(): string {
		return add_query_arg(
			array(
				'page'     => self::PAGE,
				'_wpnonce' => wp_create_nonce( self::NONCE ),
			),
			admin_url( 'admin.php' )
		);
	}

	/** Why Connect cannot work on this site, or null. */
	public static function problem(): ?string {
		return Environment::connect_problem( self::return_url() );
	}

	/**
	 * What to tell the administrator when Connect cannot work.
	 *
	 * @param string $problem Environment::connect_problem() code.
	 */
	public static function problem_message( string $problem ): string {
		switch ( $problem ) {
			case 'ipv6_address':
				return __( 'MouseWitness does not work with an IPv6 address like [::1]. Open your site as localhost or 127.0.0.1, or give it a domain name.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
			case 'not_https':
				return __( 'Your site address must start with https:// to connect. Use the site key instead.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
			case 'admin_origin':
			case 'admin_path':
				return __( 'Your WordPress admin is on another address than your site (Settings → General: WordPress Address and Site Address differ), so Connect cannot come back here. Use the site key instead.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
			default:
				return __( 'Connect cannot be used with this site address (an IP address, a port or a very long address). Use the site key instead.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
		}
	}

	/**
	 * Starts a connection: the mousewitness.com URL to send the browser to.
	 *
	 * @return string|\WP_Error
	 */
	public static function start() {
		$return  = self::return_url();
		$problem = Environment::connect_problem( $return );
		if ( null !== $problem ) {
			return new \WP_Error( 'mousewitness_cannot_connect', self::problem_message( $problem ), array( 'reason' => $problem ) );
		}
		$verifier = Pkce::verifier();
		$state    = Pkce::state();
		$site_url = Environment::home();
		set_transient(
			self::pending_key(),
			array(
				'verifier'   => $verifier,
				'state'      => $state,
				'site_url'   => $site_url,
				'return_url' => $return,
			),
			self::PENDING_TTL
		);
		$query = array(
			'site_url'              => $site_url,
			'return_url'            => $return,
			'state'                 => $state,
			'code_challenge'        => Pkce::challenge( $verifier ),
			'code_challenge_method' => 'S256',
			'plugin_version'        => MOUSEWITNESS_VERSION,
		);
		return untrailingslashit( MOUSEWITNESS_API_BASE ) . '/api/wordpress/connect?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * The browser is back from mousewitness.com: finish the connection.
	 *
	 * Hooked on admin_init. Does nothing unless this is our page carrying a
	 * `state`, `code` or `error`, and then always ends in a redirect to the
	 * plain page.
	 */
	public static function maybe_handle_return(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is verified below, before anything is acted on.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		if ( ! isset( $_GET['state'] ) && ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// The nonce first: a forged return must not even cancel a connection under way.
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			self::finish( 'connect_expired' );
			return;
		}

		$pending = get_transient( self::pending_key() );
		delete_transient( self::pending_key() ); // One return per start, whatever it carries.

		if ( ! is_array( $pending ) || ! isset( $pending['state'], $pending['verifier'], $pending['site_url'], $pending['return_url'] )
			|| ! preg_match( '/^[A-Za-z0-9_-]{16,128}$/D', $state ) || ! hash_equals( (string) $pending['state'], $state ) ) {
			self::finish( 'connect_expired' );
			return;
		}
		if ( '' !== $error ) {
			self::finish( 'access_denied' === $error ? 'connect_cancelled' : 'connect_failed' );
			return;
		}
		$code = Validate::code( $code );
		if ( null === $code ) {
			self::finish( 'connect_failed' );
			return;
		}

		$response = Client::exchange( $code, (string) $pending['verifier'], (string) $pending['site_url'], (string) $pending['return_url'] );
		if ( 200 !== $response['status'] || $response['blocked'] ) {
			self::finish( self::exchange_notice( $response ) );
			return;
		}
		$json    = (array) $response['json'];
		$token   = Validate::token( $json['token'] ?? null );
		$payload = Payload::normalize( $json['payload'] ?? null );
		if ( null === $token || null === $payload ) {
			self::finish( 'connect_failed' );
			return;
		}

		// A token of an earlier connection (another MouseWitness site) is retired; the same site's is superseded by the server.
		self::revoke_quietly();
		Options::set_connection(
			array(
				'token'         => Crypto::encrypt( $token ),
				'connection_id' => Validate::uuid( $json['connection_id'] ?? null ),
				'site_url'      => (string) $pending['site_url'],
				'return_url'    => (string) $pending['return_url'],
				'connected_at'  => time(),
			)
		);
		\MouseWitness\Admin\Rest::forget_cache(); // It may hold another site's odd sessions.
		// A new setup gets a new home page check: the old result says nothing about it.
		Options::update_site(
			array(
				'self_check'    => null,
				'last_error'    => null,
				'invalid_since' => 0,
				'paused'        => false,
			)
		);
		Sync::apply( $payload );
		CachePurge::all();
		Sync::ensure_scheduled();
		Sync::schedule_self_check( 15 );

		self::finish( 'connected' );
	}

	/**
	 * The notice for a failed exchange.
	 *
	 * @param array $response Http::request() result.
	 */
	private static function exchange_notice( array $response ): string {
		if ( $response['blocked'] ) {
			return 'connect_blocked';
		}
		if ( Errors::GRANT_INVALID === $response['code'] ) {
			return 'connect_again';
		}
		if ( 429 === $response['status'] ) {
			return 'connect_rate_limited';
		}
		return 'connect_failed';
	}

	/** Disconnects: revokes the token at MouseWitness (best effort, never from a copy) and forgets the connection. */
	public static function disconnect(): void {
		self::revoke_quietly();
		Sync::forget( 'user' );
		Options::update_site( array( 'last_error' => null ) );
	}

	/**
	 * Uses a pasted site key instead of a connection.
	 *
	 * @param string $input Pasted text.
	 * @return true|\WP_Error
	 */
	public static function use_manual( string $input ) {
		$parsed = ManualKey::parse( $input );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		self::revoke_quietly();
		Sync::forget( 'manual' );
		Options::update_site(
			array(
				'mode'       => 'manual',
				'site_key'   => $parsed['site_key'],
				'src'        => $parsed['src'],
				'consent'    => $parsed['consent'],
				'last_error' => null,
			)
		);
		CachePurge::all();
		Sync::schedule_self_check( 15 );
		return true;
	}

	/**
	 * Revokes the stored token, if any, without waiting long or failing.
	 *
	 * Not on a copy: the token was copied with the database and is the original
	 * site's too, so revoking it here would take the recorder off the original.
	 * The environment type does not matter, many staging copies say "production".
	 */
	private static function revoke_quietly(): void {
		if ( Environment::moved() ) {
			return;
		}
		$connection = Options::connection();
		$token      = isset( $connection['token'] ) ? Crypto::decrypt( $connection['token'] ) : null;
		if ( null !== $token ) {
			Client::disconnect( $token, 5 );
		}
	}

	/**
	 * Back to the plugin page with a notice, and stop.
	 *
	 * @param string $notice Notice code the admin page understands.
	 */
	private static function finish( string $notice ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                => self::PAGE,
					'mousewitness_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
