/**
 * "Paste the code instead": the site key or the snippet from MouseWitness's
 * install page, for sites where Connect cannot work.
 */
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';

/**
 * @param {Object}   props        Props.
 * @param {Function} props.onSave (key) => Promise<string> — '' when saved, else the error.
 * @param {boolean}  props.busy   A call runs.
 * @param {boolean}  props.start  Open from the start (Connect cannot work here).
 * @param {string}   props.lead   The words before the link.
 */
export default function ManualKey( { onSave, busy, start, lead } ) {
	const [ open, setOpen ] = useState( !! start );
	const [ value, setValue ] = useState( '' );
	const [ error, setError ] = useState( '' );

	const submit = async ( event ) => {
		event.preventDefault();
		if ( ! value.trim() ) {
			setError(
				__(
					'Paste the site key or the snippet first.',
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				)
			);
			return;
		}
		setError( await onSave( value.trim() ) );
	};

	return (
		<div className="mw-manual">
			<p className="mw-hint">
				{ lead }{ ' ' }
				<button
					type="button"
					className="mw-link"
					aria-expanded={ open }
					aria-controls="mw-manual-form"
					onClick={ () => setOpen( ! open ) }
				>
					{ __(
						'Paste the code instead',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</button>
			</p>
			{ open && (
				<form
					id="mw-manual-form"
					className="mw-manual__form"
					onSubmit={ submit }
					noValidate
				>
					<label className="mw-field-label" htmlFor="mw-key">
						{ __(
							'Site key or snippet, from your site’s install page on mousewitness.com',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						) }
					</label>
					<div className="mw-manual__row">
						<input
							id="mw-key"
							className="mw-input mw-input--code"
							type="text"
							autoComplete="off"
							spellCheck="false"
							placeholder="mw_…"
							value={ value }
							aria-invalid={ !! error }
							aria-describedby={
								error ? 'mw-key-error' : undefined
							}
							onChange={ ( e ) => {
								setValue( e.target.value );
								setError( '' );
							} }
						/>
						<button
							type="submit"
							className="mw-out"
							disabled={ busy }
						>
							{ __(
								'Use this code',
								'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
							) }
						</button>
					</div>
					<p id="mw-key-error" className="mw-error" role="alert">
						{ error }
					</p>
				</form>
			) }
		</div>
	);
}
