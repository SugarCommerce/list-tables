/**
 * Dragging an entry of a calendar: where it would go, that it asks, and
 * that a click is still a click.
 *
 * jsdom lays nothing out, so each day is given its box: a hundred wide,
 * its hours from fifty down, sixty tall each.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';

import { bindMoves } from '../../assets/js/calendar-move/drag';
import {
	daysBetween,
	later,
	quarter,
	say,
} from '../../assets/js/calendar-move/when';
import { flush } from './support/table';

const SETTINGS = {
	path: 't/v1/visits/move/',
	arg: '_notice',
	hour12: false,
	words: {
		title: 'Move %s?',
		to: 'To %s.',
		note: 'They are emailed.',
		accept: 'Move',
		cancel: 'Cancel',
		failed: 'It was not moved',
		ok: 'OK',
	},
};

/**
 * A box, as an element says its own.
 *
 * @param {number} left   Across.
 * @param {number} top    Down.
 * @param {number} width  How wide.
 * @param {number} height How tall.
 * @return {Function} What to measure it with.
 */
const box = ( left, top, width, height ) => () => ( {
	left,
	top,
	width,
	height,
	right: left + width,
	bottom: top + height,
} );

let deps;
let opened;

/**
 * Three days of a week from eight o'clock, with one visit at ten on the 22nd.
 *
 * @param {string} kind  `is-week` or `is-month`.
 * @param {string} extra The entry's own classes.
 * @return {Element} The visit.
 */
function draw( kind = 'is-week', extra = '' ) {
	document.body.innerHTML = `<div id="screen"><div class="sugarcommerce-calendar ${ kind }" data-first="8">
		<div class="sugarcommerce-calendar__hours" style="padding-top:50px"><span></span></div>
		<section data-day="2026-12-21"></section>
		<section data-day="2026-12-22"><ol><li class="sugarcommerce-calendar__item ${ extra }" style="--at:2;" data-moves="7" data-from="2026-12-22T10:00"><span class="sugarcommerce-calendar__title"><a href="#visit-7">Ana $&amp; Co</a></span></li></ol></section>
		<section data-day="2026-12-23"></section>
	</div></div>`;

	document.querySelector( 'span' ).getBoundingClientRect = box(
		0,
		50,
		40,
		60
	);
	document.querySelectorAll( '[data-day]' ).forEach( ( day, at ) => {
		day.getBoundingClientRect = box( 100 * at, 0, 100, 650 );
	} );

	const item = document.querySelector( '[data-moves]' );

	item.getBoundingClientRect = box( 100, 170, 100, 58 );

	const root = document.getElementById( 'screen' );

	root.addEventListener( 'click', () => opened() );
	bindMoves( root, { settings: SETTINGS, ...deps } );

	return item;
}

/**
 * The mouse does something.
 *
 * @param {Element} on   What it is over.
 * @param {string}  type The event.
 * @param {number}  x    Across.
 * @param {number}  y    Down.
 * @param {Object}  more Anything else of it.
 */
function mouse( on, type, x, y, more = {} ) {
	const event = new MouseEvent( type, {
		bubbles: true,
		cancelable: true,
		clientX: x,
		clientY: y,
		button: 0,
		buttons: 1,
		...more,
	} );

	Object.defineProperty( event, 'pointerType', {
		value: more.pointerType || 'mouse',
	} );
	on.dispatchEvent( event );
}

/**
 * Pick it up twenty down from its top, take it somewhere, and let go.
 *
 * @param {Element} item The visit.
 * @param {number}  x    Across.
 * @param {number}  y    Down.
 */
function drag( item, x, y ) {
	mouse( item, 'pointerdown', 150, 190 );
	mouse( item, 'pointermove', x, y );
	mouse( item, 'pointerup', x, y );
	mouse( item.querySelector( 'a' ), 'click', x, y );
}

beforeEach( () => {
	window.matchMedia = () => ( { matches: true } );
	window.scrollBy = () => {};
	opened = vi.fn();
	deps = {
		apiFetch: vi.fn( async () => ( { notice: 'abc' } ) ),
		ask: vi.fn( async () => true ),
		tell: vi.fn( async () => {} ),
		go: vi.fn(),
	};
} );

describe( 'a time', () => {
	test( 'is counted on the clock', () => {
		expect( daysBetween( '2026-12-30', '2027-01-02' ) ).toBe( 3 );
		expect( later( '2026-12-22T23:30', 0, 1.25 ) ).toBe(
			'2026-12-23T00:45'
		);
		// The clocks go forward in between.
		expect( later( '2027-03-27T10:00', 1, 0 ) ).toBe( '2027-03-28T10:00' );
		expect( [ quarter( 14.4 ), quarter( -1 ), quarter( 24 ) ] ).toEqual( [
			14.5, 0, 23.75,
		] );
		expect( say( '2026-12-22T14:30', 'en-GB', false, true ) ).toMatch(
			/^Tuesday,? 22 December at 14:30$/
		);
	} );
} );

describe( 'a week', () => {
	test( 'takes one to another day and time, once asked', async () => {
		const item = draw();

		// A day on; down an hour and twenty-five minutes, which is a half.
		drag( item, 250, 275 );
		await flush();

		const asked = deps.ask.mock.calls[ 0 ][ 0 ];

		expect( asked.title ).toBe( 'Move Ana $& Co?' );
		expect( asked.text ).toContain( '23' );
		expect( asked.text ).toContain( '11:30' );
		expect( asked.text ).toContain( 'They are emailed.' );
		expect( deps.apiFetch ).toHaveBeenCalledWith( {
			path: 't/v1/visits/move/7',
			method: 'POST',
			data: { start: '2026-12-23T11:30' },
		} );
		expect( deps.go.mock.calls[ 0 ][ 0 ] ).toContain( '_notice=abc' );
		expect( opened ).not.toHaveBeenCalled();
	} );

	test( 'draws where it would go', () => {
		const item = draw();

		mouse( item, 'pointerdown', 150, 190 );
		mouse( item, 'pointermove', 50, 250 );

		const ghost = document.querySelector(
			'.sugarcommerce-calendar__ghost'
		);

		expect( ghost.parentElement.dataset.day ).toBe( '2026-12-21' );
		expect( ghost.textContent ).toBe( '11:00' );
		expect( ghost.style.top ).toBe( '230px' );

		document.dispatchEvent(
			new KeyboardEvent( 'keydown', { key: 'Escape' } )
		);
		mouse( item, 'pointerup', 50, 250 );

		expect(
			document.querySelector(
				'.sugarcommerce-calendar__ghost, .is-target, .is-held'
			)
		).toBeNull();
		expect( deps.ask ).not.toHaveBeenCalled();
	} );

	test( 'leaves a click a click, and one put back where it was', async () => {
		const item = draw();

		drag( item, 152, 191 );
		expect( opened ).toHaveBeenCalledTimes( 1 );

		drag( item, 158, 192 );
		await flush();
		expect( opened ).toHaveBeenCalledTimes( 1 );
		expect( deps.ask ).not.toHaveBeenCalled();
	} );

	test( 'is not moved when told no, or let go of outside', async () => {
		deps.ask = vi.fn( async () => false );

		const item = draw();

		drag( item, 250, 275 );
		await flush();
		expect( deps.apiFetch ).not.toHaveBeenCalled();
		expect( document.querySelector( '.is-held' ) ).toBeNull();

		drag( item, 900, 275 );
		await flush();
		expect( deps.ask ).toHaveBeenCalledTimes( 1 );
	} );

	test( 'says why it could not be, and can be tried again', async () => {
		deps.apiFetch = vi.fn( async () => {
			throw new Error( 'Someone has that time.' );
		} );

		const item = draw();

		drag( item, 250, 275 );
		await flush();
		expect( deps.tell.mock.calls[ 0 ][ 0 ].text ).toBe(
			'Someone has that time.'
		);
		expect( deps.go ).not.toHaveBeenCalled();

		drag( item, 250, 275 );
		await flush();
		expect( deps.ask ).toHaveBeenCalledTimes( 2 );
	} );

	test( 'is for a mouse', () => {
		const item = draw();

		mouse( item, 'pointerdown', 150, 190, { pointerType: 'touch' } );
		mouse( item, 'pointermove', 250, 275 );

		expect( document.querySelector( '.is-held' ) ).toBeNull();
	} );
} );

test( 'a month, and what lasts days, change the day alone', async () => {
	for ( const [ kind, extra ] of [
		[ 'is-month', '' ],
		[ 'is-week', 'is-long' ],
	] ) {
		deps.apiFetch.mockClear();
		drag( draw( kind, extra ), 50, 400 );
		await flush();

		expect( deps.apiFetch.mock.calls[ 0 ][ 0 ].data ).toEqual( {
			start: '2026-12-21T10:00',
		} );
	}
} );
