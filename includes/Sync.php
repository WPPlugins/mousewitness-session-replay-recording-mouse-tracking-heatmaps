<?php
/**
 * Keeping the site in step with its MouseWitness site.
 *
 * @package MouseWitness
 */

namespace MouseWitness;

use MouseWitness\Api\Client;
use MouseWitness\Api\Errors;
use MouseWitness\Api\Payload;
use MouseWitness\Snippet\CachePurge;
use MouseWitness\Snippet\Loader;
use MouseWitness\Support\Crypto;
use MouseWitness\Support\Environment;
use MouseWitness\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * One refresh: fetch the payload, apply it.
 *
 * ── WHAT CAN STOP THE RECORDER, AND WHAT CANNOT ────────────────────────────
 *
 *   401 SITE_TOKEN_REVOKED   stops it at once, forgets the token, purges caches
 *                            (reason disconnected, revoked_in_app, superseded or
 *                            site_deleted). A 410 SITE_DELETED, no longer sent,
 *                            is taken the same way.
 *   401 SITE_TOKEN_INVALID   stops it only when seen again at least six hours
 *                            after the first time.
 *   paused (site_paused, plan_limit)  keeps printing: the loader itself records
 *                            nothing while paused and resumes on its own.
 *   anything else            (network, 5xx, 429, 3xx, non-JSON, a payload that
 *                            does not validate) changes nothing; the last good
 *                            payload keeps being served.
 */
final class Sync {

	const HOOK_SYNC       = 'mousewitness_sync';
	const HOOK_SYNC_SOON  = 'mousewitness_sync_soon';
	const HOOK_SELF_CHECK = 'mousewitness_self_check';
	const LOCK            = 'mousewitness_sync_lock';
	const INVALID_GRACE   = 6 * HOUR_IN_SECONDS;

	/**
	 * Runs one refresh now.
	 *
	 * @return array{ok:bool,code:?string}
	 */
	public static function run(): array {
		$connection = Options::connection();
		if ( empty( $connection['token'] ) ) {
			return array(
				'ok'   => false,
				'code' => 'not_connected',
			);
		}
		// A copy of the site must never record as the original. On production the refresh goes on
		// after a domain change: consent changes, a revoke or a deletion must still arrive.
		if ( Environment::moved() ) {
			$paused = ! Environment::is_production();
			if ( Options::site()['paused'] !== $paused ) {
				Options::update_site( array( 'paused' => $paused ) );
				CachePurge::all();
			}
			if ( $paused ) {
				return self::fail( 'site_moved' );
			}
		}
		$token = self::token();
		if ( null === $token ) {
			return self::fail( 'reconnect_needed' );
		}
		// One refresh at a time: cron, the admin page and a retry can meet in the same minute.
		if ( get_transient( self::LOCK ) ) {
			return array(
				'ok'   => true,
				'code' => 'busy',
			);
		}
		set_transient( self::LOCK, 1, MINUTE_IN_SECONDS );
		$response = Client::payload( $token );
		delete_transient( self::LOCK );
		if ( ! self::still_uses( $token ) ) {
			return array(
				'ok'   => false,
				'code' => 'connection_changed',
			);
		}
		return self::handle( $response, $token );
	}

	/** The decrypted token, or null. */
	public static function token(): ?string {
		$connection = Options::connection();
		return isset( $connection['token'] ) ? Crypto::decrypt( $connection['token'] ) : null;
	}

	/**
	 * Whether this token is still the site's, read past the cache. An answer to
	 * a call made before a Disconnect or a new Connect says nothing about now.
	 *
	 * @param string $token The token a call was made with.
	 */
	public static function still_uses( string $token ): bool {
		Options::forget_cached();
		$now = self::token();
		return null !== $now && hash_equals( $now, $token );
	}

	/**
	 * Applies a payload response.
	 *
	 * @param array  $response Http::request() result.
	 * @param string $token    The token the call was made with.
	 */
	private static function handle( array $response, string $token ): array {
		if ( 200 === $response['status'] && ! $response['blocked'] ) {
			$payload = Payload::normalize( $response['json'] );
			if ( null === $payload ) {
				return self::fail( 'payload_invalid' );
			}
			self::apply( $payload );
			return array(
				'ok'   => true,
				'code' => null,
			);
		}
		$auth = self::handle_auth_error( $response, $token );
		if ( null !== $auth ) {
			return $auth;
		}
		if ( 429 === $response['status'] ) {
			$retry = $response['retry_after'] > 0 ? $response['retry_after'] : 900;
			self::schedule_retry( max( 60, min( 6 * HOUR_IN_SECONDS, $retry ) ) );
			return self::fail( Errors::RATE_LIMITED );
		}
		if ( $response['blocked'] ) {
			return self::fail( 'blocked' );
		}
		if ( 0 === $response['status'] ) {
			return self::fail( 'network' );
		}
		if ( Errors::REQUEST_INVALID === $response['code'] && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// A plugin bug by the contract's definition: worth a line in debug.log, nothing else.
			error_log( 'MouseWitness: SITE_REQUEST_INVALID ' . wp_json_encode( $response['json'] ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG.
		}
		return self::fail( null !== $response['code'] ? $response['code'] : 'http_' . $response['status'] );
	}

	/**
	 * The two answers that may end a connection, for every authenticated call.
	 *
	 * @param array  $response Http::request() result.
	 * @param string $token    The token the call was made with.
	 * @return array|null The result when the answer was one of them, else null.
	 */
	public static function handle_auth_error( array $response, string $token ): ?array {
		if ( ! in_array( $response['status'], array( 401, 410 ), true ) || ! self::still_uses( $token ) ) {
			return null; // The refused token is not the site's any more: the new connection must survive.
		}
		if ( 410 === $response['status'] && Errors::SITE_DELETED === $response['code'] ) {
			self::forget( 'revoked', 'site_deleted' );
			return array(
				'ok'   => false,
				'code' => Errors::TOKEN_REVOKED,
			);
		}
		if ( 401 !== $response['status'] ) {
			return null;
		}
		if ( Errors::TOKEN_REVOKED === $response['code'] ) {
			$reason = isset( $response['json']['reason'] ) && is_string( $response['json']['reason'] ) ? sanitize_key( $response['json']['reason'] ) : '';
			self::forget( 'revoked', $reason );
			return array(
				'ok'   => false,
				'code' => Errors::TOKEN_REVOKED,
			);
		}
		if ( Errors::TOKEN_INVALID === $response['code'] ) {
			$since = (int) Options::site()['invalid_since'];
			if ( ! $since ) {
				Options::update_site( array( 'invalid_since' => time() ) );
			} elseif ( time() - $since >= self::INVALID_GRACE ) {
				self::forget( 'invalid' );
				return array(
					'ok'   => false,
					'code' => Errors::TOKEN_INVALID,
				);
			}
			self::schedule_retry( HOUR_IN_SECONDS - 60 );
			return self::fail( Errors::TOKEN_INVALID );
		}
		return null;
	}

	/**
	 * Stores a validated payload; purges caches when the printed tag changes.
	 *
	 * @param array $payload Payload::normalize() result.
	 */
	public static function apply( array $payload ): void {
		$before = Loader::fingerprint( Options::site() );
		$site   = Options::update_site(
			array(
				'mode'             => 'connected',
				'site_key'         => $payload['site_key'],
				'src'              => $payload['src'],
				'consent'          => $payload['consent'],
				'site_id'          => $payload['site_id'],
				'site_name'        => $payload['site_name'],
				'dashboard_url'    => $payload['dashboard_url'],
				'recording_state'  => $payload['recording_state'],
				'recording_reason' => $payload['recording_reason'],
				'refresh_after'    => $payload['refresh_after'],
				'synced_at'        => time(),
				'last_error'       => null,
				'invalid_since'    => 0,
				'paused'           => false,
			)
		);
		if ( Loader::fingerprint( $site ) !== $before ) {
			CachePurge::all();
			self::schedule_self_check( 2 * MINUTE_IN_SECONDS );
		}
		self::schedule_retry( (int) $payload['refresh_after'] );
	}

	/**
	 * Forgets the connection and stops the recorder; the admin is told why.
	 *
	 * @param string $why    revoked, invalid, user or manual.
	 * @param string $reason The server's reason, when it gave one.
	 */
	public static function forget( string $why, string $reason = '' ): void {
		$before = Loader::fingerprint( Options::site() );
		Options::clear_connection();
		$site = Options::update_site(
			array_merge(
				Options::default_site(),
				array(
					'last_error' => array(
						'code'   => 'disconnected_' . $why,
						'reason' => $reason,
						'at'     => time(),
					),
				)
			)
		);
		\MouseWitness\Admin\Rest::forget_cache();
		wp_clear_scheduled_hook( self::HOOK_SYNC );
		wp_clear_scheduled_hook( self::HOOK_SYNC_SOON );
		if ( Loader::fingerprint( $site ) !== $before ) {
			CachePurge::all();
		}
	}

	/**
	 * Records an error without touching what is being served.
	 *
	 * @param string $code Error code.
	 */
	private static function fail( string $code ): array {
		Options::update_site(
			array(
				'last_error' => array(
					'code' => $code,
					'at'   => time(),
				),
			)
		);
		return array(
			'ok'   => false,
			'code' => $code,
		);
	}

	/**
	 * Brings the next refresh forward when it is due within the hour.
	 *
	 * @param int $seconds Delay.
	 */
	public static function schedule_retry( int $seconds ): void {
		if ( $seconds >= HOUR_IN_SECONDS ) {
			return; // The hourly event covers it.
		}
		$next = wp_next_scheduled( self::HOOK_SYNC_SOON );
		if ( ! $next || $next > time() + $seconds ) {
			wp_clear_scheduled_hook( self::HOOK_SYNC_SOON );
			wp_schedule_single_event( time() + $seconds, self::HOOK_SYNC_SOON );
		}
	}

	/**
	 * Checks the home page soon (after a change of the tag, or right after
	 * connecting). A later check that is waiting is brought forward.
	 *
	 * @param int $seconds Delay.
	 */
	public static function schedule_self_check( int $seconds ): void {
		$next = wp_next_scheduled( self::HOOK_SELF_CHECK );
		if ( ! $next || $next > time() + $seconds ) {
			wp_clear_scheduled_hook( self::HOOK_SELF_CHECK );
			wp_schedule_single_event( time() + $seconds, self::HOOK_SELF_CHECK );
		}
	}

	/** The daily home page check, and the hourly refresh at a second of the hour that differs per site. */
	public static function ensure_scheduled(): void {
		// Activation schedules it on one site only; on a network every other site gets it here.
		if ( '' !== Options::site()['mode'] && ! wp_next_scheduled( Plugin::HOOK_DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Plugin::HOOK_DAILY );
		}
		if ( empty( Options::connection()['token'] ) || wp_next_scheduled( self::HOOK_SYNC ) ) {
			return;
		}
		// Spread across the hour so thousands of sites do not all call at :00.
		$offset = absint( crc32( home_url() ) ) % HOUR_IN_SECONDS;
		$start  = time() - ( time() % HOUR_IN_SECONDS ) + $offset;
		if ( $start <= time() ) {
			$start += HOUR_IN_SECONDS;
		}
		wp_schedule_event( $start, 'hourly', self::HOOK_SYNC );
	}

	/** WP-Cron can be disabled; an administrator's visit then keeps the site current. */
	public static function maybe_run_from_admin(): void {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		$site  = Options::site();
		$error = is_array( $site['last_error'] ) ? (int) ( $site['last_error']['at'] ?? 0 ) : 0;
		if ( 'connected' === $site['mode']
			&& time() - (int) $site['synced_at'] > (int) $site['refresh_after']
			&& time() - $error > 5 * MINUTE_IN_SECONDS ) {
			self::run();
		}
	}
}
