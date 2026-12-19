<?php
/**
 * An item's cell as a list's primary column, with a row's actions under it,
 * for the browser tests: at a person's 32px and at the 40px a row that is
 * the thing itself is drawn with. Printed as JSON: `{ "small": "...",
 * "large": "..." }`.
 *
 * Run by item-row.spec.mjs with `php tests/browser/item-row.php`.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

require dirname( __DIR__ ) . '/bootstrap.php';

use SugarCommerce\ListTables\Cells\Item;

rt_reset_globals();

// Shown, as common.js shows them while the row is pointed at.
$actions = '<div class="row-actions visible"><span class="order"><a href="#order">View Order</a> | </span><span class="file"><a href="#file">All Downloads of This File</a></span></div>';

echo wp_json_encode(
	[
		'small' => Item::cell(
			[
				'title'   => 'trap-sample-pack-vol-3-standard.zip',
				'link'    => '<strong><a href="#download">trap-sample-pack-vol-3-standard.zip</a></strong>',
				'picture' => Item::picture( 0, 'box', 32 ),
			]
		) . $actions,
		'large' => Item::cell(
			[
				'title'   => 'Drum & Bass Chords',
				'picture' => Item::picture( 0, 'box', 40 ),
				'lines'   => [ 'Monthly' ],
			]
		) . $actions,
	]
);
