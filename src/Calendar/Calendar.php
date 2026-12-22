<?php
/**
 * A list as a week or a month
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

use SugarCommerce\Dates\Calendar as Days;
use SugarCommerce\Dates\Timestamp;
use SugarCommerce\ListTables\Support\Request;
use SugarCommerce\ListTables\Support\ViewState;
use SugarCommerce\ListTables\Tables;
use SugarCommerce\ListTables\Utils\Runtime;
use SugarCommerce\Plugin\Assets;

/**
 * List | Week | Month over a list whose rows happen at a time: bookings,
 * events, deadlines.
 *
 *     'calendar' => [
 *         'start'  => 'date_start',
 *         'end'    => 'date_end',
 *         'title'  => fn ( object $row ): string => $row->name,
 *         'about'  => fn ( object $row ): string => my_product_name( $row ),
 *         'tone'   => fn ( object $row ): string => my_status_tone( $row->status ),
 *         'off'    => fn ( object $row ): bool => 'cancelled' === $row->status,
 *         'hours'  => [ 9, 17 ],
 *     ],
 *
 * The rows are the list's own: the same `get_items`, with the same search,
 * filters and status, asked for the days on show instead of for a page. Only
 * `start` is needed; it and the others name a column or are a callable given
 * the row. Dates are UTC, as BerlinDB keeps them, or date objects.
 *
 *  - `end`     for how long it is drawn on the week. Without one, half an hour.
 *  - `title`   what it says, the primary column's value by default, and
 *              `about` a second line where there is room.
 *  - `link`    as a column's: `edit_flyout` (the default), `view_flyout` or a
 *              callable returning an address.
 *  - `tone`    a colour, by the names status badges use: success, warning,
 *              danger, info.
 *  - `color`   or a colour of its own, `#2374d8`: what it is for, say. See
 *              Palette for some that are told apart.
 *  - `key`     what that colour stands for. Under the calendar each on show
 *              is listed beside its colour.
 *  - `quiet`   true for one not settled yet: an outline, not filled in.
 *  - `off`     true for one no longer happening, drawn faded and struck
 *              through.
 *  - `hours`   the hours a week always shows, or a callable returning them.
 *              It grows to hold what is outside them. 8 to 18 by default.
 *  - `column`  the date column the days are asked by, when `start` is not one:
 *              `get_items` is sent `{column}_query`, as BerlinDB reads it.
 *  - `spans`   the most days one can last, where some last past midnight:
 *              those begun before the days on show are asked for too, by
 *              `end`, which must then be a column.
 *  - `narrow`  a callable given the arguments and the first and last moments,
 *              UTC, for rows from anywhere else.
 *  - `also`    a callable given the first moment on show and the first after
 *              it, for what is no row of the list: a list of `start`, `end`,
 *              `title`, `about`, `tone`, `off`, and `url`, or `flyout` and
 *              `id`, and `color`, `key` and `quiet`. With `behind` it is
 *              drawn behind the rest: time off.
 *  - `move`    lets one be dragged to another time: see Move.
 *
 * Which of the three somebody last used is remembered for them. A row is
 * drawn on each of its days; one that lasts a day or more is above a week's
 * hours.
 *
 * @since 1.0.0
 */
final class Calendar {

	/**
	 * The three ways.
	 *
	 * @since 1.0.0
	 */
	public const string LIST = 'list';

	/**
	 * Seven days side by side, by the hour.
	 *
	 * @since 1.0.0
	 */
	public const string WEEK = 'week';

	/**
	 * A month of days.
	 *
	 * @since 1.0.0
	 */
	public const string MONTH = 'month';

	/**
	 * The query arguments: which way, and a day of the week or month shown.
	 *
	 * @since 1.0.0
	 */
	public const array ARGS = [ 'layout', 'day' ];

	/**
	 * The month and the year the bar's boxes go to (Bar::jump()), which no
	 * link carries: day() makes a day of them.
	 *
	 * @since 1.0.0
	 */
	public const string GO_MONTH = 'calendar_month';
	public const string GO_YEAR  = 'calendar_year';

	/**
	 * A list's filter by month (Months), which a calendar has no use for:
	 * it opens on that month instead.
	 *
	 * @since 1.0.0
	 */
	public const string MONTHS = 'm';

	/**
	 * The most rows drawn at once.
	 *
	 * @since 1.0.0
	 */
	public const int LIMIT = 500;

	/**
	 * The ways a list can be looked at.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 *
	 * @return array<string, string> By key; none for a list with no calendar.
	 * @since 1.0.0
	 */
	public static function layouts( array $config ): array {
		return empty( $config['calendar']['start'] ) ? [] : [
			self::LIST  => __( 'List', 'sugarcommerce' ),
			self::WEEK  => __( 'Week', 'sugarcommerce' ),
			self::MONTH => __( 'Month', 'sugarcommerce' ),
		];
	}

	/**
	 * How the list is being looked at: as the address says, else as this
	 * person last did.
	 *
	 * @param string               $id     The list.
	 * @param array<string, mixed> $config Its configuration.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function layout( string $id, array $config ): string {
		$layouts = self::layouts( $config );

		foreach ( [] === $layouts ? [] : [ Request::key( 'layout' ), (string) get_user_meta( get_current_user_id(), self::meta( $id ), true ) ] as $layout ) {
			if ( isset( $layouts[ $layout ] ) ) {
				return $layout;
			}
		}

		return self::LIST;
	}

	/**
	 * Remember it for next time, as core does between the Posts list and
	 * its excerpts.
	 *
	 * @param string $id     The list.
	 * @param string $layout What was asked for.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function remember( string $id, string $layout ): void {
		if ( Request::key( 'layout' ) === $layout ) {
			// Written only when it is not what is there.
			update_user_meta( get_current_user_id(), self::meta( $id ), $layout );
		}
	}

	/**
	 * What of it a link on the page carries.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public static function args( array $config ): array {
		$args = [];

		if ( isset( self::layouts( $config )[ Request::key( 'layout' ) ] ) ) {
			$args['layout'] = Request::key( 'layout' );
		}

		if ( [] !== self::layouts( $config ) && '' !== self::day() ) {
			$args['day'] = self::day();
		}

		return $args;
	}

	/**
	 * The day asked for: the first of the month the bar's boxes were set
	 * to, when that is another; the first of the month the list was
	 * filtered by; or the address's own.
	 *
	 * @return string `2026-12-22`; '' for none, which is today.
	 * @since 1.0.0
	 */
	public static function day(): string {
		$day   = Request::text( 'day' );
		$day   = Days::is_day( $day ) ? $day : '';
		$first = sprintf( '%04d-%02d-01', (int) Request::text( self::GO_YEAR ), (int) Request::text( self::GO_MONTH ) );

		if ( Days::is_day( $first ) ) {
			// Filter was pressed for something else: the days stay.
			return substr( $first, 0, 7 ) === substr( '' !== $day ? $day : Days::today(), 0, 7 ) ? $day : $first;
		}

		$month = Request::text( self::MONTHS );
		$first = substr( $month, 0, 4 ) . '-' . substr( $month, 4 ) . '-01';

		return Days::is_day( $first ) ? $first : $day;
	}

	/**
	 * The days on show.
	 *
	 * @param string $layout self::WEEK or self::MONTH.
	 *
	 * @return Period
	 * @since 1.0.0
	 */
	public static function period( string $layout ): Period {
		return Period::for_day( $layout, self::day() );
	}

	/**
	 * A list's query, narrowed to them, soonest first.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 * @param array<string, mixed> $args   What it is narrowed by already.
	 * @param Period               $period The days.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function query( array $config, array $args, Period $period ): array {
		$calendar = (array) $config['calendar'];
		$column   = (string) ( $calendar['column'] ?? ( is_string( $calendar['start'] ) ? $calendar['start'] : '' ) );
		$bounds   = [ Timestamp::at( $period->from->getTimestamp() ), Timestamp::at( $period->until->getTimestamp() - 1 ) ];
		$args     = [
			'number'  => self::LIMIT,
			'offset'  => 0,
			'orderby' => '' !== $column ? $column : 'id',
			'order'   => 'ASC',
		] + $args;

		if ( is_callable( $calendar['narrow'] ?? null ) ) {
			return (array) call_user_func( $calendar['narrow'], $args, ...$bounds );
		}

		// One clause, not a list of them: see Months::narrow().
		$args[ $column . '_query' ] = [
			'after'     => $bounds[0],
			'before'    => $bounds[1],
			'inclusive' => true,
		];

		$spans = (int) ( $calendar['spans'] ?? 0 );

		if ( $spans > 0 && is_string( $calendar['end'] ?? null ) ) {
			// Begun no longer ago than one can last, and not over by then: the
			// start keeps its bounds, so an index on it is still of use.
			$args[ $column . '_query' ]['after']   = Timestamp::at( $period->from->modify( "-{$spans} days" )->getTimestamp() );
			$args[ $calendar['end'] . '_query' ] = [ 'after' => $bounds[0] ];
		}

		return $args;
	}

	/**
	 * The date clauses among what a source was asked, for one that passes on
	 * only what it knows.
	 *
	 * A clause is an array, and what an address says always arrives as
	 * text, so nobody can write one there.
	 *
	 * @param array<string, mixed> $args What it was asked.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	public static function clauses( array $args ): array {
		return array_filter( $args, static fn( $clause, $key ): bool => is_array( $clause ) && str_ends_with( (string) $key, '_query' ), ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * The page as it is, with something of it changed.
	 *
	 * @param array<string, mixed>  $config  The list's configuration.
	 * @param array<string, string> $changes Arguments; '' takes one away.
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public static function url( array $config, array $changes ): string {
		$args = array_merge( ViewState::from( $config, Request::all(), false ), [ 'day' => self::day() ], $changes );

		// A day asked for is instead of the month the list was filtered by.
		if ( isset( $changes['day'] ) || self::LIST !== ( $args['layout'] ?? self::LIST ) ) {
			unset( $args[ self::MONTHS ] );
		}

		return Tables::page_url( $config, array_filter( $args, static fn( $value ): bool => '' !== $value ) );
	}

	/**
	 * Load its styles, on a list that has one.
	 *
	 * @param string               $id     The list.
	 * @param array<string, mixed> $config Its configuration.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function enqueue( string $id, array $config ): void {
		if ( [] !== self::layouts( $config ) ) {
			Move::enqueue( $id, $config );
			Assets::enqueue_style( Runtime::handle( 'calendar' ), __FILE__, 'css/calendar.css' );
		}
	}

	/**
	 * Where the last one used is kept.
	 *
	 * @param string $id The list.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function meta( string $id ): string {
		return sanitize_key( $id ) . '_layout';
	}
}
