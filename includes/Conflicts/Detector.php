<?php
/**
 * A second MouseWitness snippet: on the page, in the theme, in a header/footer plugin.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Conflicts;

use MouseWitness\Snippet\Optimizers;
use MouseWitness\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * A snippet pasted by hand before the plugin was installed keeps loading next
 * to the plugin's own tag. The recorder starts once per page, so the first copy
 * to load wins: maybe into another site, maybe without the cookie banner relay.
 * This looks where people paste it, and at what the home page really carries
 * (the self-check), which catches what no list of places can.
 *
 * Each finding: id, severity (critical, warning, info), title, detail, where.
 */
final class Detector {

	/** Options of header/footer plugins and themes that hold pasted code: option => [ label, keys or null for a string ]. */
	const CODE_OPTIONS = array(
		'ihaf_insert_header'      => array( 'WPCode / Insert Headers and Footers', null ),
		'ihaf_insert_body'        => array( 'WPCode / Insert Headers and Footers', null ),
		'ihaf_insert_footer'      => array( 'WPCode / Insert Headers and Footers', null ),
		'auhfc_settings_sitewide' => array( 'Head & Footer Code', array( 'head', 'body', 'footer' ) ),
		'hefo'                    => array( 'Head, Footer and Post Injections', array( 'head', 'body', 'footer' ) ),
		'et_divi'                 => array( 'Divi (Theme Options → Integration)', array( 'divi_integration_head', 'divi_integration_body', 'divi_integration_single_top', 'divi_integration_single_bottom' ) ),
	);

	/** Theme files where a snippet is pasted most often. */
	const THEME_FILES = array( 'header.php', 'footer.php', 'functions.php' );

	/** Every finding now. */
	public static function all(): array {
		$site     = Options::site();
		$findings = array();
		$severity = '' === $site['mode'] ? 'info' : 'critical';

		foreach ( self::pasted() as $where ) {
			$findings[] = array(
				'id'       => 'pasted_snippet',
				'severity' => $severity,
				'title'    => __( 'A MouseWitness snippet is pasted on this site', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				'detail'   => '' === $site['mode']
					? __( 'Remove it once the plugin is connected. Otherwise the copy that loads first is used, and it may ignore your cookie banner or record into another site.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
					: __( 'The plugin already adds the recorder. Remove the pasted copy: the one that loads first is used, and it may ignore your cookie banner or record into another site.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				'where'    => $where,
			);
		}

		$check = is_array( $site['self_check'] ) ? $site['self_check'] : null;
		if ( $check && in_array( $check['state'], array( 'duplicate', 'foreign' ), true ) ) {
			$findings[] = array(
				'id'       => 'page_' . $check['state'],
				'severity' => 'critical',
				'title'    => 'duplicate' === $check['state']
					? __( 'Your home page loads MouseWitness more than once', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
					: __( 'Your home page loads MouseWitness with another site key', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				'detail'   => __( 'A copy of the snippet is in your theme, a header/footer plugin or a tag manager. Remove it: the plugin adds the recorder itself.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				'where'    => __( 'Home page', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			);
		}

		if ( '' !== $site['mode'] && Optimizers::delay_js_active() ) {
			$findings[] = array(
				'id'       => 'delay_js',
				'severity' => 'info',
				'title'    => __( 'A performance plugin delays JavaScript', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				'detail'   => __( 'The recorder is excluded from the delay, so visits that leave without a click are recorded too.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				'where'    => '',
			);
		}
		return $findings;
	}

	/** Where a snippet is pasted: labels of the places found. */
	public static function pasted(): array {
		$where = array();
		foreach ( self::CODE_OPTIONS as $option => list( $label, $keys ) ) {
			$value = get_option( $option, null );
			$texts = null === $keys ? array( $value ) : ( is_array( $value ) ? array_intersect_key( $value, array_flip( $keys ) ) : array() );
			foreach ( $texts as $text ) {
				if ( is_string( $text ) && self::has_snippet( $text ) ) {
					$where[] = $label;
					break;
				}
			}
		}
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
			foreach ( self::THEME_FILES as $file ) {
				$path = trailingslashit( $dir ) . $file;
				if ( is_readable( $path ) && filesize( $path ) < 1024 * 1024 && self::has_snippet( (string) file_get_contents( $path ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local theme file, read only.
					/* translators: %s: theme file name, e.g. header.php */
					$where[] = sprintf( __( 'Theme file %s', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), basename( $dir ) . '/' . $file );
				}
			}
		}
		return array_values( array_unique( $where ) );
	}

	/**
	 * Whether some text carries a MouseWitness snippet that is not commented out.
	 *
	 * @param string $text HTML, or a PHP file.
	 */
	public static function has_snippet( string $text ): bool {
		$snippet = '~mousewitness\.(?:com|app)/mw\.js|data-site\s*=\s*["\']mw_[a-f0-9]{32}~i';
		return preg_match( $snippet, $text ) && preg_match( $snippet, self::without_comments( $text ) );
	}

	/**
	 * Code without its PHP and HTML comments. A comment inside a script stays:
	 * there it is the old way to hide code from browsers, and the code runs.
	 *
	 * @param string $text HTML, or a PHP file.
	 */
	private static function without_comments( string $text ): string {
		if ( false !== strpos( $text, '<?' ) && function_exists( 'token_get_all' ) ) {
			$code = '';
			foreach ( token_get_all( $text ) as $token ) {
				$code .= is_array( $token ) ? ( in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? "\n" : $token[1] ) : $token;
			}
			$text = $code;
		}
		$live = preg_replace_callback(
			'~<!---?>|<!--.*?-->|<script\b[^>]*>.*?</script\s*>~is',
			static function ( $part ) {
				return '!' === $part[0][1] ? '' : $part[0];
			},
			$text
		);
		return is_string( $live ) ? $live : $text;
	}
}
