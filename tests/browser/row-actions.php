<?php
/**
 * Row actions that ask first, as the package draws them, for the browser
 * test: a refund whose server asks again without the answer, and a
 * declared Delete, under two rows, with the row-confirm script's handle and
 * settings. Printed as JSON: `{ "marker": "...", "rows": [ "<div
 * class=\"row-actions\">..." ], "confirm": { "handle", "inline" } }`.
 *
 * Run by row-confirm.spec.mjs with `php tests/browser/row-actions.php`.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

require dirname( __DIR__ ) . '/bootstrap.php';

use SugarCommerce\ListTables\Support\ScriptConfig;
use SugarCommerce\ListTables\Table;
use SugarCommerce\ListTables\Tables;
use SugarCommerce\ListTables\Utils\Runtime;

rt_reset_globals();

$tables_rows = [
	5 => (object) [
		'id'   => 5,
		'name' => 'Kit',
		'test' => false,
	],
	6 => (object) [
		'id'   => 6,
		'name' => 'Pad',
		'test' => true,
	],
];

Tables::register(
	'shop_orders',
	[
		'menu_slug'   => 'shop-orders',
		'labels'      => [
			'singular' => 'order',
			'plural'   => 'orders',
		],
		'columns'     => [ 'name' => 'Order' ],
		'row_actions' => [
			'refund' => [
				'label'   => 'Refund',
				'confirm' => static fn( object $row ): string => "Refund {$row->name} in full?",
				'handler' => static fn(): bool => true,
			],
			'delete' => [
				'condition' => static fn( object $row ): bool => $row->test,
				'confirm'   => static fn( object $row ): string => "Delete the test order {$row->name}?",
			],
		],
		'callbacks'   => [
			'get_items' => static fn() => array_values( $tables_rows ),
			'get_item'  => static fn( int $id ) => $tables_rows[ $id ] ?? null,
			'delete'    => static fn(): bool => true,
		],
	]
);

$tables_table  = new Table( 'shop_orders', (array) Tables::get_table( 'shop_orders' ) );
$tables_method = new ReflectionMethod( $tables_table, 'handle_row_actions' );
$tables_handle = Runtime::handle( 'row-confirm' );

echo wp_json_encode(
	[
		'marker'  => ScriptConfig::marker(),
		'rows'    => array_map(
			static fn( object $row ): string => (string) $tables_method->invoke( $tables_table, $row, 'name', 'name' ),
			array_values( $tables_rows )
		),
		'confirm' => [
			'handle' => $tables_handle,
			'inline' => implode( '', array_column( $GLOBALS['rt_inline_scripts'][ $tables_handle ] ?? [], 0 ) ),
		],
	]
);
