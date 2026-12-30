/**
 * Every code the PHP side reports, in one plain sentence a site owner can act on.
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * After the browser comes back from mousewitness.com.
 *
 * @param {string} code The `mousewitness_notice` code of the return address.
 * @return {?{ok: boolean, text: string}} The message, if any.
 */
export function returnMessage( code ) {
	const ok = ( text ) => ( { ok: true, text } );
	const bad = ( text ) => ( { ok: false, text } );
	switch ( code ) {
		case 'connected':
			return ok(
				__(
					'Connected. The recorder is on your pages.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'manual_saved':
			return ok(
				__(
					'Site key saved. The recorder is now on your pages.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'disconnected':
			return ok(
				__(
					'Disconnected. The recorder is no longer on your pages.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'connect_cancelled':
			return bad(
				__(
					'Connecting was cancelled on mousewitness.com, so nothing changed.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'connect_expired':
		case 'connect_again':
			return bad(
				__(
					'That connection request expired or was started in another tab.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'connect_blocked':
			return bad(
				__(
					'A firewall or proxy between your site and mousewitness.com answered instead of MouseWitness. Ask your host to allow mousewitness.com, or paste the code instead.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'connect_rate_limited':
			return bad(
				__(
					'Too many connection attempts. Wait a few minutes, then connect again.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'connect_failed':
			return bad(
				__(
					'MouseWitness refused the connection or could not be reached.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		case 'key_invalid':
			return bad(
				__(
					'This does not look like a MouseWitness site key (mw_ followed by 32 letters and digits).',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		default:
			return null;
	}
}

/**
 * What to do when the connection no longer fits this site, or null: the site
 * lives at another address than it was connected under, or changed security keys
 * made the connection unreadable. The recorder may still be on the pages.
 *
 * @param {Object} status The status from Rest.php.
 * @return {?{title: string, text: string}} A heading and what to do.
 */
export function renewal( status ) {
	if ( status.copy.moved || status.copy.paused ) {
		return {
			title: status.copy.paused
				? __(
						'This looks like a copy of your site',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					)
				: __(
						'The address of this site changed',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
			text: status.connect.possible
				? status.copy.message
				: [
						status.copy.message,
						status.connect.message,
						// The site key alone does not do: visits from an unlisted address are refused.
						__(
							'If this is your real site, also add its address to the site’s domains in MouseWitness.',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						),
					].join( ' ' ),
		};
	}
	if ( status.mode === 'connected' && status.reconnect_needed ) {
		return {
			title: __(
				'Connect MouseWitness again',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			text: [
				__(
					'WordPress’s security keys changed, so this site can no longer read its connection. Recording goes on with the last settings. Connect again to update settings and see odd sessions here.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
				status.connect.message,
			]
				.filter( Boolean )
				.join( ' ' ),
		};
	}
	return null;
}

/**
 * Why a connection ended without the admin pressing Disconnect, or ''.
 *
 * @param {Object} status The status from Rest.php.
 * @return {string} One sentence.
 */
export function endedMessage( status ) {
	const error = status.last_error;
	if ( status.mode || ! error ) {
		return '';
	}
	if ( error.reason === 'site_deleted' ) {
		return __(
			'This site was deleted in MouseWitness, so the recorder came off your pages. Connect again to keep recording.',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	}
	if (
		error.code === 'disconnected_revoked' ||
		error.code === 'disconnected_invalid'
	) {
		return __(
			'Disconnected from MouseWitness (in the app, or connected again elsewhere). Connect again to keep recording.',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	}
	return '';
}

/**
 * The self-check of the home page, as the checklist's second line.
 *
 * @param {?Object} check   `self_check` of the status.
 * @param {Array}   sources Names of the cookie banners found.
 * @return {{done: boolean, text: string}} State and words.
 */
export function selfCheckLine( check, sources ) {
	switch ( check && check.state ) {
		case 'found':
		case 'duplicate':
			return {
				done: true,
				text: sources.length
					? sprintf(
							/* translators: %s: name of the cookie banner plugin, like Complianz */
							__(
								'Found on the home page, after %s',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							),
							sources[ 0 ]
						)
					: __(
							'Found on the home page',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						),
			};
		case 'missing':
			return {
				done: false,
				text: __(
					'Not on the home page yet. A page cache may still serve the old page.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
			};
		case 'foreign':
			return {
				done: false,
				text: __(
					'The home page loads MouseWitness with another site key.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
			};
		case 'excluded':
			return {
				done: false,
				text: __(
					'Your home page is an excluded page, so it was not checked.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
			};
		case 'blocked':
			return {
				done: false,
				text: __(
					'The home page could not be checked from here (a firewall or a login page answered).',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
			};
		default:
			return {
				done: false,
				text: __(
					'Not checked yet.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
			};
	}
}

/**
 * The status beside the title in the band: `tone` is the dot.
 *
 * @param {Object} status The status.
 * @param {string} visits Whether visits arrive: 'seen', 'waiting' or 'unknown'.
 * @param {string} host   This site's host name.
 * @return {{tone: string, text: string}} The line.
 */
export function bandStatus( status, visits, host ) {
	if ( status.copy.paused ) {
		return {
			tone: 'red',
			text: __(
				'Off at this address',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
		};
	}
	if ( status.copy.moved ) {
		return {
			tone: 'red',
			text: __(
				'Site address changed',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
		};
	}
	if ( status.mode === 'connected' && status.reconnect_needed ) {
		return {
			tone: 'red',
			text: __(
				'Connection has to be renewed',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
		};
	}
	const rec =
		( status.remote && status.remote.recording ) || status.recording;
	if ( rec.state === 'paused' ) {
		return rec.reason === 'plan_limit'
			? {
					tone: 'red',
					text: __(
						'Paused · plan limit reached',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
				}
			: {
					tone: 'red',
					text: __(
						'Paused in MouseWitness',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
				};
	}
	if ( status.mode === 'manual' ) {
		return {
			tone: 'on',
			text: sprintf(
				/* translators: %s: this site's host name */
				__(
					'Recording with your site key · %s',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
				host
			),
		};
	}
	if ( visits === 'unknown' ) {
		return {
			tone: 'ring',
			text: __(
				'No answer from MouseWitness',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
		};
	}
	if ( visits === 'waiting' ) {
		return {
			tone: 'ring',
			text: __(
				'Waiting for first visit',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
		};
	}
	return {
		tone: 'on',
		text: sprintf(
			/* translators: %s: this site's host name, like example-shop.com */
			__( 'Receiving · %s', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			host
		),
	};
}

/**
 * The cookie consent line.
 *
 * @param {Object} consent `consent` of the status.
 * @return {string} One line.
 */
export function consentLine( consent ) {
	const name = consent.sources[ 0 ];
	if ( consent.message ) {
		return consent.message; // Why the visitor's choice does not arrive, and what to do.
	}
	if ( name ) {
		return sprintf(
			/* translators: %s: name of the cookie banner plugin, like Complianz */
			__(
				'%s found, recording waits for consent',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			name
		);
	}
	if ( consent.attribute === 'api' ) {
		return __(
			'Recording waits for consent from your cookie banner',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	}
	if ( consent.attribute === 'none' ) {
		return __(
			'No cookie banner found. Recording starts on the first page view.',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	}
	return __(
		'No cookie banner found. Recording waits for Google Consent Mode, so nothing is recorded without it.',
		'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
	);
}

/**
 * A plan's name.
 *
 * @param {string} plan The plan id.
 * @return {string} Its name.
 */
export const planName = ( plan ) =>
	( { free: 'Free', pro: 'Pro', team: 'Team' } )[ plan ] || plan;
