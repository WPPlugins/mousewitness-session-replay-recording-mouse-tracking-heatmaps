<?php
/**
 * Does the home page actually carry the recorder?
 *
 * @package MouseWitness
 */

namespace MouseWitness\Snippet;

use MouseWitness\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches the home page the way a visitor would (logged out, past the page
 * cache) and counts the MouseWitness tags in it.
 *
 * States:
 *   found      our tag, exactly once
 *   duplicate  ours more than once, or ours next to another copy (a snippet
 *              pasted in the theme or a header/footer plugin: the first one
 *              to load wins, with its own site key and without our relay)
 *   foreign    not ours, but a MouseWitness tag with another site key
 *   missing    none at all (an optimiser removed it, a theme without wp_head …)
 *   excluded   the home page is on the excluded paths: nothing to check
 *   blocked    the page could not be fetched (basic auth, loopback refused)
 *
 * Nothing of this is sent anywhere.
 */
final class SelfCheck {

	/** Runs the check now and stores the result. */
	public static function run(): ?array {
		$site = Options::site();
		if ( '' === $site['mode'] ) {
			return null;
		}
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( Loader::is_excluded( is_string( $home ) ? $home : '/', Options::settings()['exclude_paths'] ) ) {
			$result = self::result( 'excluded' );
		} else {
			$response = wp_remote_get(
				add_query_arg( 'mw_check', wp_generate_password( 8, false ), home_url( '/' ) ),
				array(
					'timeout'     => 15,
					'redirection' => 3,
					'cookies'     => array(),
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter for loopback requests.
					'headers'     => array(
						'Cache-Control' => 'no-cache',
						'Pragma'        => 'no-cache',
					),
				)
			);
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				$result           = self::result( 'blocked' );
				$result['detail'] = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
			} else {
				$result = self::classify( (string) wp_remote_retrieve_body( $response ), $site['site_key'] );
			}
			// The page took its time: disconnected or connected to another site meanwhile, the result says nothing.
			Options::forget_cached();
			$now = Options::site();
			if ( $now['mode'] !== $site['mode'] || $now['site_key'] !== $site['site_key'] ) {
				return null;
			}
		}
		Options::update_site( array( 'self_check' => $result ) );
		return $result;
	}

	/**
	 * What the HTML contains. Pure, so it is unit-tested directly.
	 *
	 * @param string      $html     Page HTML.
	 * @param string|null $site_key Our site key.
	 */
	public static function classify( string $html, ?string $site_key ): array {
		$tags   = self::tags( $html );
		$ours   = count( array_keys( $tags['keys'], $site_key, true ) );
		$others = array_values( array_unique( array_diff( $tags['keys'], array( $site_key ) ) ) );
		$copies = $tags['inline'] + count( $tags['keys'] ) - $ours;

		if ( null !== $site_key && ( $ours > 1 || ( 1 === $ours && $copies > 0 ) ) ) {
			$state = 'duplicate';
		} elseif ( null !== $site_key && 1 === $ours ) {
			$state = 'found';
		} elseif ( $copies > 0 ) {
			$state = 'foreign';
		} else {
			$state = 'missing';
		}
		$result           = self::result( $state );
		$result['ours']   = $ours;
		$result['others'] = array_slice( array_filter( $others ), 0, 3 );
		return $result;
	}

	/**
	 * Every MouseWitness tag of a page: the site keys of `<script … mw.js …>`
	 * and `data-site="mw_…"` tags ('' for a tag without a key), and how many
	 * inline scripts load mw.js themselves. Tags inside an HTML comment do not
	 * run and do not count; a comment inside a script (the old way to hide code
	 * from browsers) is part of a script that runs.
	 *
	 * @param string $html Page HTML.
	 * @return array{keys:string[],inline:int}
	 */
	public static function tags( string $html ): array {
		$keys   = array();
		$inline = 0;
		// Whichever starts first is consumed whole, which tells the two cases apart.
		preg_match_all( '~<!---?>|<!--.*?-->|<script\b([^>]*)>(.*?)</script\s*>~is', $html, $scripts, PREG_SET_ORDER );
		foreach ( $scripts as $script ) {
			if ( ! isset( $script[2] ) ) {
				continue; // A comment.
			}
			$attrs = $script[1];
			$is_mw = preg_match( '~\bsrc\s*=\s*["\']?https?://(?:www\.)?mousewitness\.(?:com|app)/mw\.js~i', $attrs )
				|| preg_match( '~\bdata-site\s*=\s*["\']mw_~i', $attrs );
			if ( $is_mw ) {
				$keys[] = preg_match( '~\bdata-site\s*=\s*["\'](mw_[a-f0-9]{32})["\']~i', $attrs, $key ) ? strtolower( $key[1] ) : '';
			} elseif ( preg_match( '~mousewitness\.(?:com|app)/mw\.js~i', $script[2] ) ) {
				++$inline;
			}
		}
		return array(
			'keys'   => $keys,
			'inline' => $inline,
		);
	}

	/**
	 * An empty result of a state.
	 *
	 * @param string $state State.
	 */
	private static function result( string $state ): array {
		return array(
			'state'      => $state,
			'checked_at' => time(),
			'detail'     => '',
			'ours'       => 0,
			'others'     => array(),
		);
	}
}
