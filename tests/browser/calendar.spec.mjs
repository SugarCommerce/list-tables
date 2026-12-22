/**
 * A list as a week and a month in a real browser: entries sit at their
 * hour, two at once side by side; the whole of one opens it; nothing is
 * wider than its day; and on a phone the days go one under another with
 * the empty ones left out. Drawn by the package (calendar.php), under
 * WordPress's own stylesheets.
 *
 * Run:
 *   npm run test:browser
 *
 * Environment:
 *   PHP_BINARY   The PHP that draws it (default `php`).
 *   WP_CORE_DIR  The WordPress whose stylesheets are used.
 *   PW_CHANNEL   The browser channel (default `chrome`).
 *   SHOTS        A folder to keep a picture of each in.
 */
import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { core, ours, pkg } from './support.mjs';

const drawn = JSON.parse(
	execFileSync( process.env.PHP_BINARY ?? 'php', [
		join( pkg, 'tests/browser/calendar.php' ),
	] ).toString()
);

const script = readFileSync(
	join( pkg, 'assets/build/calendar-move.js' ),
	'utf8'
);
const css = readFileSync( join( pkg, 'assets/css/calendar.css' ), 'utf8' );

/**
 * Show one of the screens.
 *
 * @param {import('@playwright/test').Page} browser The page.
 * @param {string}                          name    `week`, `month`, `empty`, `list`, `days`, `busy`.
 * @param {number}                          width   The window's.
 */
async function open( browser, name, width ) {
	await browser.setViewportSize( { width, height: 900 } );
	await browser.setContent( `<!doctype html><html><head><meta charset="utf-8">
	<meta name="viewport" content="width=device-width,initial-scale=1">
	${ [ ...core, ours, css ].map( ( one ) => `<style>${ one }</style>` ).join( '' ) }
	</head><body class="wp-admin wp-core-ui js"><div id="wpwrap"><div id="wpcontent" style="margin-left:${
		width > 782 ? 160 : 0
	}px"><div id="wpbody"><div id="wpbody-content">${
		drawn[ name ]
	}</div></div></div></div></body></html>` );

	if ( process.env.SHOTS ) {
		await browser.screenshot( {
			path: join( process.env.SHOTS, `cal-${ name }-${ width }.png` ),
			fullPage: true,
		} );
	}
}

/**
 * An entry's box.
 *
 * @param {import('@playwright/test').Page} browser The page.
 * @param {string}                          name    What it says.
 * @return {Promise<Object>} Its box.
 */
const box = ( browser, name ) =>
	browser
		.locator( '.sugarcommerce-calendar__item', { hasText: name } )
		.boundingBox();

/**
 * Whether the page scrolls sideways.
 *
 * @param {import('@playwright/test').Page} browser The page.
 * @return {Promise<number>} By how much.
 */
const spill = ( browser ) =>
	browser.evaluate(
		() =>
			document.documentElement.scrollWidth -
			document.documentElement.clientWidth
	);

/**
 * What was opened: where the link with the focus goes.
 *
 * @param {import('@playwright/test').Page} browser The page.
 * @return {Promise<string>} Its address.
 */
const focused = ( browser ) =>
	browser.locator( ':focus' ).evaluate( ( link ) => link.hash );

for ( const width of [ 3200, 2560, 1440, 900, 390 ] ) {
	for ( const name of [ 'week', 'month', 'empty', 'list', 'days', 'busy' ] ) {
		test( `${ name } fits a window ${ width } wide`, async ( { page } ) => {
			await open( page, name, width );

			expect( await spill( page ) ).toBeLessThanOrEqual( 0 );
		} );
	}
}

test( 'a week puts each at its hour, two at once side by side', async ( {
	page,
} ) => {
	await open( page, 'week', 1440 );

	const nine = await box( page, 'Charlotte' );
	const ana = await box( page, 'Ana Ruiz' );
	const ben = await box( page, 'Ben Okafor' );
	const later = await box( page, 'Priya' );

	expect( Math.round( ana.y - nine.y ) ).toBe( 60 );
	expect( Math.round( later.y - nine.y ) ).toBe( 270 );
	expect( ana.y ).toBe( ben.y );
	expect( ben.x ).toBeGreaterThanOrEqual( ana.x + ana.width );
	expect( Math.round( later.height ) ).toBe( 88 );

	// On the line of its hour.
	const hour = await page
		.locator( '.sugarcommerce-calendar__hours span', { hasText: '09:00' } )
		.boundingBox();

	expect( Math.abs( hour.y - nine.y ) ).toBeLessThanOrEqual( 1 );
} );

test( 'the whole of one opens it', async ( { page } ) => {
	await open( page, 'week', 1440 );

	const priya = await box( page, 'Priya' );

	await page.mouse.click( priya.x + priya.width - 6, priya.y + 70 );

	expect( await focused( page ) ).toBe( '#visit-4' );
} );

test( 'a phone lists the days that have something', async ( { page } ) => {
	for ( const name of [ 'week', 'month' ] ) {
		await open( page, name, 390 );

		const days = page.locator( '.sugarcommerce-calendar__day:visible' );

		await expect( days ).toHaveCount( 'week' === name ? 3 : 4 );
		await expect( days.nth( 1 ) ).toContainText( 'Tue 22' );
		await expect(
			page.getByRole( 'group', { name: 'Show as' } )
		).toBeVisible();
	}

	await open( page, 'empty', 390 );
	await expect( page.getByText( 'Nothing this week.' ) ).toBeVisible();
	await expect( page.locator( '.sugarcommerce-calendar' ) ).toBeHidden();
} );

test( 'what lasts days runs above the hours, and time off is behind', async ( {
	page,
} ) => {
	await open( page, 'days', 1440 );

	const barn = page.locator( '.is-long.sugarcommerce-calendar__item', {
		hasText: 'The Barn',
	} );

	await expect( barn ).toHaveCount( 4 );

	const first = await barn.nth( 0 ).boundingBox();
	const second = await barn.nth( 1 ).boundingBox();

	// One bar: level, and no gap from one day to the next.
	expect( second.y ).toBe( first.y );
	expect(
		Math.abs( second.x - ( first.x + first.width ) )
	).toBeLessThanOrEqual( 1 );

	// The hours still line up, under it.
	const hour = await page
		.locator( '.sugarcommerce-calendar__hours span', { hasText: '09:00' } )
		.boundingBox();
	const nine = await box( page, 'Charlotte' );

	expect( Math.abs( hour.y - nine.y ) ).toBeLessThanOrEqual( 1 );
	expect( nine.y ).toBeGreaterThan( first.y + first.height );

	// A booking in time off is on top, and is what a click there opens.
	const late = await box( page, 'Wolfe' );

	await page.mouse.click( late.x + 8, late.y + 30 );
	expect( await focused( page ) ).toBe( '#visit-5' );
	const off = await box( page, 'Early close' );

	await page.mouse.click( off.x + 20, off.y + 40 );
	expect( await focused( page ) ).toBe( '#block-2' );
} );

test( 'the bar is one line: where to go, the days, and the ways to look', async ( {
	page,
} ) => {
	for ( const width of [ 1280, 1440, 3200 ] ) {
		await open( page, 'week', width );

		const month = await page.getByLabel( 'Month' ).boundingBox();
		const today = await page
			.getByRole( 'link', { name: 'Today' } )
			.boundingBox();
		const ways = await page
			.getByRole( 'group', { name: 'Show as' } )
			.boundingBox();
		const middle = ( one ) => one.y + one.height / 2;

		expect( Math.abs( middle( month ) - middle( today ) ) ).toBeLessThan(
			4
		);
		expect( Math.abs( middle( ways ) - middle( today ) ) ).toBeLessThan(
			4
		);
		expect( today.x ).toBeGreaterThan( month.x + month.width );
		expect( ways.x ).toBeGreaterThan( today.x + today.width );
	}
} );

test( 'each is in its colour, and the colours are explained', async ( {
	page,
} ) => {
	await open( page, 'moves', 1440 );

	const back = ( name ) =>
		page
			.locator( '.sugarcommerce-calendar__item', { hasText: name } )
			.evaluate(
				( one ) =>
					one.ownerDocument.defaultView.getComputedStyle( one )
						.backgroundColor
			);

	expect( await back( 'Charlotte' ) ).not.toBe( await back( 'Ana Ruiz' ) );
	await expect(
		page.getByRole( 'list', { name: 'Colours' } ).getByRole( 'listitem' )
	).toHaveText( [ 'Mixing lesson', 'Studio' ] );
} );

test( 'one is dragged to another day and time', async ( { page } ) => {
	await open( page, 'moves', 1440 );
	await page.evaluate( ( code ) => {
		window.wp = {
			domReady: ( run ) => run(),
			apiFetch: ( asked ) => {
				window.asked = asked;
				return Promise.reject( new Error( 'That time is taken.' ) );
			},
		};
		window.SugarCommerceListTables = {
			move: {
				build: 'sugarcommerce-list-tables',
				path: 'visits/move/',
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
			},
		};

		const element = document.createElement( 'script' );

		element.id = 'move-js';
		element.textContent = code;
		document.body.append( element );
	}, script );

	const from = await box( page, 'Charlotte' );
	const day = await page.locator( '[data-day="2026-12-23"]' ).boundingBox();

	// Two days on, and two hours and a bit down.
	await page.mouse.move( from.x + 20, from.y + 20 );
	await page.mouse.down();
	await page.mouse.move( from.x + 60, from.y + 60, { steps: 3 } );
	await page.mouse.move( day.x + 60, from.y + 20 + 124, { steps: 5 } );

	const ghost = page.locator( '.sugarcommerce-calendar__ghost' );

	await expect( ghost ).toHaveText( '11:00' );

	const shown = await ghost.boundingBox();
	const hour = await page
		.locator( '.sugarcommerce-calendar__hours span', { hasText: '11:00' } )
		.boundingBox();

	expect( Math.abs( shown.y - hour.y ) ).toBeLessThanOrEqual( 1 );

	if ( process.env.SHOTS ) {
		await page.screenshot( {
			path: join( process.env.SHOTS, 'cal-drag.png' ),
		} );
	}

	await page.mouse.up();
	await expect( page.getByRole( 'alertdialog' ) ).toContainText(
		'Move Charlotte Montgomery?'
	);
	await page.getByRole( 'button', { name: 'Move' } ).click();
	await expect( page.getByRole( 'alertdialog' ) ).toContainText(
		'That time is taken.'
	);
	expect( await page.evaluate( () => window.asked ) ).toEqual( {
		path: 'visits/move/1',
		method: 'POST',
		data: { start: '2026-12-23T11:00' },
	} );
	await page.getByRole( 'button', { name: 'OK' } ).click();
	await expect( ghost ).toHaveCount( 0 );
	expect( await page.evaluate( () => window.location.hash ) ).toBe( '' );
} );

test( 'the days stay named halfway down a long one', async ( { page } ) => {
	await open( page, 'whole', 1440 );
	await page.evaluate( () => window.scrollTo( 0, 700 ) );

	const day = await page
		.locator( '[data-day="2026-12-22"] h3' )
		.boundingBox();

	expect( Math.round( day.y ) ).toBe( 32 );
	expect(
		await page.locator( '.sugarcommerce-calendar__hours span' ).count()
	).toBe( 24 );
	expect( await spill( page ) ).toBeLessThanOrEqual( 0 );
} );
