/**
 * The violet band at the top: the introduction with the Connect block when
 * not connected, one title row with the status when connected.
 */
import { __ } from '@wordpress/i18n';
import { External } from '../icons';

/**
 * Not connected: what it is, and the one next step.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.boot      Boot data (logo, mascot).
 * @param {Object}   props.status    The status.
 * @param {string}   props.problem   A sentence about what went wrong, or ''.
 * @param {boolean}  props.busy      Connect is under way.
 * @param {Function} props.onConnect Starts Connect.
 */
export function IntroBand( { boot, status, problem, busy, onConnect } ) {
	const possible = status.connect.possible;
	return (
		<section className="mw-band mw-band--intro">
			<div className="mw-in">
				<img
					className="mw-band__logo"
					src={ boot.logo }
					alt="MouseWitness"
				/>
				<h1 className="mw-band__title">
					{ __(
						'Session replays of the visits that went wrong',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</h1>
				<p className="mw-band__lead">
					<span>
						{ __(
							'See where visitors got stuck, without watching every session.',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</span>{ ' ' }
					<span className="mw-wide">
						{ __(
							'MouseWitness keeps only the odd visits and ranks what to fix first.',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</span>
				</p>
				<div className="mw-next">
					{ problem && (
						<p className="mw-next__problem" role="alert">
							{ problem }
						</p>
					) }
					{ possible ? (
						<div className="mw-next__row">
							<button
								type="button"
								className="mw-btn"
								onClick={ onConnect }
								disabled={ busy }
								aria-busy={ busy }
							>
								{ problem
									? __(
											'Connect again',
											'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
										)
									: __(
											'Connect to MouseWitness',
											'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
										) }
							</button>
							<span className="mw-offer">
								{ __(
									'Free forever for 1 site',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								) }
							</span>
						</div>
					) : (
						<p className="mw-next__problem">
							{ status.connect.message }
						</p>
					) }
					{ possible && (
						<p className="mw-next__hint">
							{ __(
								'You approve on mousewitness.com and pick your site. Nothing to paste.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</p>
					) }
				</div>
				<img className="mw-band__mascot" src={ boot.mascot } alt="" />
			</div>
		</section>
	);
}

/**
 * Connected: the name, the status beside it, the way into MouseWitness.
 *
 * @param {Object} props      Props.
 * @param {Object} props.boot Boot data.
 * @param {Object} props.line `{tone, text}` from bandStatus().
 * @param {string} props.url  The site in MouseWitness, or ''.
 */
export function StatusBand( { boot, line, url } ) {
	return (
		<section className="mw-band mw-band--status">
			<div className="mw-in mw-band__row">
				<h1 className="mw-band__name">MouseWitness</h1>
				<p className="mw-band__status">
					<i className={ `mw-dot mw-dot--${ line.tone }` } />
					{ line.text }
				</p>
				{ url && (
					<a
						className="mw-btn mw-band__open"
						href={ url }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __(
							'Open MouseWitness',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
						<External size={ 15 } />
						<span className="screen-reader-text">
							{ __(
								'(opens in a new tab)',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</span>
					</a>
				) }
				<img className="mw-band__mascot" src={ boot.mascot } alt="" />
			</div>
		</section>
	);
}
