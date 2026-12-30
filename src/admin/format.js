/**
 * Dates and counts in the reader's own language (wp-admin's <html lang>).
 */
import { __, sprintf } from '@wordpress/i18n';

const lang = () => document.documentElement.lang || undefined;
const DAY = 24 * 60 * 60 * 1000;

const startOfDay = ( date ) =>
	new Date( date.getFullYear(), date.getMonth(), date.getDate() ).getTime();

/**
 * "Today 14:08", "Yesterday 21:40" or "17 Dec, 09:12".
 *
 * @param {string} iso An ISO date.
 * @return {string} The time in words, or ''.
 */
export function when( iso ) {
	const date = new Date( iso );
	if ( ! iso || Number.isNaN( date.getTime() ) ) {
		return '';
	}
	const time = new Intl.DateTimeFormat( lang(), {
		hour: 'numeric',
		minute: '2-digit',
	} ).format( date );
	const days = Math.round(
		( startOfDay( new Date() ) - startOfDay( date ) ) / DAY
	);
	if ( days === 0 ) {
		return sprintf(
			/* translators: %s: a time of day, like 14:08 */
			__( 'Today %s', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			time
		);
	}
	if ( days === 1 ) {
		return sprintf(
			/* translators: %s: a time of day, like 21:40 */
			__( 'Yesterday %s', 'mousewitness-session-replay-recording-mouse-tracking-heatmaps' ),
			time
		);
	}
	return new Intl.DateTimeFormat( lang(), {
		day: 'numeric',
		month: 'short',
		hour: 'numeric',
		minute: '2-digit',
	} ).format( date );
}

/**
 * "14 December".
 *
 * @param {string|Date} value A date.
 * @return {string} The day, or ''.
 */
export function day( value ) {
	const date = value instanceof Date ? value : new Date( value );
	if ( ! value || Number.isNaN( date.getTime() ) ) {
		return '';
	}
	return new Intl.DateTimeFormat( lang(), {
		day: 'numeric',
		month: 'long',
	} ).format( date );
}

/** The first day of next month, when a monthly limit starts again. */
export const nextMonth = () => {
	const now = new Date();
	return new Date( now.getFullYear(), now.getMonth() + 1, 1 );
};

export const number = ( n ) => new Intl.NumberFormat( lang() ).format( n );

/**
 * Odd sessions of the last seven days: the server's count (status
 * `odd_this_week`), else counted among the newest ones fetched (an older
 * server); when every fetched one is that recent there may be more: "20+".
 *
 * @param {Object|null} remote   The MouseWitness status, or null.
 * @param {Array|null}  sessions The newest odd sessions, or null.
 * @param {number}      fetched  How many were asked for.
 * @return {{n: number, label: string}|null} The count and its figure.
 */
export function weekCount( remote, sessions, fetched ) {
	if ( remote && Number.isInteger( remote.odd_this_week ) ) {
		return {
			n: remote.odd_this_week,
			label: number( remote.odd_this_week ),
		};
	}
	if ( ! sessions ) {
		return null;
	}
	const since = Date.now() - 7 * DAY;
	const n = sessions.filter(
		( s ) => new Date( s.started_at ).getTime() >= since
	).length;
	return n >= fetched
		? { n: fetched, label: `${ number( fetched ) }+` }
		: { n, label: number( n ) };
}
