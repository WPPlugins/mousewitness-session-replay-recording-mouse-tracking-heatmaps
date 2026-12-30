<?php
/**
 * Plugin Name:       MouseWitness – Session Replay & Recording, Mouse Tracking & Heatmaps
 * Plugin URI:        https://mousewitness.com
 * Description:       Session replay and heatmaps for rage clicks, dead clicks and failed forms. MouseWitness groups issues and ranks them by visitors affected.
 * Version:           0.1.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            MouseWitness
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mousewitness-session-replay-recording-mouse-tracking-heatmaps
 *
 * @package MouseWitness
 */

defined( 'ABSPATH' ) || exit;

define( 'MOUSEWITNESS_VERSION', '0.1.0' );
define( 'MOUSEWITNESS_FILE', __FILE__ );
define( 'MOUSEWITNESS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MOUSEWITNESS_URL', plugin_dir_url( __FILE__ ) );

/*
 * Where the plugin talks to MouseWitness: the apex, never `www.` (a redirected
 * POST turns into a GET). Overridable in wp-config.php only, for local
 * development; never from the admin screen.
 */
if ( ! defined( 'MOUSEWITNESS_API_BASE' ) ) {
	define( 'MOUSEWITNESS_API_BASE', 'https://mousewitness.com' );
}

require_once MOUSEWITNESS_DIR . 'includes/Autoloader.php';
\MouseWitness\Autoloader::register();

register_activation_hook( __FILE__, array( \MouseWitness\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \MouseWitness\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \MouseWitness\Plugin::class, 'boot' ) );
