/**
 * A bar of filters kept on a phone has its Filter and Clear on one line.
 *
 * Core stacks a phone's filter controls, and this package steps a second
 * button down under the first to suit; in a bar of search filters, which
 * stays on a phone with each control a line wide, Filter and Clear sit
 * side by side under them, and Clear stood 6px lower than Filter.
 *
 * And a searchable filter's words stop short of its cross and its arrow:
 * core's padding for a text box in the bar outweighed the fields package's,
 * so what was chosen ran under both.
 *
 * Run:
 *   npm run test:browser
 *
 * Environment:
 *   WP_CORE_DIR  The WordPress whose stylesheets are used (default: the
 *                one this package sits in).
 *   PW_CHANNEL   The browser channel (default `chrome`).
 */
import { test, expect } from '@playwright/test';
import { core, ours } from './support.mjs';

const page = `<!doctype html><html><head><meta charset="utf-8">
	<meta name="viewport" content="width=device-width,initial-scale=1">
	${ [ ...core, ours ].map( ( css ) => `<style>${ css }</style>` ).join( '' ) }
	</head><body class="wp-admin wp-core-ui js">
	<div id="wpwrap"><div id="wpcontent"><div id="wpbody"><div id="wpbody-content"><div class="wrap">
	<div class="tablenav top"><div class="alignleft actions sugarcommerce-table-filters sugarcommerce-table-narrowed">
	<select name="country"><option value="">All Countries</option></select>
	<input type="submit" name="filter_action" id="filter_action" class="button" value="Filter">
	<a href="#" class="button">Clear</a>
	</div></div>
	</div></div></div></div></div></body></html>`;

test( "a phone's Filter and Clear sit on one line", async ( {
	page: browser,
} ) => {
	await browser.setViewportSize( { width: 390, height: 900 } );
	await browser.setContent( page );
	await browser.waitForLoadState( 'load' );

	const filter = await browser.locator( '#filter_action' ).boundingBox();
	const clear = await browser.locator( 'a.button' ).boundingBox();

	expect( clear.top ?? clear.y ).toBeCloseTo( filter.top ?? filter.y, 0 );
	expect( clear.x ).toBeGreaterThan( filter.x );
} );

test( "a searchable filter's words stop short of its cross and arrow", async ( {
	page: browser,
} ) => {
	const kit =
		'.field-kit__combobox-input{padding-inline-end:2rem}' +
		'.field-kit__combobox--clearable .field-kit__combobox-input{padding-inline-end:3.5rem}';

	await browser.setViewportSize( { width: 1440, height: 900 } );
	await browser.setContent(
		page.replace( '</head>', `<style>${ kit }</style></head>` ).replace(
			'<input type="submit"',
			`<div class="field-kit__combobox"><input type="text" id="plain" class="regular-text field-kit__combobox-input"></div>
			<div class="field-kit__combobox field-kit__combobox--clearable"><input type="text" id="clearable" class="regular-text field-kit__combobox-input"></div>
			<input type="submit"`
		)
	);

	await expect( browser.locator( '#plain' ) ).toHaveCSS(
		'padding-right',
		'32px'
	);
	await expect( browser.locator( '#clearable' ) ).toHaveCSS(
		'padding-right',
		'56px'
	);
	await expect( browser.locator( '#clearable' ) ).toHaveCSS(
		'text-overflow',
		'ellipsis'
	);
} );
