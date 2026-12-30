<?php
/**
 * The ONLY reader of MouseWitness's answers.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Api;

use MouseWitness\Support\Validate;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the JSON MouseWitness answers with into the arrays the plugin keeps.
 * No other file reads a response body's fields.
 *
 * ── A BAD PAYLOAD NEVER REPLACES A GOOD ONE ─────────────────────────────────
 *
 * `normalize()` returns null unless api_version is 1, snippet.src is the
 * recorder's URL and site_key matches `^mw_[a-f0-9]{32}$`; the caller then
 * keeps the last good state. Only an answer of the API (SITE_TOKEN_REVOKED, a
 * repeated SITE_TOKEN_INVALID) may stop the recorder, never a payload (Sync).
 */
final class Payload {

	/** Recording states and pause reasons the plugin knows. */
	const STATES  = array( 'active', 'paused' );
	const REASONS = array( 'site_paused', 'plan_limit' );

	/**
	 * Validates and reduces a payload, or null when it is unusable.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array|null The snippet values and the recording state.
	 */
	public static function normalize( $data ): ?array {
		if ( ! is_array( $data ) || 1 !== self::int( $data['api_version'] ?? null ) ) {
			return null;
		}
		$recording = self::recording( $data['recording'] ?? null );
		$refresh   = min( DAY_IN_SECONDS, max( 60, self::int( $data['refresh_after_seconds'] ?? null, HOUR_IN_SECONDS ) ) );

		$snippet = isset( $data['snippet'] ) && is_array( $data['snippet'] ) ? $data['snippet'] : array();
		$src     = Validate::src( $snippet['src'] ?? null );
		$key     = Validate::site_key( $snippet['site_key'] ?? null );
		if ( null === $src || null === $key ) {
			return null;
		}
		// snippet.html is printed as a tag built from these very values; it must name them.
		$html = $snippet['html'] ?? '';
		if ( ! is_string( $html ) || false === strpos( $html, 'src="' . $src . '"' ) || false === strpos( $html, 'data-site="' . $key . '"' ) ) {
			return null;
		}

		$site = isset( $data['site'] ) && is_array( $data['site'] ) ? $data['site'] : array();
		return array(
			'site_key'         => $key,
			'src'              => $src,
			'consent'          => Validate::consent( $snippet['consent'] ?? null ),
			'site_id'          => Validate::uuid( $site['id'] ?? null ),
			'site_name'        => Validate::text( $site['name'] ?? '', 120 ),
			'dashboard_url'    => Validate::mw_url( $site['dashboard_url'] ?? '' ),
			'recording_state'  => $recording['state'],
			'recording_reason' => $recording['reason'],
			'refresh_after'    => $refresh,
		);
	}

	/**
	 * The `status` answer, reduced.
	 *
	 * @param mixed $data Decoded JSON.
	 */
	public static function status( $data ): ?array {
		if ( ! is_array( $data ) || 1 !== self::int( $data['api_version'] ?? null ) ) {
			return null;
		}
		$recorder = isset( $data['recorder'] ) && is_array( $data['recorder'] ) ? $data['recorder'] : array();
		$replays  = isset( $data['replays_this_month'] ) && is_array( $data['replays_this_month'] ) ? $data['replays_this_month'] : array();
		return array(
			'seen'          => ! empty( $recorder['seen'] ),
			'first_data_at' => Validate::text( $recorder['first_data_at'] ?? '', 40 ),
			'last_data_day' => Validate::text( $recorder['last_data_day'] ?? '', 10 ),
			'replays_used'  => max( 0, self::int( $replays['used'] ?? null ) ),
			'replays_limit' => max( 0, self::int( $replays['limit'] ?? null ) ),
			'plan'          => Validate::text( $replays['plan'] ?? '', 20 ),
			'recording'     => self::recording( $data['recording'] ?? null ),
			'odd_this_week' => self::count( $data['odd_this_week'] ?? null ),
		);
	}

	/**
	 * The `odd-sessions` answer, reduced to plain text fields.
	 *
	 * @param mixed $data Decoded JSON.
	 */
	public static function odd_sessions( $data ): ?array {
		if ( ! is_array( $data ) || 1 !== self::int( $data['api_version'] ?? null ) || ! isset( $data['sessions'] ) || ! is_array( $data['sessions'] ) ) {
			return null;
		}
		$out = array();
		foreach ( array_slice( $data['sessions'], 0, 20 ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$path  = Validate::text( $row['page_path'] ?? '', 300 );
			$out[] = array(
				'started_at'  => Validate::text( $row['started_at'] ?? '', 40 ),
				'page_path'   => '' !== $path && '/' === $path[0] ? $path : '/',
				'duration_ms' => max( 0, self::int( $row['duration_ms'] ?? null ) ),
				'duration'    => Validate::text( $row['duration'] ?? '', 20 ),
				'signals'     => Validate::text( $row['signals'] ?? '', 200 ),
				'summary'     => isset( $row['summary'] ) && is_string( $row['summary'] ) ? Validate::text( $row['summary'], 500 ) : null,
				'pages'       => self::count( $row['pages'] ?? null ),
				'replay_url'  => '' !== Validate::mw_url( $row['replay_url'] ?? '' ) ? Validate::mw_url( $row['replay_url'] ) : null,
			);
		}
		return $out;
	}

	/**
	 * State and reason of a `recording` object.
	 *
	 * @param mixed $recording Untrusted value.
	 * @return array{state:string,reason:?string}
	 */
	private static function recording( $recording ): array {
		$recording = is_array( $recording ) ? $recording : array();
		$state     = in_array( $recording['state'] ?? null, self::STATES, true ) ? $recording['state'] : 'active';
		$reason    = in_array( $recording['reason'] ?? null, self::REASONS, true ) ? $recording['reason'] : null;
		return array(
			'state'  => $state,
			'reason' => 'active' === $state ? null : $reason,
		);
	}

	/**
	 * A count (0 or more) the server may not send yet (older servers): null then.
	 *
	 * @param mixed $value Untrusted value.
	 */
	private static function count( $value ): ?int {
		$n = self::int( $value, -1 );
		return $n >= 0 ? $n : null;
	}

	/**
	 * An integer from a JSON number.
	 *
	 * @param mixed $value   Untrusted value.
	 * @param int   $fallback When not a number.
	 */
	private static function int( $value, int $fallback = 0 ): int {
		return is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) ? (int) $value : $fallback;
	}
}
