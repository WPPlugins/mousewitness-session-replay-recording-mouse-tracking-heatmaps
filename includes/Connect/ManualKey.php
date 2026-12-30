<?php
/**
 * Manual setup: a pasted site key (or the snippet that carries it).
 *
 * @package MouseWitness
 */

namespace MouseWitness\Connect;

use MouseWitness\Support\Validate;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the site key out of what was pasted, and nothing else: the plugin then
 * prints its OWN tag with that key. What was pasted is never echoed into a page.
 */
final class ManualKey {

	/**
	 * The values of a pasted key or snippet.
	 *
	 * @param string $input Pasted text.
	 * @return array{site_key:string,src:string,consent:string}|\WP_Error
	 */
	public static function parse( string $input ) {
		$input = trim( $input );
		if ( strlen( $input ) > 2000 ) {
			return new \WP_Error( 'mousewitness_key_too_long', __( 'That is longer than a MouseWitness site key. Paste only the key (mw_…) or the one-line snippet from your site’s install page.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) );
		}
		if ( preg_match( '/mw[ca]_[A-Za-z0-9_-]{43}/', $input ) ) {
			return new \WP_Error( 'mousewitness_key_secret', __( 'This is not a site key. Paste the site key from your site’s install page: it starts with mw_.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) );
		}
		if ( preg_match( '/^mw_[a-f0-9]{32}$/Di', $input ) ) {
			return array(
				'site_key' => strtolower( $input ),
				'src'      => Validate::DEFAULT_SRC,
				'consent'  => 'consent_mode',
			);
		}
		if ( ! preg_match( '/data-site\s*=\s*["\'](mw_[a-f0-9]{32})["\']/i', $input, $key ) ) {
			return new \WP_Error( 'mousewitness_key_invalid', __( 'This does not look like a MouseWitness site key. Copy it again from your site’s install page: mw_ followed by 32 letters and digits.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) );
		}
		$src = Validate::DEFAULT_SRC;
		if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $input, $found ) ) {
			// Older guides named mousewitness.app; the plugin prints its own tag from mousewitness.com either way.
			$src = preg_match( '~^https://mousewitness\.(?:com|app)/mw\.js$~D', $found[1] ) ? Validate::DEFAULT_SRC : null;
			if ( null === $src ) {
				return new \WP_Error( 'mousewitness_key_src', __( 'This snippet loads a script from somewhere other than MouseWitness. Copy it again from your site’s install page.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) );
			}
		}
		return array(
			'site_key' => strtolower( $key[1] ),
			'src'      => $src,
			'consent'  => preg_match( '/data-consent\s*=\s*["\'](api|none)["\']/i', $input, $consent ) ? strtolower( $consent[1] ) : 'consent_mode',
		);
	}
}
