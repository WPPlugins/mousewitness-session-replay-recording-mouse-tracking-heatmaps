/**
 * The MouseWitness screen (variant A, "Brand band"): not connected, waiting
 * for the first replay, live, paused, ended. Draws from the status PHP hands
 * over at load, then refreshes it and the odd sessions through the REST API.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useState } from '@wordpress/element';
import * as api from './api';
import { External } from './icons';
import { weekCount } from './format';
import {
	bandStatus,
	endedMessage,
	renewal,
	returnMessage,
	selfCheckLine,
} from './messages';
import { IntroBand, StatusBand } from './components/Band';
import Checklist from './components/Checklist';
import HowItWorks from './components/HowItWorks';
import ManualKey from './components/ManualKey';
import Numbers from './components/Numbers';
import OddRows from './components/OddRows';
import Settings from './components/Settings';
import { ConflictNotice, PausedBlock, RenewNotice } from './components/Notices';

const FETCH = 20;
const SHOWN = 5;

const failed = () =>
	__(
		'That did not work. Reload the page and try again.',
		'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
	);
const unreachable = () =>
	__(
		'MouseWitness could not be reached. Try again later.',
		'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
	);

export default function App( { boot } ) {
	const [ status, setStatus ] = useState( boot.status );
	const [ sessions, setSessions ] = useState( null );
	const [ listError, setListError ] = useState( '' );
	const [ asked, setAsked ] = useState( false );
	const [ busy, setBusy ] = useState( '' );
	const [ message, setMessage ] = useState( () =>
		returnMessage( boot.notice )
	);

	const connected = status.mode === 'connected' && status.connected;
	const ended = endedMessage( status );
	// The recorder may still be on the pages: the settings and Disconnect stay in reach.
	const renew = renewal( status );
	const showIntro =
		! status.mode ||
		( status.mode === 'connected' && ! status.connected && ! renew );

	const run = useCallback( async ( key, call, fallback ) => {
		setBusy( key );
		try {
			return await call();
		} catch ( error ) {
			setMessage( {
				ok: false,
				text: api.errorMessage( error, fallback || failed() ),
			} );
			return null;
		} finally {
			setBusy( '' );
		}
	}, [] );

	const loadSessions = useCallback( async () => {
		try {
			const answer = await api.getOddSessions( FETCH );
			setSessions( answer.sessions || [] );
		} catch ( error ) {
			setListError( api.errorMessage( error, unreachable() ) );
			// The list also fails when the connection ended: the status then says so.
			api.getStatus().then( setStatus, () => {} );
		}
	}, [] );

	useEffect( () => {
		// The notice code came with the return address: show it once, not on every reload.
		const url = new URL( window.location.href );
		if ( url.searchParams.has( 'mousewitness_notice' ) ) {
			url.searchParams.delete( 'mousewitness_notice' );
			window.history.replaceState( null, '', url.toString() );
		}
		if ( boot.status.mode === 'connected' && boot.status.connected ) {
			api.getStatus()
				.then( setStatus, () => {} )
				.then( () => setAsked( true ) );
			loadSessions();
		}
	}, [ boot, loadSessions ] );

	const connect = async () => {
		const answer = await run(
			'connect',
			api.startConnect,
			__(
				'Connect could not start. Try again, or paste the code instead.',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			)
		);
		if ( answer && answer.url ) {
			window.location.assign( answer.url );
		}
	};
	const check = async () => {
		const answer = await run( 'check', api.selfCheck );
		if ( answer ) {
			setStatus( answer );
		}
	};
	const save = async ( changes ) => {
		setBusy( 'save' );
		setMessage( null );
		try {
			setStatus( await api.saveSettings( changes ) );
			setMessage( {
				ok: true,
				text: __( 'Saved.', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			} );
			return '';
		} catch ( error ) {
			return api.errorMessage( error, failed() );
		} finally {
			setBusy( '' );
		}
	};
	const manual = async ( key ) => {
		setBusy( 'manual' );
		try {
			setStatus( await api.saveManual( key ) );
			setSessions( null );
			setMessage( returnMessage( 'manual_saved' ) );
			return '';
		} catch ( error ) {
			return api.errorMessage(
				error,
				__(
					'This code could not be used. Copy it again from your site’s install page.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
		} finally {
			setBusy( '' );
		}
	};
	const disconnect = async () => {
		const answer = await run( 'disconnect', api.disconnect );
		if ( answer ) {
			setStatus( answer );
			setSessions( null );
			setMessage( returnMessage( 'disconnected' ) );
			window.requestAnimationFrame( () => {
				const next = document.querySelector(
					'#mousewitness-app .mw-band .mw-btn'
				);
				if ( next ) {
					next.focus();
				}
			} );
		}
	};

	const live = (
		<div className="mw-live" aria-live="polite">
			{ message && message.ok && <p>{ message.text }</p> }
		</div>
	);

	if ( showIntro ) {
		const problem = ( message && ! message.ok && message.text ) || ended;
		return (
			<div className="mw-screen">
				<IntroBand
					boot={ boot }
					status={ status }
					problem={ problem }
					busy={ busy === 'connect' }
					onConnect={ connect }
				/>
				<div className="mw-in mw-body">
					{ live }
					<HowItWorks sources={ status.consent.sources } />
					<ManualKey
						lead={ __(
							'Can’t connect from this site?',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
						onSave={ manual }
						busy={ busy === 'manual' }
						start={ ! status.connect.possible }
					/>
				</div>
			</div>
		);
	}

	const remote = status.remote;
	// An ordinary visit already sends page figures (first_data_at); a replay needs an odd one.
	const listed = !! ( sessions && sessions.length );
	const hasReplay =
		listed ||
		!! (
			remote &&
			( remote.odd_this_week > 0 || remote.replays_used > 0 )
		);
	const seen = hasReplay || !! ( remote && remote.first_data_at );
	const loading =
		connected &&
		! hasReplay &&
		( ( sessions === null && ! listError ) || ( ! remote && ! asked ) );
	// MouseWitness did not answer, so nothing is known about the visits: neither waiting nor quiet.
	const unknown = connected && ! loading && ! remote && ! listed;
	const problem = listError || ( unknown ? unreachable() : '' );
	const rec = ( remote && remote.recording ) || status.recording;
	const self = selfCheckLine(
		status.self_check,
		status.consent.relayed ? status.consent.sources : []
	);
	const { consent } = status;
	// Nothing can be recorded, whatever happens on the site.
	const noConsent =
		! seen && [ 'rcb_service', 'no_banner' ].includes( consent.problem );
	const steps = [
		{
			title: __( 'Connected', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			done: true,
			text: connected
				? sprintf(
						/* translators: 1: the site's name in MouseWitness, 2: mousewitness.com */
						__(
							'%1$s on %2$s',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						),
						status.site.name || boot.host,
						boot.service
					)
				: __(
						'With your site key',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
		},
		{
			title: __(
				'Recorder on your pages',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			done: self.done,
			text: self.text,
			check: ! self.done,
		},
	];
	if ( noConsent || ( connected && ! seen && consent.problem ) ) {
		steps.push( {
			title: __(
				'Cookie consent',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			done: false,
			text: consent.message,
			link: {
				href: consent.url,
				text: __(
					'Open Real Cookie Banner',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
			},
		} );
	} else if (
		connected &&
		! seen &&
		! consent.sources.length &&
		consent.attribute === null
	) {
		// Consent Mode may come from Google Tag Manager, which cannot be seen from here: a condition, not a finding.
		steps.push( {
			title: __(
				'Cookie consent',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			done: false,
			text: __(
				'Recording waits for Google Consent Mode. If your site does not use it, nothing is recorded: choose another cookie consent setting for this site in MouseWitness.',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			link: {
				href: status.site.dashboard_url,
				text: __(
					'Open MouseWitness',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
				external: true,
			},
		} );
	}
	let waitingText = __(
		'Waiting for the first odd visit. It shows up here about half an hour after the visitor leaves.',
		'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
	);
	if ( hasReplay ) {
		waitingText = __(
			'Odd sessions are arriving',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	} else if ( seen ) {
		waitingText = __(
			'Visits are arriving. No odd one to show yet.',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	}
	if ( connected ) {
		steps.push( {
			title: hasReplay
				? __(
						'First replay arrived',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					)
				: __( 'First replay', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			done: hasReplay,
			text: waitingText,
		} );
	}
	let visits = 'waiting';
	if ( seen || loading || ! connected ) {
		visits = 'seen';
	} else if ( unknown ) {
		visits = 'unknown';
	}
	const allDone = steps.every( ( s ) => s.done );
	// Without an answer the third step is unknown, and with a connection to renew the set-up is not the next step.
	const checklist = ! loading && ! unknown && ! renew && (
		<Checklist
			key={ allDone ? 'done' : 'open' }
			steps={ steps }
			summary={
				connected
					? __(
							'Connected, on your pages, replays arriving',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						)
					: __(
							'Site key saved, on your pages',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						)
			}
			onCheck={ check }
			busy={ busy === 'check' }
		/>
	);
	const errorLine = message && ! message.ok && (
		<p className="mw-error" role="alert">
			{ message.text }
		</p>
	);

	let emptyText;
	if ( ! connected ) {
		emptyText = __(
			'Odd sessions show up here once you have connected again.',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	} else if ( problem ) {
		emptyText = problem;
	} else if ( sessions === null ) {
		emptyText = __(
			'Loading…',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	} else if ( renew ) {
		emptyText = __(
			'No odd sessions in the last days.',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	} else {
		emptyText = __(
			'No odd sessions in the last days. A quiet week is a good sign.',
			'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
		);
	}

	let main;
	if ( loading ) {
		main = (
			<p className="mw-hint mw-quiet">
				{ __( 'Loading…', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
			</p>
		);
	} else if ( ! connected && ! renew ) {
		main = (
			<div className="mw-pale">
				<div className="mw-pale__text">
					<h2>
						{ __(
							'See the odd sessions here',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</h2>
					<p>
						{ __(
							'Connect to MouseWitness to list the latest odd visits and your plan on this screen.',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</p>
				</div>
				<button
					type="button"
					className="mw-btn"
					onClick={ connect }
					disabled={ busy === 'connect' }
				>
					{ __(
						'Connect to MouseWitness',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</button>
			</div>
		);
	} else if ( ! seen && ! problem && ! renew ) {
		main = ! noConsent && (
			<p className="mw-hint mw-quiet">
				{ __(
					'Only visits where something went wrong arrive, so a quiet day is a good sign.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				) }{ ' ' }
				{ sprintf(
					/* translators: %s: this site's address, like https://example-shop.com/ */
					__(
						'To test it, open %s in a private window, where you are not logged in, accept the cookies if asked, and click several times quickly on something that does nothing.',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
					boot.home
				) }
			</p>
		);
	} else {
		main = (
			<section aria-labelledby="mw-odd-title">
				<div className="mw-head">
					<h2 id="mw-odd-title" className="mw-h2">
						{ __(
							'Latest odd sessions',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</h2>
					{ connected && status.site.dashboard_url && (
						<a
							className="mw-head__link"
							href={ status.site.dashboard_url }
							target="_blank"
							rel="noopener noreferrer"
						>
							<span className="mw-wide">
								{ __(
									'All in MouseWitness',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								) }
							</span>
							<span className="mw-narrow">
								{ __(
									'All',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								) }
							</span>
							<External />
							<span className="screen-reader-text">
								{ __(
									'(opens in a new tab)',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								) }
							</span>
						</a>
					) }
				</div>
				{ listed ? (
					<OddRows sessions={ sessions.slice( 0, SHOWN ) } />
				) : (
					<p className="mw-hint mw-quiet">{ emptyText }</p>
				) }
			</section>
		);
	}

	return (
		<div className="mw-screen">
			<StatusBand
				boot={ boot }
				line={ bandStatus(
					status,
					visits,
					boot.host
				) }
				url={ status.site.dashboard_url }
			/>
			<div className="mw-in mw-body">
				{ live }
				{ errorLine }
				{ renew && (
					<RenewNotice
						notice={ renew }
						possible={ status.connect.possible }
						onConnect={ connect }
						busy={ busy === 'connect' }
					/>
				) }
				<ConflictNotice
					conflicts={ status.conflicts }
					onCheck={ check }
					busy={ busy === 'check' }
				/>
				{ rec.state === 'paused' && ! renew && (
					<PausedBlock
						remote={ remote }
						rec={ rec }
						plan={ boot.plan }
						url={ status.site.dashboard_url }
					/>
				) }
				{ allDone && checklist }
				<div className="mw-grid">
					<div className="mw-main">
						{ ! allDone && checklist }
						{ main }
					</div>
					<div className="mw-side">
						{ connected && (
							<Numbers
								figure={
									seen
										? weekCount( remote, sessions, FETCH )
										: null
								}
								remote={ remote }
								plan={ boot.plan }
							/>
						) }
						<Settings
							status={ status }
							boot={ boot }
							onSave={ save }
							onDisconnect={ disconnect }
							busy={ busy === 'save' || busy === 'disconnect' }
						/>
						<ManualKey
							lead={ __(
								'Can’t use Connect?',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
							onSave={ manual }
							busy={ busy === 'manual' }
							start={ !! renew && ! status.connect.possible }
						/>
					</div>
				</div>
			</div>
		</div>
	);
}
