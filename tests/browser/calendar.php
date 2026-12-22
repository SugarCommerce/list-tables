<?php
/**
 * A list as a week and as a month, for the browser tests.
 *
 * Printed as JSON: `{ "week": "...", "month": "...", "empty": "...",
 * "list": "...", "days": "...", "busy": "...", "moves": "...",
 * "whole": "..." }`, each the whole screen's markup.
 *
 * Run by calendar.spec.mjs with `php tests/browser/calendar.php`.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

require dirname( __DIR__ ) . '/bootstrap.php';

use SugarCommerce\Dates\Clock;
use SugarCommerce\ListTables\Calendar\Palette;
use SugarCommerce\ListTables\Tables;

rt_reset_globals();
Clock::freeze( '2026-12-22 10:00:00' );

$GLOBALS['rt_options']['time_format'] = 'H:i';

$visits = [];

foreach (
	[
		[ '2026-12-21 09:00', 60, 'Charlotte Montgomery', 'booked' ],
		[ '2026-12-22 10:00', 30, 'Ana Ruiz', 'booked' ],
		[ '2026-12-22 10:00', 60, 'Ben Okafor', 'cancelled' ],
		[ '2026-12-22 13:30', 90, 'Priya Raman', 'waiting' ],
		[ '2026-12-24 16:00', 60, 'Wolfeschlegelsteinhausenbergerdorff', 'booked' ],
		[ '2026-12-28 09:00', 60, 'One', 'booked' ],
		[ '2026-12-28 10:00', 60, 'Two', 'booked' ],
		[ '2026-12-28 11:00', 60, 'Three', 'booked' ],
		[ '2026-12-28 12:00', 60, 'Four', 'booked' ],
		[ '2026-12-28 13:00', 60, 'Five', 'booked' ],
	] as $at => [ $start, $minutes, $name, $state ]
) {
	$visits[] = (object) [
		'id'         => $at + 1,
		'date_start' => $start . ':00',
		'date_end'   => gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC' ) + 60 * $minutes ),
		'name'       => $name,
		'state'      => $state,
	];
}

$stays = $visits;

foreach ( [ [ '2026-12-19 15:00', '2026-12-22 11:00', 'The Cottage' ], [ '2026-12-22 15:00', '2026-12-25 11:00', 'The Barn' ], [ '2026-12-20 15:00', '2026-12-30 11:00', 'The Loft' ] ] as $at => [ $start, $end, $name ] ) {
	$stays[] = (object) [
		'id'         => 50 + $at,
		'date_start' => $start . ':00',
		'date_end'   => $end . ':00',
		'name'       => $name,
		'state'      => 'booked',
	];
}

$also = static fn(): array => [
	[
		'start'  => '2026-12-25 00:00:00',
		'end'    => '2026-12-27 00:00:00',
		'title'  => 'Christmas',
		'url'    => '#block-1',
		'behind' => true,
	],
	[
		'start'  => '2026-12-24 12:00:00',
		'end'    => '2026-12-24 17:00:00',
		'title'  => 'Early close',
		'url'    => '#block-2',
		'behind' => true,
	],
	[
		'start' => '2026-12-23 17:00:00',
		'end'   => '2026-12-23 18:00:00',
		'title' => 'Evening Yoga',
		'about' => '8 of 12',
		'tone'  => 'info',
		'url'   => '#class-1',
	],
];

$draw = static function ( string $layout, array $rows, array $calendar = [] ): string {
	$_GET = [
		'page'   => 'shop-visits',
		'layout' => $layout,
	];

	Tables::register(
		'shop_visits',
		[
			'menu_slug' => 'shop-visits',
			'labels'    => [
				'title'  => 'Visits',
				'search' => 'Search Visits',
			],
			'columns'   => [ 'name' => 'Name' ],
			'views'     => [
				'all'    => 'All',
				'booked' => 'Booked',
			],
			'filters'   => [
				'room' => [
					'label'   => 'All rooms',
					'options' => [ 'a' => 'Room A' ],
				],
			],
			'callbacks' => [
				'get_items'  => static fn( array $args ): array => array_values(
					array_filter(
						$rows,
						static fn( object $row ): bool => ! isset( $args['date_start_query'] ) || $row->id >= 50 || ( $row->date_start >= $args['date_start_query']['after'] && $row->date_start <= $args['date_start_query']['before'] )
					)
				),
				'get_counts' => static fn(): array => [
					'total'  => 10,
					'booked' => 8,
				],
			],
			'calendar'  => $calendar + [
				'start' => 'date_start',
				'end'   => 'date_end',
				'about' => static fn(): string => 'Mixing lesson',
				'tone'  => static fn( object $row ): string => [
					'booked'  => 'success',
					'waiting' => 'warning',
				][ $row->state ] ?? '',
				'off'   => static fn( object $row ): bool => 'cancelled' === $row->state,
				'link'  => static fn( object $row ): string => '#visit-' . $row->id,
			],
		]
	);

	ob_start();
	Tables::render_table( 'shop_visits' );

	return (string) ob_get_clean();
};

echo wp_json_encode(
	[
		'week'  => $draw( 'week', $visits ),
		'month' => $draw( 'month', $visits ),
		'empty' => $draw( 'week', [] ),
		'list'  => $draw( 'list', $visits ),
		'days'  => $draw( 'week', $stays, [ 'also' => $also ] ),
		'busy'  => $draw( 'month', $stays, [ 'also' => $also ] ),
		'whole' => $draw( 'week', $visits, [ 'hours' => [ 0, 24 ] ] ),
		'moves' => $draw(
			'week',
			$visits,
			[
				'color' => static fn( object $row ): string => Palette::pick( $row->id % 2 ),
				'key'   => static fn( object $row ): string => 1 === $row->id % 2 ? 'Studio' : 'Mixing lesson',
				'quiet' => static fn( object $row ): bool => 'waiting' === $row->state,
				'move'  => [ 'save' => static fn(): bool => true ],
			]
		),
	]
);
