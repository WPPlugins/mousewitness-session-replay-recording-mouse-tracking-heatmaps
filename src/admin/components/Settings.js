/**
 * Settings as lines: label, value, Change. The field appears only after Change;
 * Save or Cancel puts the line back and focus on its Change button.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useRef, useState } from '@wordpress/element';
import { External } from '../icons';
import { consentLine } from '../messages';
import Confirm from './Confirm';

function Line( { id, label, value, editor, open, onOpen, onClose, action } ) {
	const button = useRef();
	const close = () => {
		onClose();
		window.requestAnimationFrame(
			() => button.current && button.current.focus()
		);
	};
	return (
		<div className="mw-ln">
			<span className="mw-ln__k" id={ `mw-ln-${ id }` }>
				{ label }
			</span>
			{ ! open && <span className="mw-ln__v">{ value }</span> }
			{ ! open &&
				( action || (
					<button
						ref={ button }
						type="button"
						className="mw-link mw-ln__a"
						aria-describedby={ `mw-ln-${ id }` }
						onClick={ onOpen }
					>
						{ __(
							'Change',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</button>
				) ) }
			{ open && <div className="mw-ln__edit">{ editor( close ) }</div> }
		</div>
	);
}

function Buttons( { busy, error, onCancel } ) {
	return (
		<>
			<p id="mw-edit-error" className="mw-error" role="alert">
				{ error }
			</p>
		<div className="mw-edit-buttons">
			<button type="submit" className="mw-out" disabled={ busy }>
				{ busy
					? __( 'Saving…', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
					: __( 'Save', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
			</button>
			<button type="button" className="mw-link" onClick={ onCancel }>
				{ __( 'Cancel', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
			</button>
		</div>
		</>
	);
}

/**
 * The cookie consent line's link: the banner's own screen when something is
 * missing there, else the setting in MouseWitness. That setting has no effect
 * once a banner decides, so then there is no link (an empty element: without
 * one, Line would show its Change button).
 *
 * @param {Object} consent `consent` of the status.
 * @param {string} url     The site in MouseWitness, or ''.
 */
function consentAction( consent, url ) {
	if ( consent.url ) {
		return (
			<a className="mw-ln__a" href={ consent.url }>
				{ __(
					'Set up',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				) }
			</a>
		);
	}
	if ( ! url || consent.relayed || consent.problem ) {
		return <span />;
	}
	return (
		<a
			className="mw-ln__a"
			href={ url }
			target="_blank"
			rel="noopener noreferrer"
		>
			{ __( 'Change', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }{ ' ' }
			<External size={ 13 } />
			<span className="screen-reader-text">
				{ __(
					'cookie consent in MouseWitness (opens in a new tab)',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				) }
			</span>
		</a>
	);
}

/**
 * @param {Object}   props              Props.
 * @param {Object}   props.status       The status.
 * @param {Object}   props.boot         Boot data.
 * @param {Function} props.onSave       (changes) => Promise<string>: '' when saved, else the error.
 * @param {Function} props.onDisconnect Disconnects: () => Promise.
 * @param {boolean}  props.busy         A call runs.
 */
export default function Settings( {
	status,
	boot,
	onSave,
	onDisconnect,
	busy,
} ) {
	const [ open, setOpen ] = useState( '' );
	const [ draft, setDraft ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ confirm, setConfirm ] = useState( false );
	const disconnectButton = useRef();
	const s = status.settings;
	const paths = s.exclude_paths;
	const site = status.site;
	const manual = status.mode === 'manual';

	const submit = ( close, changes ) => async ( event ) => {
		event.preventDefault();
		setError( '' );
		const problem = await onSave( changes );
		if ( problem ) {
			setError( problem ); // The editor stays open with what was typed.
		} else {
			close();
		}
	};

	const lines = [
		{
			id: 'logged-in',
			label: __(
				'Record logged-in users',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			value: s.record_logged_in
				? __(
						'On. Logged-in customers are recorded too; administrators, editors and shop managers never.',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					)
				: __(
						'Off. You, your editors and logged-in customers are not recorded.',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
			editor: ( close ) => {
				const on = draft === null ? s.record_logged_in : draft;
				return (
					<form
						onSubmit={ submit( close, { record_logged_in: on } ) }
					>
						<label className="mw-check" htmlFor="mw-logged-in">
							<input
								id="mw-logged-in"
								type="checkbox"
								checked={ on }
								onChange={ ( e ) =>
									setDraft( e.target.checked )
								}
							/>
							{ __(
								'Record visitors who are logged in (customers, members)',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</label>
						<Buttons
							busy={ busy }
							error={ error }
							onCancel={ close }
						/>
					</form>
				);
			},
		},
		{
			id: 'consent',
			label: __(
				'Cookie consent',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			value: consentLine( status.consent ),
			action: consentAction( status.consent, site.dashboard_url ),
		},
		{
			id: 'excluded',
			label: __(
				'Excluded pages',
				'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
			),
			value: paths.length
				? paths.join( ', ' )
				: __(
						'None. Every public page is recorded.',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
			editor: ( close ) => {
				const text = draft === null ? paths.join( '\n' ) : draft;
				return (
					<form
						onSubmit={ submit( close, {
							exclude_paths: text
								.split( /[\n,]/ )
								.map( ( p ) => p.trim() )
								.filter( Boolean ),
						} ) }
					>
						<label className="mw-field-label" htmlFor="mw-exclude">
							{ __(
								'One address per line, like /my-account/* (the * stands for anything after it). You can also paste a page’s full address.',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</label>
						<textarea
							id="mw-exclude"
							className="mw-input"
							rows="4"
							spellCheck="false"
							value={ text }
							aria-invalid={ !! error }
							aria-describedby={
								error ? 'mw-edit-error' : undefined
							}
							onChange={ ( e ) => setDraft( e.target.value ) }
						/>
						<Buttons
							busy={ busy }
							error={ error }
							onCancel={ close }
						/>
					</form>
				);
			},
		},
		{
			id: 'site',
			label: manual
				? __( 'Site key', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
				: __(
						'Site on MouseWitness',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					),
			value: manual
				? site.key
				: [ site.name, boot.host ].filter( Boolean ).join( ' · ' ),
			action: (
				<button
					ref={ disconnectButton }
					type="button"
					className="mw-link mw-ln__a"
					onClick={ () => setConfirm( true ) }
				>
					{ manual
						? __( 'Remove', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' )
						: __(
								'Disconnect',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
				</button>
			),
		},
	];

	return (
		<section className="mw-settings" aria-labelledby="mw-settings-title">
			<h2 id="mw-settings-title" className="mw-h2 mw-h2--line">
				{ __( 'Settings', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
			</h2>
			{ lines.map( ( l ) => (
				<Line
					key={ l.id }
					{ ...l }
					open={ open === l.id }
					onOpen={ () => {
						setDraft( null );
						setError( '' );
						setOpen( l.id );
					} }
					onClose={ () => setOpen( '' ) }
				/>
			) ) }
			{ confirm && (
				<Confirm
					title={
						manual
							? __(
									'Remove the site key?',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								)
							: __(
									'Disconnect from MouseWitness?',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								)
					}
					text={
						status.copy.moved
							? sprintf(
									/* translators: %s: this site's host name */
									__(
										'The recorder comes off the pages of %s at once. If this is a copy, your live site stays connected.',
										'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
									),
									boot.host
								)
							: sprintf(
									/* translators: %s: this site's host name */
									__(
										'The recorder comes off the pages of %s at once. Replays already recorded stay in MouseWitness.',
										'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
									),
									boot.host
								)
					}
					confirmLabel={
						manual
							? __(
									'Remove',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								)
							: __(
									'Disconnect',
									'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
								)
					}
					busy={ busy }
					onConfirm={ async () => {
						await onDisconnect();
						setConfirm( false );
					} }
					onCancel={ () => setConfirm( false ) }
					returnTo={ disconnectButton }
				/>
			) }
		</section>
	);
}
