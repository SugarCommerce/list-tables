/**
 * Rows put in order in a real browser: the arrow keys on a handle move its
 * row and keep the focus on it, the up and down buttons do the same on a
 * phone, a drag with the mouse drops a row where it is let go, and each
 * move renumbers the rows, posts the ids top to bottom to the table's
 * route and says where the row went; a save that fails puts up a notice.
 * The cells and the settings are drawn by the package (lists.php), the
 * script is the build.
 *
 * Run:
 *   npm run test:browser
 *
 * Environment:
 *   PHP_BINARY   The PHP that draws the list (default `php`).
 *   WP_CORE_DIR  The WordPress whose stylesheets are used.
 *   PW_CHANNEL   The browser channel (default `chrome`).
 */
import { test, expect } from '@playwright/test';
import { built, drawn, rows, screen } from './lists.mjs';

const page = screen(
	`<form><table class="wp-list-table widefat fixed striped">
	<thead><tr><td class="manage-column check-column"></td>
	<th scope="col" class="manage-column column-name column-primary">Collection</th>
	<th scope="col" class="manage-column column-sort_order">Position</th></tr></thead>
	<tbody id="the-list">${ rows( [ 'Drums', 'Bass', 'Keys' ], drawn.reorder.cells ) }</tbody>
	</table></form>`,
	built( 'reorder', drawn.reorder )
);

/**
 * The rows' titles and numbers, top to bottom.
 *
 * @param {import('@playwright/test').Page} browser The page.
 * @return {Promise<string[]>} `Title:number` for each row.
 */
const order = ( browser ) =>
	browser.$$eval( '#the-list tr', ( trs ) =>
		trs.map(
			( tr ) =>
				tr.querySelector( '.row-title' ).textContent +
				':' +
				tr.querySelector( '.sugarcommerce-reorder__number' ).textContent
		)
	);

/**
 * What api-fetch was sent, as it was sent.
 *
 * @param {import('@playwright/test').Page} browser The page.
 * @return {Promise<Object[]>} Each request's options.
 */
const posted = ( browser ) => browser.evaluate( () => window.posted );

/**
 * What was said to a screen reader, as it was said.
 *
 * @param {import('@playwright/test').Page} browser The page.
 * @return {Promise<string[]>} The messages.
 */
const spoken = ( browser ) => browser.evaluate( () => window.spoken );

test( 'the arrow keys move a row and keep the focus on its handle', async ( {
	page: browser,
} ) => {
	await browser.setContent( page );

	const handle = browser.getByRole( 'button', {
		name: /^Move “Keys”\. Drag/,
	} );

	await handle.focus();
	await browser.keyboard.press( 'ArrowUp' );

	expect( await order( browser ) ).toEqual( [
		'Drums:1',
		'Keys:2',
		'Bass:3',
	] );
	await expect( handle ).toBeFocused();

	await browser.keyboard.press( 'ArrowUp' );
	// The top: one more press goes nowhere and posts nothing.
	await browser.keyboard.press( 'ArrowUp' );

	expect( await order( browser ) ).toEqual( [
		'Keys:1',
		'Drums:2',
		'Bass:3',
	] );
	expect( await posted( browser ) ).toEqual( [
		{
			path: 'sugarcommerce-list-tables/v1/shop_collections/reorder',
			method: 'POST',
			data: { ids: [ 11, 13, 12 ] },
		},
		{
			path: 'sugarcommerce-list-tables/v1/shop_collections/reorder',
			method: 'POST',
			data: { ids: [ 13, 11, 12 ] },
		},
	] );
	expect( ( await spoken( browser ) ).at( -1 ) ).toBe(
		'“Keys” moved to position 1 of 3.'
	);
	expect( await browser.evaluate( () => window.scrollY ) ).toBe( 0 );
} );

test( 'on a phone the up and down buttons move a row', async ( {
	page: browser,
} ) => {
	await browser.setViewportSize( { width: 390, height: 844 } );
	await browser.setContent( page );

	// The row opened, as core's "Show more details" opens a folded row.
	await browser
		.locator( '#row-11' )
		.evaluate( ( row ) => row.classList.add( 'is-expanded' ) );

	const down = browser.getByRole( 'button', { name: 'Move “Drums” down' } );

	await expect( down ).toBeVisible();
	await expect(
		browser.getByRole( 'button', { name: /^Move “Drums”\. Drag/ } )
	).toBeHidden();
	await down.click();

	expect( await order( browser ) ).toEqual( [
		'Bass:1',
		'Drums:2',
		'Keys:3',
	] );
	await expect( down ).toBeFocused();
	expect( ( await posted( browser ) ).map( ( p ) => p.data.ids ) ).toEqual( [
		[ 12, 11, 13 ],
	] );
} );

test( 'a row dragged by its handle lands where it is let go', async ( {
	page: browser,
} ) => {
	await browser.setViewportSize( { width: 1280, height: 800 } );
	await browser.setContent( page );

	const from = await browser
		.getByRole( 'button', { name: /^Move “Drums”\. Drag/ } )
		.boundingBox();
	const keys = await browser.locator( '#row-13' ).boundingBox();

	await browser.mouse.move(
		from.x + from.width / 2,
		from.y + from.height / 2
	);
	await browser.mouse.down();

	for ( let step = 1; step <= 10; step++ ) {
		await browser.mouse.move(
			from.x + from.width / 2,
			from.y + ( ( keys.y + keys.height * 0.8 - from.y ) * step ) / 10
		);
	}

	await browser.mouse.up();

	await expect
		.poll( () => order( browser ) )
		.toEqual( [ 'Bass:1', 'Keys:2', 'Drums:3' ] );
	expect( ( await posted( browser ) ).map( ( p ) => p.data.ids ) ).toEqual( [
		[ 12, 13, 11 ],
	] );
	await expect(
		browser.locator( '.sugarcommerce-reorder-placeholder' )
	).toHaveCount( 0 );
} );

test( 'a save that fails says so above the list', async ( {
	page: browser,
} ) => {
	await browser.setContent( page );
	await browser.evaluate( () => ( window.failSaves = true ) );

	await browser
		.getByRole( 'button', { name: /^Move “Bass”\. Drag/ } )
		.press( 'ArrowDown' );

	const notice = browser.locator(
		'.notice-error.sugarcommerce-reorder-failed'
	);

	await expect( notice ).toHaveText(
		'The new order could not be saved. Reload the page and try again.'
	);
	expect(
		await notice.evaluate( ( el ) => el.previousElementSibling.className )
	).toBe( 'wp-header-end' );
} );
