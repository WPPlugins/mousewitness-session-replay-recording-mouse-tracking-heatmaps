/**
 * The MouseWitness widget on the WordPress Dashboard (includes/Admin/Widget.php):
 * the three latest odd sessions, each opening its replay in a new tab.
 */
import { createRoot, useEffect, useState } from '@wordpress/element';
import { __, _n } from '@wordpress/i18n';
import * as api from './admin/api';
import { External } from './admin/icons';
import { weekCount } from './admin/format';
import { bandStatus } from './admin/messages';
import OddRows from './admin/components/OddRows';
import './widget/widget.scss';

const FETCH = 20;

function Widget( { boot } ) {
	const [ sessions, setSessions ] = useState( null );
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const connected = boot.mode === 'connected';

	useEffect( () => {
		if ( connected ) {
			api.getStatus().then( setStatus, () => {} );
			api.getOddSessions( FETCH ).then(
				( answer ) => setSessions( answer.sessions || [] ),
				( e ) => {
					setSessions( [] );
					setError(
						api.errorMessage(
							e,
							__(
								'MouseWitness could not be reached. Try again later.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							)
						)
					);
				}
			);
		}
	}, [ connected ] );

	if ( ! connected ) {
		return (
			<div className="mw-w mw-w--short">
				<p>
					{ boot.mode === 'manual'
						? __(
								'MouseWitness records with your site key. Connect it to see the odd sessions here.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							)
						: __(
								'Connect MouseWitness to see the visits that went wrong here.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
				</p>
				<a className="mw-w__go" href={ boot.screen }>
					{ __( 'Connect', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
				</a>
			</div>
		);
	}

	const week = weekCount(
		status && status.remote,
		error ? null : sessions,
		FETCH
	);
	// The band of the screen. Until the status is there: what the last refresh stored.
	const line = bandStatus(
		status || {
			mode: boot.mode,
			recording: boot.recording,
			copy: {},
		},
		'seen',
		boot.host
	);

	return (
		<div className="mw-w">
			{ ( line.tone === 'red' ||
				( sessions && sessions.length > 0 ) ) && (
				<div className="mw-w__band">
					<div className="mw-w__fig">
						<b>{ week ? week.label : '…' }</b>
						<span>
							{ _n(
								'odd session this week',
								'odd sessions this week',
								week ? week.n : 2,
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</span>
					</div>
					<div className="mw-w__status">
						<i className={ `mw-dot mw-dot--${ line.tone }` } />
						{ line.text }
					</div>
					<img className="mw-w__mascot" src={ boot.mascot } alt="" />
				</div>
			) }
			<div className="mw-w__rows" aria-live="polite">
				{ sessions === null && (
					<p className="mw-w__empty">
						{ __(
							'Loading…',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</p>
				) }
				{ error && <p className="mw-w__empty">{ error }</p> }
				{ sessions && ! error && sessions.length === 0 && (
					<p className="mw-w__empty">
						{ __(
							'No odd sessions yet. They show up here about half an hour after a visit.',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</p>
				) }
				{ sessions && sessions.length > 0 && (
					<OddRows sessions={ sessions.slice( 0, 3 ) } compact />
				) }
			</div>
			<div className="mw-w__foot">
				{ boot.site.dashboard_url ? (
					<a
						href={ boot.site.dashboard_url }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __(
							'All in MouseWitness',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }{ ' ' }
						<External />
						<span className="screen-reader-text">
							{ __(
								'(opens in a new tab)',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</span>
					</a>
				) : (
					<span />
				) }
				<a className="mw-w__screen" href={ boot.screen }>
					{ __(
						'Plugin screen',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</a>
			</div>
		</div>
	);
}

const mount = document.getElementById( 'mousewitness-widget' );
if ( mount && window.mousewitnessWidget ) {
	createRoot( mount ).render( <Widget boot={ window.mousewitnessWidget } /> );
}
