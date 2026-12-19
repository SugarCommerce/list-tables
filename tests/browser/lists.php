<?php
/**
 * What the list behaviours' browser tests draw, as the package draws it:
 * a list's tabs, a bulk action that asks and one that needs two rows, and
 * a reorder column, each with the settings its script is handed. Printed
 * as JSON: `{ "marker": "...", "tabs": "<nav>...", "bulk": { "handle",
 * "inline" }, "reorder": { "handle", "inline", "cells": [...] } }`.
 *
 * Run by bulk-confirm.spec.mjs, reorder.spec.mjs and tabs.spec.mjs with
 * `php tests/browser/lists.php`.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

require dirname( __DIR__ ) . '/bootstrap.php';

use SugarCommerce\Plugin\Runtime;
use SugarCommerce\ListTables\Editing\Reorder;
use SugarCommerce\ListTables\Editing\Routes;
use SugarCommerce\ListTables\Support\BulkConfirm;
use SugarCommerce\ListTables\Support\ScriptConfig;
use SugarCommerce\ListTables\Tables;
use SugarCommerce\ListTables\Tabs;

rt_reset_globals();

$tabs = [
	'label' => 'Reviews and questions',
	'title' => 'Waiting for you',
	'items' => [
		'shop_reviews'   => [
			'label' => 'Reviews',
			'count' => static fn(): int => 3,
		],
		'shop_questions' => [
			'label' => 'Questions',
			'count' => 0,
		],
	],
];

$collections = [
	'menu_slug'    => 'shop-collections',
	'labels'       => [
		'singular' => 'collection',
		'plural'   => 'collections',
	],
	'columns'      => [
		'name'       => 'Collection',
		'sort_order' => 'Position',
	],
	'bulk_actions' => [
		'merge'   => [
			'label'   => 'Merge into the first ticked',
			'confirm' => 'Merge the %1$s ticked collections into “%2$s”?',
			'min'     => 2,
			'too_few' => 'Tick two or more collections to merge them.',
		],
		'delete'  => [
			'label'   => 'Delete',
			'confirm' => true,
		],
		'archive' => 'Archive',
	],
	'reorder'      => [
		'column' => 'sort_order',
		'save'   => static fn( array $ids ): bool => true,
		'title'  => static fn( object $row ): string => (string) $row->name,
	],
];

foreach ( [ 'shop_reviews', 'shop_questions' ] as $id ) {
	Tables::register(
		$id,
		[
			'menu_slug' => str_replace( '_', '-', $id ),
			'labels'    => [
				'singular' => 'item',
				'plural'   => 'items',
			],
			'columns'   => [ 'name' => 'Name' ],
			'tabs'      => $tabs,
		]
	);
}

Tables::register( 'shop_collections', $collections );

$config  = (array) Tables::get_table( 'shop_collections' );
$bulk    = Runtime::handle( 'bulk-confirm' );
$reorder = Runtime::handle( 'reorder' );
$cells   = [];

foreach ( [ 'Drums', 'Bass', 'Keys' ] as $i => $name ) {
	$cells[] = Reorder::cell(
		'shop_collections',
		$config,
		(object) [
			'id'   => 11 + $i,
			'name' => $name,
		]
	);
}

$moved = (array) Reorder::config( $config );

echo wp_json_encode(
	[
		'marker'  => ScriptConfig::marker(),
		'tabs'    => Tabs::render( 'shop_reviews', (array) Tables::get_table( 'shop_reviews' ) ),
		'bulk'    => [
			'handle' => $bulk,
			'inline' => ScriptConfig::inline( $bulk, [ 'actions' => BulkConfirm::actions( $config ) ] ),
		],
		'reorder' => [
			'handle' => $reorder,
			'inline' => ScriptConfig::inline(
				$reorder,
				[
					'path' => Routes::path( 'shop_collections', 'reorder' ),
					'i18n' => [
						'moved'  => (string) $moved['labels']['moved'],
						'failed' => (string) $moved['labels']['failed'],
					],
				]
			),
			'cells'  => $cells,
		],
	]
);
