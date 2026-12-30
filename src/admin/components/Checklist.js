/**
 * Getting started: connected, recorder on the pages, first replay. Open while
 * something is left; when all three are done it folds to one line.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Done, External, Pending } from '../icons';

/**
 * @param {Object}   props         Props.
 * @param {Array}    props.steps   `{title, text, done, check, link}` each; link: `{href, text, external}`.
 * @param {Function} props.onCheck Runs the self-check again.
 * @param {boolean}  props.busy    The self-check runs.
 * @param {string}   props.summary The folded line in one phrase, for phones.
 */
export default function Checklist( { steps, onCheck, busy, summary } ) {
	const done = steps.filter( ( s ) => s.done ).length;
	const [ open, setOpen ] = useState( done < steps.length );

	if ( ! open ) {
		return (
			<div className="mw-fold">
				<ul className="mw-fold__steps">
					{ steps.map( ( s ) => (
						<li key={ s.title }>
							<Done size={ 18 } />
							{ s.title }
						</li>
					) ) }
				</ul>
				<span className="mw-fold__sum">
					<Done size={ 18 } />
					{ summary }
				</span>
				<span className="mw-fold__more">
					{ sprintf(
						/* translators: %d: number of finished set-up steps */
						__( '%d done', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
						done
					) }
					{ ' · ' }
					<button
						type="button"
						className="mw-link"
						aria-expanded="false"
						onClick={ () => setOpen( true ) }
					>
						{ __( 'Show', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
					</button>
				</span>
			</div>
		);
	}

	return (
		<section className="mw-checklist" aria-labelledby="mw-checklist-title">
			<div className="mw-head">
				<h2 id="mw-checklist-title">
					{ sprintf(
						/* translators: 1: finished steps, 2: all steps */
						__(
							'Getting started · %1$d of %2$d',
							'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
						),
						done,
						steps.length
					) }
				</h2>
				{ done === steps.length && (
					<button
						type="button"
						className="mw-link"
						aria-expanded="true"
						onClick={ () => setOpen( false ) }
					>
						{ __( 'Hide', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }
					</button>
				) }
			</div>
			<ol className="mw-steps">
				{ steps.map( ( s ) => (
					<li
						key={ s.title }
						className={ s.done ? 'is-done' : 'is-pending' }
					>
						{ s.done ? (
							<Done size={ 22 } />
						) : (
							<Pending size={ 22 } />
						) }
						<div>
							<div className="mw-steps__title">
								{ s.title }
								<span className="screen-reader-text">
									{ s.done
										? __(
												'(done)',
												'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
											)
										: __(
												'(not yet)',
												'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
											) }
								</span>
							</div>
							<div className="mw-steps__text">{ s.text }</div>
							{ s.link && s.link.href && (
								<a
									href={ s.link.href }
									{ ...( s.link.external && {
										target: '_blank',
										rel: 'noopener noreferrer',
									} ) }
								>
									{ s.link.text }
									{ s.link.external && (
										<>
											{ ' ' }
											<External size={ 13 } />
											<span className="screen-reader-text">
												{ __(
													'(opens in a new tab)',
													'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
												) }
											</span>
										</>
									) }
								</a>
							) }
							{ s.check && (
								<button
									type="button"
									className="mw-link"
									onClick={ onCheck }
									disabled={ busy }
								>
									{ busy
										? __(
												'Checking…',
												'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
											)
										: __(
												'Check again',
												'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
											) }
								</button>
							) }
						</div>
					</li>
				) ) }
			</ol>
		</section>
	);
}
