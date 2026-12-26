/**
 * Next class days of a group, worked out in the browser in the academy's timezone. The server
 * cannot send them: the page cache would keep serving yesterday's list. It does validate them.
 */

const DAY_MS = 24 * 60 * 60 * 1000;
const FALLBACK_TIMEZONE = 'America/Mexico_City';
/** Looked-ahead days: enough for a month of holidays with a weekly class. */
const HORIZON_DAYS = 90;

function minutes( time ) {
	const [ hours, mins ] = String( time ).split( ':' ).map( Number );
	return ( hours || 0 ) * 60 + ( mins || 0 );
}

/**
 * Date and time of day at the academy, whatever the visitor's own timezone.
 *
 * @param {Date}   now      Current instant.
 * @param {string} timeZone Site timezone.
 * @return {{date: string, minutes: number}} Y-m-d and minutes since midnight.
 */
export function academyNow( now, timeZone ) {
	const format = ( zone ) =>
		new Intl.DateTimeFormat( 'en-CA', {
			timeZone: zone,
			year: 'numeric',
			month: '2-digit',
			day: '2-digit',
			hour: '2-digit',
			minute: '2-digit',
			hourCycle: 'h23',
		} ).formatToParts( now );

	let parts;
	try {
		parts = format( timeZone || FALLBACK_TIMEZONE );
	} catch ( _err ) {
		// WordPress can report an offset ("-06:00"), which older browsers do not accept.
		parts = format( FALLBACK_TIMEZONE );
	}
	const get = ( type ) => parts.find( ( p ) => p.type === type ).value;

	return {
		date: `${ get( 'year' ) }-${ get( 'month' ) }-${ get( 'day' ) }`,
		minutes: Number( get( 'hour' ) ) * 60 + Number( get( 'minute' ) ),
	};
}

/**
 * @param {Object}                                               options
 * @param {Array<{weekday: number, start: string, end: string}>} options.classes  Classes of the group.
 * @param {string[]}                                             options.closed   Y-m-d dates without class.
 * @param {string}                                               options.timezone Site timezone.
 * @param {Date}                                                 options.now      Current instant.
 * @param {number}                                               options.count    How many days to return.
 * @return {Array<{date: string, time: string}>} Next class days, soonest first.
 */
export function nextClassDays( {
	classes,
	closed = [],
	timezone,
	now = new Date(),
	count = 6,
} ) {
	const today = academyNow( now, timezone );
	const start = Date.parse( `${ today.date }T00:00:00Z` );
	const days = [];

	for ( let i = 0; i <= HORIZON_DAYS && days.length < count; i++ ) {
		const day = new Date( start + i * DAY_MS );
		const date = day.toISOString().slice( 0, 10 );
		const weekday = day.getUTCDay() || 7;
		const times = classes.filter(
			( c ) =>
				c.weekday === weekday &&
				( i > 0 || ! c.start || minutes( c.start ) > today.minutes )
		);
		if ( times.length && ! closed.includes( date ) ) {
			days.push( {
				date,
				time: times
					.map( ( c ) => c.start )
					.filter( Boolean )
					.join( ' · ' ),
			} );
		}
	}

	return days;
}

/**
 * "mar 29 dic", without the commas and dots each browser adds.
 *
 * @param {string} date Y-m-d.
 * @return {{weekday: string, day: string}} Short label parts.
 */
export function dayLabel( date ) {
	const value = new Date( `${ date }T12:00:00Z` );
	const part = ( options ) =>
		new Intl.DateTimeFormat( 'es-MX', { ...options, timeZone: 'UTC' } )
			.format( value )
			.replace( /[.,]/g, '' );

	return {
		weekday: part( { weekday: 'long' } ),
		day: `${ part( { day: 'numeric' } ) } ${ part( { month: 'short' } ) }`,
	};
}
