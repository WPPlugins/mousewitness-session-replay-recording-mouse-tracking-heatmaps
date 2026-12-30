<?php
/**
 * Purges page caches when the printed tag changes.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Snippet;

defined( 'ABSPATH' ) || exit;

/**
 * A page cache keeps serving yesterday's <head>. After a connect, a key or
 * consent change, a disconnect or a deactivation that would mean a recorder
 * missing, stale or still present for hours, so every cache that can be reached
 * is purged. Each call is guarded; a cache plugin that is not installed is
 * skipped.
 */
final class CachePurge {

	/** Purges everything reachable. */
	public static function all(): void {
		/**
		 * Whether the plugin purges page caches when its tag changes.
		 *
		 * @param bool $purge Default true.
		 */
		if ( ! apply_filters( 'mousewitness_purge_caches', true ) ) {
			return;
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}
		if ( function_exists( 'spinupwp_purge_site' ) ) {
			spinupwp_purge_site();
		}
		if ( function_exists( 'pantheon_wp_clear_edge_all' ) ) {
			pantheon_wp_clear_edge_all();
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}
		if ( class_exists( 'comet_cache' ) && method_exists( 'comet_cache', 'clear' ) ) {
			\comet_cache::clear();
		}
		if ( class_exists( 'WpeCommon' ) ) {
			if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
				\WpeCommon::purge_memcached();
			}
			if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
				\WpeCommon::purge_varnish_cache();
			}
		}
		if ( function_exists( 'WP_Optimize' ) ) {
			$cache = WP_Optimize()->get_page_cache();
			if ( is_object( $cache ) && method_exists( $cache, 'purge' ) ) {
				$cache->purge();
			}
		}
		global $kinsta_cache;
		if ( is_object( $kinsta_cache ) && isset( $kinsta_cache->kinsta_cache_purge ) && method_exists( $kinsta_cache->kinsta_cache_purge, 'purge_complete_caches' ) ) {
			$kinsta_cache->kinsta_cache_purge->purge_complete_caches();
		}

		// Cache plugins that expose an action instead of a function: THEIR hooks, hence no prefix.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action( 'litespeed_purge_all' );
		do_action( 'breeze_clear_all_cache' );
		do_action( 'cache_enabler_clear_complete_cache' );
		do_action( 'rt_nginx_helper_purge_all' );
		do_action( 'wphb_clear_page_cache' );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		/** Fires after the plugin purged the page caches it knows. */
		do_action( 'mousewitness_caches_purged' );
	}
}
