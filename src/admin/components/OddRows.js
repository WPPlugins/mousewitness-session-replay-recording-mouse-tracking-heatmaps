/**
 * Odd sessions as whole clickable rows; each opens its replay on
 * mousewitness.com in a new tab. Used by the screen and the Dashboard widget.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { External } from '../icons';
import { when } from '../format';

/**
 * Red for what broke, amber for what only slowed the visitor down.
 * @param signals
 */
const tone = ( signals ) =>
	/rage|error|dead|fail/i.test( signals ) ? 'red' : 'amber';

/**
 * One row.
 *
 * @param {Object}  props         Props.
 * @param {Object}  props.session An odd session from the REST proxy.
 * @param {boolean} props.compact The widget's shorter row.
 */
export function OddRow( { session, compact } ) {
	const pages = Number.isInteger( session.pages )
		? sprintf(
				/* translators: %d: number of pages the visitor saw in the session */
				_n(
					'%d page',
					'%d pages',
					session.pages,
					'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
				),
				session.pages
			)
		: '';
	const meta = [ session.duration, pages, session.page_path ]
		.filter( Boolean )
		.join( ' · ' );
	const time = when( session.started_at );
	const content = (
		<>
			<span className="mw-orow__sig">
				<i
					className={ `mw-dot mw-dot--${ tone( session.signals ) }` }
				/>
				<span className="mw-trunc">{ session.signals }</span>
			</span>
			<span className="mw-orow__when">
				{ time }
				{ compact && session.replay_url && <External size={ 13 } /> }
			</span>
			{ ! compact && (
				<span className="mw-orow__meta">
					<span className="mw-orow__time">{ time } · </span>
					{ meta }
				</span>
			) }
			{ ! compact && session.replay_url && (
				<span className="mw-orow__go">
					{ __( 'Replay', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ) }{ ' ' }
					<External />
				</span>
			) }
			{ ( session.summary || compact ) && (
				<span className="mw-orow__sum">
					{ session.summary || meta }
				</span>
			) }
		</>
	);
	const className = `mw-orow${ compact ? ' mw-orow--compact' : '' }`;
	if ( ! session.replay_url ) {
		return <li className={ className }>{ content }</li>;
	}
	return (
		<li>
			<a
				className={ className }
				href={ session.replay_url }
				target="_blank"
				rel="noopener noreferrer"
			>
				{ content }
				<span className="screen-reader-text">
					{ __(
						'(opens the replay in a new tab)',
						'mousewitness-session-replay-recording-mouse-tracking-heatmaps'
					) }
				</span>
			</a>
		</li>
	);
}

/**
 * The list.
 *
 * @param {Object}  props          Props.
 * @param {Array}   props.sessions Odd sessions.
 * @param {boolean} props.compact  The widget's rows.
 */
export default function OddRows( { sessions, compact } ) {
	return (
		<ul className="mw-orows">
			{ sessions.map( ( s, i ) => (
				<OddRow
					key={ `${ s.started_at }-${ i }` }
					session={ s }
					compact={ compact }
				/>
			) ) }
		</ul>
	);
}
