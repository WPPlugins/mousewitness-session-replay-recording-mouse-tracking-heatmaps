<?php
/**
 * Bootstraps the plugin.
 *
 * @package MouseWitness
 */

namespace MouseWitness;

use MouseWitness\Admin\Admin;
use MouseWitness\Admin\Rest;
use MouseWitness\Admin\SiteHealth;
use MouseWitness\Admin\Widget;
use MouseWitness\Snippet\CachePurge;
use MouseWitness\Snippet\Loader;
use MouseWitness\Snippet\Optimizers;
use MouseWitness\Snippet\SelfCheck;
use MouseWitness\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every part on `plugins_loaded`. No part does work at load time; each
 * registers hooks and waits. Nothing is sent to MouseWitness before the site
 * owner presses Connect.
 */
final class Plugin {

	const HOOK_DAILY = 'mousewitness_daily';

	/** Every cron hook the plugin schedules (uninstall and deactivation clear them). */
	const CRON_HOOKS = array( Sync::HOOK_SYNC, Sync::HOOK_SYNC_SOON, Sync::HOOK_SELF_CHECK, self::HOOK_DAILY );

	/** Registers everything. */
	public static function boot(): void {
		Loader::register();
		Optimizers::register();

		add_action( Sync::HOOK_SYNC, array( Sync::class, 'run' ) );
		add_action( Sync::HOOK_SYNC_SOON, array( Sync::class, 'run' ) );
		add_action( Sync::HOOK_SELF_CHECK, array( SelfCheck::class, 'run' ) );
		add_action( self::HOOK_DAILY, array( self::class, 'daily' ) );
		// Connect schedules the refresh; an admin visit restores a lost event. Not on 'init': the
		// connection option is not autoloaded, and visitors' pages should not read it.
		add_action( 'admin_init', array( Sync::class, 'ensure_scheduled' ) );
		add_action( 'rest_api_init', array( Rest::class, 'register' ) );

		// The WP Consent API asks plugins to declare that they follow it.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( MOUSEWITNESS_FILE ), '__return_true' );

		SiteHealth::register();
		if ( is_admin() ) {
			Admin::register();
			Widget::register();
		}
	}

	/** Once a day: check the home page again (local only, nothing is sent). */
	public static function daily(): void {
		if ( '' !== Options::site()['mode'] ) {
			SelfCheck::run();
		}
	}

	/** Activation: defaults and the daily check. Nothing is sent anywhere. */
	public static function activate(): void {
		add_option( Options::SETTINGS, Options::default_settings(), '', true );
		if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_DAILY );
		}
	}

	/**
	 * Deactivation: stop the schedules and take the recorder out of cached pages. The connection is kept.
	 *
	 * @param bool $network_wide Deactivated for every site of a network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			self::deactivate_site();
			return;
		}
		$ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			self::deactivate_site();
			restore_current_blog();
		}
	}

	/** One site's deactivation. */
	private static function deactivate_site(): void {
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
		if ( Loader::prints( Options::site() ) ) {
			CachePurge::all();
		}
	}
}
