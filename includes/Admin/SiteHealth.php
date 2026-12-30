<?php
/**
 * Tools → Site Health.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Admin;

use MouseWitness\Conflicts\Detector;
use MouseWitness\Consent\CmpDetector;
use MouseWitness\Snippet\Loader;
use MouseWitness\Support\Environment;
use MouseWitness\Support\Options;
use MouseWitness\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * Two tests (is the recorder installed and current; is it there twice) and a
 * section in Site Health → Info. Never the token.
 */
final class SiteHealth {

	/** Registers the tests and the debug section. */
	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
		add_filter( 'debug_information', array( self::class, 'debug' ) );
	}

	/**
	 * Adds the direct tests.
	 *
	 * @param array $tests Tests.
	 */
	public static function tests( $tests ): array {
		$tests                                      = (array) $tests;
		$tests['direct']['mousewitness_recorder']   = array(
			'label' => __( 'MouseWitness recorder', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			'test'  => array( self::class, 'test_recorder' ),
		);
		$tests['direct']['mousewitness_duplicates'] = array(
			'label' => __( 'MouseWitness snippet pasted twice', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			'test'  => array( self::class, 'test_duplicates' ),
		);
		return $tests;
	}

	/**
	 * One result.
	 *
	 * @param string $status      good, recommended or critical.
	 * @param string $label       Headline.
	 * @param string $description Explanation.
	 * @param string $test        Test id.
	 */
	private static function result( string $status, string $label, string $description, string $test ): array {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => sprintf(
				'<p><a href="%s">%s</a></p>',
				esc_url( admin_url( 'admin.php?page=mousewitness' ) ),
				esc_html__( 'Open MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
			),
			'test'        => $test,
		);
	}

	/** Is the recorder installed, current and on the page? */
	public static function test_recorder(): array {
		$site  = Options::site();
		$check = is_array( $site['self_check'] ) ? $site['self_check'] : null;
		$id    = 'mousewitness_recorder';

		if ( '' === $site['mode'] ) {
			$error = is_array( $site['last_error'] ) ? (string) ( $site['last_error']['code'] ?? '' ) : '';
			if ( in_array( $error, array( 'disconnected_revoked', 'disconnected_invalid' ), true ) ) {
				return self::result( 'critical', __( 'MouseWitness was disconnected', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), __( 'MouseWitness ended this connection (disconnected in the app, or the site was deleted), so nothing is recorded. Connect again to keep recording.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), $id );
			}
			return self::result( 'recommended', __( 'MouseWitness is not set up yet', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), __( 'Connect your MouseWitness site so the plugin can add the recorder to your pages.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), $id );
		}
		if ( $site['paused'] ) {
			return self::result( 'recommended', __( 'MouseWitness is paused on this copy of the site', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), __( 'This site was connected under another address. The recorder stays off so a staging copy does not record into your live site.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), $id );
		}
		// These two come before "has not checked in": they are why it has not.
		if ( 'connected' === $site['mode'] && Environment::moved() ) {
			return self::result( 'recommended', __( 'The address of this site changed since MouseWitness was connected', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), Status::moved_message( false ), $id );
		}
		if ( 'connected' === $site['mode'] && null === Sync::token() ) {
			return self::result( 'recommended', __( 'MouseWitness has to be connected again', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), Admin::reconnect_message(), $id );
		}
		if ( 'connected' === $site['mode'] && time() - (int) $site['synced_at'] > DAY_IN_SECONDS ) {
			return self::result( 'recommended', __( 'MouseWitness has not checked in for over a day', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), __( 'The recorder keeps working with the last settings it received, but changes are not picked up. WP-Cron may be disabled, or a firewall may block requests to mousewitness.com.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), $id );
		}
		// Usercentrics is read through Consent Mode, which cannot be checked from here: the screen says so, no warning.
		$problem = CmpDetector::problem();
		if ( null !== $problem && 'usercentrics' !== $problem ) {
			return self::result( 'recommended', __( 'MouseWitness cannot read your cookie banner yet', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), CmpDetector::problem_message( $problem ), $id );
		}
		if ( $check && in_array( $check['state'], array( 'missing', 'duplicate', 'foreign' ), true ) ) {
			return self::result( 'critical', __( 'The MouseWitness recorder is not working correctly on your home page', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), __( 'Open MouseWitness for the details: the recorder may be missing or present twice.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), $id );
		}
		return self::result( 'good', __( 'MouseWitness is installed', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), __( 'The recorder is on your pages and up to date.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), $id );
	}

	/** Is a snippet pasted next to the plugin's own? */
	public static function test_duplicates(): array {
		$critical = array_filter(
			Detector::all(),
			static function ( $finding ) {
				return 'critical' === $finding['severity'];
			}
		);
		if ( empty( $critical ) ) {
			return self::result( 'good', __( 'MouseWitness is added once', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), __( 'No second MouseWitness snippet was found in your theme, header/footer plugins or home page.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ), 'mousewitness_duplicates' );
		}
		$first = reset( $critical );
		return self::result( 'critical', (string) $first['title'], trim( $first['detail'] . ' ' . $first['where'] ), 'mousewitness_duplicates' );
	}

	/**
	 * The plugin's section in Site Health → Info.
	 *
	 * @param array $info Sections.
	 */
	public static function debug( $info ): array {
		$info                 = (array) $info;
		$site                 = Options::site();
		$check                = is_array( $site['self_check'] ) ? $site['self_check'] : array();
		$info['mousewitness'] = array(
			'label'  => __( 'MouseWitness', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			'fields' => array(
				'version'    => array(
					'label' => __( 'Plugin version', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => MOUSEWITNESS_VERSION,
				),
				'mode'       => array(
					'label' => __( 'Setup', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => '' === $site['mode'] ? __( 'Not set up', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) : $site['mode'],
				),
				'site_key'   => array(
					'label' => __( 'Site key', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => (string) $site['site_key'],
				),
				'printing'   => array(
					'label' => __( 'Recorder printed', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => Loader::prints( $site ) ? __( 'Yes', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) : __( 'No', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
				),
				'recording'  => array(
					'label' => __( 'Recording', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => $site['recording_state'] . ( $site['recording_reason'] ? ' (' . $site['recording_reason'] . ')' : '' ),
				),
				'consent'    => array(
					'label' => __( 'Consent read from', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => CmpDetector::usercentrics() ? 'Google Consent Mode (Usercentrics)' : implode( ', ', CmpDetector::names() ),
				),
				'synced'     => array(
					'label' => __( 'Last refresh', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => $site['synced_at'] ? gmdate( 'c', (int) $site['synced_at'] ) : '—',
				),
				'self_check' => array(
					'label' => __( 'Home page check', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => isset( $check['state'] ) ? $check['state'] . ' (' . gmdate( 'c', (int) $check['checked_at'] ) . ')' : '—',
				),
				'error'      => array(
					'label' => __( 'Last error', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => is_array( $site['last_error'] ) ? (string) ( $site['last_error']['code'] ?? '' ) : '—',
				),
				'api'        => array(
					'label' => __( 'API address', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
					'value' => MOUSEWITNESS_API_BASE,
				),
			),
		);
		return $info;
	}
}
