/**
 * Times on the site's clock, as the calendar writes them:
 * `2026-12-22T14:30`. Counted as if in UTC throughout, so that the clocks
 * going forward, here or where the browser is, never moves one.
 */

const DAY = 86400000;

/**
 * A day on the clock, as a number to count with.
 *
 * @param {string} day `2026-12-22`.
 * @return {number} Milliseconds.
 */
const midnight = ( day ) => Date.parse( day + 'T00:00:00Z' );

/**
 * How many days on one day is from another.
 *
 * @param {string} from `2026-12-22`.
 * @param {string} to   `2026-12-24`.
 * @return {number} 2.
 */
export const daysBetween = ( from, to ) =>
	Math.round( ( midnight( to ) - midnight( from ) ) / DAY );

/**
 * A time so many days and hours on.
 *
 * @param {string} start `2026-12-22T14:30`.
 * @param {number} days  Days on; fewer than nought for back.
 * @param {number} hours Hours on, such as 1.25.
 * @return {string} `2026-12-23T15:45`.
 */
export const later = ( start, days, hours ) =>
	new Date(
		Date.parse( start + ':00Z' ) +
			days * DAY +
			Math.round( hours * 60 ) * 60000
	)
		.toISOString()
		.slice( 0, 16 );

/**
 * An hour to the nearest quarter, within the day.
 *
 * @param {number} hour 14.4.
 * @return {number} 14.5.
 */
export const quarter = ( hour ) =>
	Math.min( 23.75, Math.max( 0, Math.round( hour * 4 ) / 4 ) );

/**
 * A time in words: "Tuesday 22 December", with "at 14:30" when it is said.
 *
 * @param {string}  start  `2026-12-22T14:30`.
 * @param {string}  lang   The page's language.
 * @param {boolean} hour12 Whether the site says half past two or 14:30.
 * @param {boolean} timed  Whether to say the time.
 * @return {string} The words.
 */
export function say( start, lang, hour12, timed ) {
	const parts = { weekday: 'long', day: 'numeric', month: 'long' };

	return new Intl.DateTimeFormat( lang || undefined, {
		...parts,
		...( timed ? { hour: 'numeric', minute: '2-digit', hour12 } : {} ),
		timeZone: 'UTC',
	} ).format( new Date( start + ':00Z' ) );
}

/**
 * The time alone: "14:30".
 *
 * @param {string}  start  `2026-12-22T14:30`.
 * @param {string}  lang   The page's language.
 * @param {boolean} hour12 Whether the site says half past two or 14:30.
 * @return {string} The words.
 */
export const clock = ( start, lang, hour12 ) =>
	new Intl.DateTimeFormat( lang || undefined, {
		hour: 'numeric',
		minute: '2-digit',
		hour12,
		timeZone: 'UTC',
	} ).format( new Date( start + ':00Z' ) );
