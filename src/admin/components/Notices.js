/**
 * What needs the admin besides the next step: a second snippet (one notice
 * with the fix), a connection to renew, and the paused recording.
 */
import { __, sprintf } from '@wordpress/i18n';
import { External } from '../icons';
import { day, nextMonth, number } from '../format';

/**
 * One notice for every critical finding of the conflict detector.
 *
 * @param {Object}   props           Props.
 * @param {Array}    props.conflicts Findings.
 * @param {Function} props.onCheck   Checks the home page again.
 * @param {boolean}  props.busy      A call runs.
 */
export function ConflictNotice( { conflicts, onCheck, busy } ) {
	const critical = conflicts.filter( ( c ) => c.severity === 'critical' );
	if ( ! critical.length ) {
		return null;
	}
	const first = critical[ 0 ];
	const where = [
		...new Set( critical.map( ( c ) => c.where ).filter( Boolean ) ),
	];
	return (
		<div className="mw-notice" role="status">
			<h2>{ first.title }</h2>
			<p>
				{ first.detail }
				{ where.length > 0 && (
					<>
						{ ' ' }
						{ sprintf(
							/* translators: %s: where the copy was found, like "Theme: header.php" */
							__(
								'Found in: %s.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							),
							where.join( ', ' )
						) }
					</>
				) }
			</p>
			<button
				type="button"
				className="mw-out"
				onClick={ onCheck }
				disabled={ busy }
			>
				{ busy
					? __( 'Checking…', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
					: __(
							'I removed it, check again',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
			</button>
		</div>
	);
}

/**
 * The connection no longer fits this site (another address, unreadable token):
 * why, and Connect again. Disconnect stays in the settings.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.notice    `{title, text}` from renewal().
 * @param {boolean}  props.possible  Connect can work on this site.
 * @param {Function} props.onConnect Starts Connect.
 * @param {boolean}  props.busy      Connect is under way.
 */
export function RenewNotice( { notice, possible, onConnect, busy } ) {
	return (
		<div className="mw-notice" role="status">
			<h2>{ notice.title }</h2>
			<p>{ notice.text }</p>
			{ possible && (
				<button
					type="button"
					className="mw-out"
					onClick={ onConnect }
					disabled={ busy }
					aria-busy={ busy }
				>
					{ __(
						'Connect again',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</button>
			) }
		</div>
	);
}

/**
 * Recording paused: the plan's replays are used, or it was paused in the app.
 *
 * @param {Object} props        Props.
 * @param {Object} props.remote MouseWitness's status of the site.
 * @param {Object} props.rec    `{state, reason}`.
 * @param {string} props.plan   The plan page.
 * @param {string} props.url    The site in MouseWitness.
 */
export function PausedBlock( { remote, rec, plan, url } ) {
	if ( rec.reason !== 'plan_limit' ) {
		return (
			<div className="mw-pale">
				<div className="mw-pale__text">
					<h2>
						{ __(
							'Recording is paused in MouseWitness',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</h2>
					<p>
						{ __(
							'Nothing is recorded until you resume it in the site’s settings.',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</p>
				</div>
				{ url && (
					<a
						className="mw-out"
						href={ url }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __(
							'Resume in MouseWitness',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }{ ' ' }
						<External />
					</a>
				) }
			</div>
		);
	}
	const free = remote && remote.plan === 'free';
	const limit = remote ? remote.replays_limit : 0;
	return (
		<div className="mw-pale">
			<div className="mw-pale__text">
				<h2>
					{ sprintf(
						/* translators: %s: a day, like 1 January */
						__(
							'Recording is paused until %s',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						),
						day( nextMonth() )
					) }
				</h2>
				<p>
					{ limit > 0 &&
						sprintf(
							/* translators: %s: replays in the plan, like 90 */
							__(
								'This month’s %s replays are used.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							),
							number( limit )
						) }{ ' ' }
					{ free
						? __(
								'Pro keeps recording with 1,000 replays a month.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							)
						: __(
								'A bigger plan keeps recording.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
				</p>
			</div>
			{ free && (
				<span className="mw-offer">
					{ __(
						'7 days free',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</span>
			) }
			<a
				className="mw-btn"
				href={ plan }
				target="_blank"
				rel="noopener noreferrer"
			>
				{ free
					? __(
							'Upgrade to Pro',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						)
					: __(
							'See the plans',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
				<span className="screen-reader-text">
					{ __(
						'(opens in a new tab)',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</span>
			</a>
		</div>
	);
}
