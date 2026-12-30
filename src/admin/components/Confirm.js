/**
 * A confirmation as a native modal <dialog>: focus goes in, Escape cancels,
 * and focus returns to the button that opened it.
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useRef } from '@wordpress/element';

export default function Confirm( {
	title,
	text,
	confirmLabel,
	busy,
	onConfirm,
	onCancel,
	returnTo,
} ) {
	const dialog = useRef();
	useEffect( () => {
		const node = dialog.current;
		const opener = returnTo && returnTo.current;
		if ( node && ! node.open && node.showModal ) {
			node.showModal();
		}
		return () => {
			if ( opener && opener.isConnected ) {
				opener.focus();
			}
		};
	}, [ returnTo ] );
	return (
		<dialog
			ref={ dialog }
			className="mw-dialog mousewitness-root"
			aria-labelledby="mw-dialog-title"
			aria-describedby="mw-dialog-text"
			onCancel={ ( e ) => {
				e.preventDefault();
				onCancel();
			} }
		>
			<h2 id="mw-dialog-title">{ title }</h2>
			<p id="mw-dialog-text">{ text }</p>
			<div className="mw-dialog__buttons">
				<button type="button" className="mw-link" onClick={ onCancel }>
					{ __( 'Cancel', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
				</button>
				<button
					type="button"
					className="mw-btn"
					onClick={ onConfirm }
					disabled={ busy }
				>
					{ confirmLabel }
				</button>
			</div>
		</dialog>
	);
}
