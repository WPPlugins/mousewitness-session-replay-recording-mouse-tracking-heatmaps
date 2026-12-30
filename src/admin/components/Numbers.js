/**
 * The one figure and the plan meter.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { number } from '../format';
import { planName } from '../messages';

/**
 * @param {Object}      props        Props.
 * @param {Object|null} props.figure Odd sessions this week (weekCount()), or null.
 * @param {Object}      props.remote MouseWitness's status of the site, or null.
 * @param {string}      props.plan   The plan page on mousewitness.com.
 */
export default function Numbers( { figure, remote, plan } ) {
	const limit = remote ? remote.replays_limit : 0;
	const used = remote
		? Math.min( remote.replays_used, limit || remote.replays_used )
		: 0;
	const full = limit > 0 && used >= limit;
	return (
		<div className="mw-numbers">
			{ figure && (
				<div className="mw-figure">
					<div className="mw-figure__n">{ figure.label }</div>
					<p>
						{ _n(
							'odd session this week',
							'odd sessions this week',
							figure.n,
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</p>
				</div>
			) }
			{ limit > 0 && (
				<div className="mw-meter-row">
					<div className="mw-meter-row__top">
						<span id="mw-meter-label">
							{ __(
								'Replays this month',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</span>
						<span className={ full ? 'mw-red' : '' }>
							{ sprintf(
								/* translators: 1: replays used this month, 2: replays in the plan */
								__(
									'%1$s of %2$s',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								),
								number( used ),
								number( limit )
							) }
						</span>
					</div>
					<div
						className={ `mw-meter${ full ? ' is-full' : '' }` }
						role="meter"
						aria-labelledby="mw-meter-label"
						aria-valuemin={ 0 }
						aria-valuemax={ limit }
						aria-valuenow={ used }
					>
						<i
							style={ {
								width: `${ Math.round( ( used / limit ) * 100 ) }%`,
							} }
						/>
					</div>
					<p className="mw-hint">
						{ sprintf(
							/* translators: %s: plan name, like Free */
							__(
								'%s plan',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							),
							planName( remote.plan )
						) }
						{ remote.plan === 'free' && (
							<>
								{ ' · ' }
								<a
									href={ plan }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ __(
										'Upgrade',
										'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
									) }
									<span className="screen-reader-text">
										{ __(
											'(opens in a new tab)',
											'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
										) }
									</span>
								</a>
							</>
						) }
					</p>
				</div>
			) }
		</div>
	);
}
