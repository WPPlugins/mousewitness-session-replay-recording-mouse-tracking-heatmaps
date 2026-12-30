/**
 * The three steps under the band when not connected, each a small drawing.
 */
import { __, sprintf } from '@wordpress/i18n';
import { HowPicture } from '../icons';

export default function HowItWorks( { sources } ) {
	const banner = sources[ 0 ];
	const steps = [
		[
			__( 'Connect once', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			__(
				'Approve on mousewitness.com and pick your site. The recorder goes on every public page, never in wp-admin.',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
		],
		[
			__(
				'Your cookie banner decides',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			banner
				? sprintf(
						/* translators: %s: name of the cookie banner plugin, like Complianz */
						__(
							'%s found on this site: nothing is recorded until a visitor says yes. Logged-in users are left out.',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						),
						banner
					)
				: __(
						'With a cookie banner, nothing is recorded until a visitor says yes. Logged-in users are left out.',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
		],
		[
			__( 'Only the odd visits', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			__(
				'Rage clicks, dead clicks, form errors. The latest show up here, each with its replay.',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
		],
	];
	return (
		<ol className="mw-how">
			{ steps.map( ( [ title, text ], i ) => (
				<li key={ title }>
					<div className="mw-how__pic">
						<HowPicture kind={ i + 1 } />
					</div>
					<h2>{ title }</h2>
					<p>{ text }</p>
				</li>
			) ) }
		</ol>
	);
}
