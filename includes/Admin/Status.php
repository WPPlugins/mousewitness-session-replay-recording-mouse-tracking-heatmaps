<?php
/**
 * Everything the admin screen shows, from one place.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Admin;

use MouseWitness\Conflicts\Detector;
use MouseWitness\Connect\ConnectFlow;
use MouseWitness\Consent\CmpDetector;
use MouseWitness\Snippet\Loader;
use MouseWitness\Support\Crypto;
use MouseWitness\Support\Environment;
use MouseWitness\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * The status the REST API answers with. Never the token.
 */
final class Status {

	/**
	 * The status now.
	 *
	 * @param array|null $remote The cached MouseWitness status, when there is one.
	 */
	public static function get( ?array $remote = null ): array {
		$site       = Options::site();
		$connection = Options::connection();
		$problem    = ConnectFlow::problem();
		$sources    = CmpDetector::sources();
		$error      = is_array( $site['last_error'] ) ? $site['last_error'] : null;
		$stored     = ! empty( $connection['token'] );
		$readable   = $stored && null !== Crypto::decrypt( $connection['token'] );
		$moved      = Environment::moved();
		$consent    = CmpDetector::problem();

		return array(
			'version'          => MOUSEWITNESS_VERSION,
			'mode'             => $site['mode'],
			// A token this site can no longer read (changed security keys) is no connection: the screen asks for Connect again.
			'connected'        => 'connected' === $site['mode'] && $readable,
			'reconnect_needed' => $stored && ! $readable,
			'printing'         => Loader::prints( $site ),
			'site'             => array(
				'id'            => $site['site_id'],
				'name'          => $site['site_name'],
				'key'           => (string) $site['site_key'],
				'dashboard_url' => $site['dashboard_url'],
			),
			'recording'        => array(
				'state'  => $site['recording_state'],
				'reason' => $site['recording_reason'],
			),
			'connected_at'     => (int) ( $connection['connected_at'] ?? 0 ),
			'synced_at'        => (int) $site['synced_at'],
			'last_error'       => $error ? array(
				'code'   => sanitize_key( (string) ( $error['code'] ?? '' ) ),
				'reason' => sanitize_key( (string) ( $error['reason'] ?? '' ) ),
				'at'     => (int) ( $error['at'] ?? 0 ),
			) : null,
			'self_check'       => is_array( $site['self_check'] ) ? $site['self_check'] : null,
			'copy'             => array(
				'moved'   => $moved,
				'paused'  => (bool) $site['paused'],
				'message' => $moved ? self::moved_message( (bool) $site['paused'] ) : '',
			),
			'connect'          => array(
				'possible' => null === $problem,
				'problem'  => $problem,
				'message'  => null === $problem ? '' : ConnectFlow::problem_message( $problem ),
			),
			'consent'          => array(
				'sources'   => CmpDetector::names(),
				'relayed'   => ! empty( $sources ),
				'attribute' => Loader::consent_attribute( $site, $sources ),
				'problem'   => $consent,
				'message'   => CmpDetector::problem_message( $consent ),
				// Where the administrator fixes it: Real Cookie Banner's own screen.
				'url'       => 'rcb_service' === $consent ? admin_url( 'admin.php?page=' . ( defined( 'RCB_SLUG' ) ? RCB_SLUG : 'real-cookie-banner' ) . '-component' ) : '',
			),
			'conflicts'        => Detector::all(),
			'settings'         => Options::settings(),
			'remote'           => $remote,
			'api_base'         => MOUSEWITNESS_API_BASE,
		);
	}

	/**
	 * What to tell the administrator of a site that lives elsewhere than where it was connected.
	 *
	 * Many staging copies say "production", so both cases are named even while the recorder is on.
	 *
	 * @param bool $paused The recorder is off here.
	 */
	public static function moved_message( bool $paused ): string {
		return $paused
			? __( 'This site was connected under another address, so the recorder is off here and a copy does not record into your live site. If this is now your real site, connect again. If it is a copy, disconnect it here. Your live site stays connected.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
			: __( 'This site was connected under another address, and MouseWitness may not accept recordings from the new one. If this is now your real site, connect again. If it is a copy, disconnect it here. Your live site stays connected.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' );
	}
}
