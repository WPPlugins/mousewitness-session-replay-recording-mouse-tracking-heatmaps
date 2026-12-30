<?php
/**
 * Keeps performance plugins from delaying, deferring or bundling the recorder.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Snippet;

use MouseWitness\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * The attributes on the tags (Loader::opt_out_attributes) are the first line;
 * these filters are the second, for tools that match scripts by URL or content.
 * Each filter is the tool's own exclusion list; adding to a filter whose plugin
 * is not installed does nothing.
 */
final class Optimizers {

	/** What identifies our scripts to a URL or content matcher. */
	public static function patterns(): array {
		$patterns = array( 'mousewitness.com/mw.js', 'mwConsentBridge' );
		$key      = Options::site()['site_key'];
		if ( null !== $key ) {
			$patterns[] = $key;
		}
		return $patterns;
	}

	/** Registers the exclusions. */
	public static function register(): void {
		$add = static function ( $excluded ) {
			return array_values( array_unique( array_merge( (array) $excluded, self::patterns() ) ) );
		};

		// WP Rocket: delay JS, defer, combine inline, minify/combine external.
		add_filter( 'rocket_delay_js_exclusions', $add );
		add_filter( 'rocket_exclude_defer_js', $add );
		add_filter( 'rocket_exclude_inline_js', $add );
		add_filter( 'rocket_exclude_js', $add );
		// LiteSpeed Cache: defer/delay, minify/combine.
		add_filter( 'litespeed_optm_js_defer_exc', $add );
		add_filter( 'litespeed_optimize_js_excludes', $add );
		// SiteGround Optimizer: combine (inline content and external paths).
		add_filter( 'sgo_javascript_combine_excluded_inline_content', $add );
		add_filter( 'sgo_javascript_combine_excluded_external_paths', $add );
		// Perfmatters: delay and defer.
		add_filter( 'perfmatters_delay_js_exclusions', $add );
		add_filter( 'perfmatters_defer_js_exclusions', $add );
		// Autoptimize takes a comma-separated string, or an array with the exclusions as KEYS ('remove' as value drops a script).
		add_filter(
			'autoptimize_filter_js_exclude',
			static function ( $excluded ) {
				if ( is_array( $excluded ) ) {
					return $excluded + array_fill_keys( self::patterns(), '' );
				}
				$excluded = is_string( $excluded ) ? $excluded : '';
				return trim( $excluded . ', ' . implode( ', ', self::patterns() ), ', ' );
			}
		);
		// W3 Total Cache: no minify/combine for a tag that is ours.
		add_filter(
			'w3tc_minify_js_do_tag_minification',
			static function ( $minify, $script_tag = '' ) {
				return self::is_ours( (string) $script_tag ) ? false : $minify;
			},
			10,
			2
		);
		// Jetpack Boost reads data-jetpack-boost="ignore" on the tag itself.
	}

	/**
	 * Whether a script tag or its content is ours.
	 *
	 * @param string $markup Script tag or content.
	 */
	public static function is_ours( string $markup ): bool {
		foreach ( self::patterns() as $pattern ) {
			if ( '' !== $pattern && false !== strpos( $markup, $pattern ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether a known "delay JavaScript until interaction" feature is on (for Site Health and the status). */
	public static function delay_js_active(): bool {
		if ( function_exists( 'get_rocket_option' ) && get_rocket_option( 'delay_js' ) ) {
			return true;
		}
		$litespeed = get_option( 'litespeed.conf.optm-js_defer' );
		if ( ! empty( $litespeed ) && 2 === (int) $litespeed ) {
			return true;
		}
		$perfmatters = get_option( 'perfmatters_options' );
		return is_array( $perfmatters ) && ! empty( $perfmatters['assets']['delay_js'] );
	}
}
