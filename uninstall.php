<?php
/**
 * Removes everything the plugin stored, and disconnects the site.
 *
 * @package MouseWitness
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/Autoloader.php';
\MouseWitness\Autoloader::register();

if ( ! defined( 'MOUSEWITNESS_VERSION' ) ) {
	define( 'MOUSEWITNESS_VERSION', '0.1.0' );
}
if ( ! defined( 'MOUSEWITNESS_API_BASE' ) ) {
	define( 'MOUSEWITNESS_API_BASE', 'https://mousewitness.com' );
}

/**
 * One site's cleanup: every option, transient, cron event and meta.
 *
 * @return string|null The token to revoke, when there is one.
 */
function mousewitness_uninstall_site() {
	// A copy of a site (staging) holds the original's token: revoking it would end the original's connection.
	$token = \MouseWitness\Support\Environment::moved() ? null : \MouseWitness\Sync::token();

	foreach ( \MouseWitness\Support\Options::ALL as $option ) {
		delete_option( $option );
	}
	foreach ( \MouseWitness\Plugin::CRON_HOOKS as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	delete_transient( \MouseWitness\Sync::LOCK );
	delete_transient( \MouseWitness\Admin\Rest::CACHE_ODD );
	delete_transient( \MouseWitness\Admin\Rest::CACHE_REMOTE );
	// Only administrators can start Connect; a shop's customers can be hundreds of thousands.
	$admins = get_users(
		array(
			'fields'     => 'ID',
			'capability' => 'manage_options',
		)
	);
	foreach ( $admins as $user_id ) {
		delete_transient( \MouseWitness\Connect\ConnectFlow::PENDING_PREFIX . (int) $user_id );
	}

	// Transients left in the options table under another user id (a user deleted meanwhile).
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup on uninstall.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_mousewitness_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_mousewitness_' ) . '%'
		)
	);
	// No user meta is written today; any key with the prefix is removed for future versions.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup on uninstall.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'mousewitness_' ) . '%' ) );

	\MouseWitness\Snippet\CachePurge::all();
	return $token;
}

$mousewitness_tokens = array();
if ( is_multisite() ) {
	// 0 is "all": without it WordPress returns the first 100 sites.
	$mousewitness_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $mousewitness_site_ids as $mousewitness_site_id ) {
		switch_to_blog( $mousewitness_site_id );
		$mousewitness_tokens[] = mousewitness_uninstall_site();
		restore_current_blog();
	}
} else {
	$mousewitness_tokens[] = mousewitness_uninstall_site();
}

// Last, because it waits for the network: a large network cut off here is already clean.
foreach ( array_filter( $mousewitness_tokens ) as $mousewitness_token ) {
	// Best effort, three seconds each: the site is leaving either way.
	\MouseWitness\Api\Client::disconnect( $mousewitness_token, 3 );
}
