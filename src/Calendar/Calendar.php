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
 *              `id`. With `behind` it is drawn behind the rest: time off.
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

		if ( [] !== self::layouts( $config ) && Days::is_day( Request::text( 'day' ) ) ) {
			$args['day'] = Request::text( 'day' );
		}

		return $args;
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
		return Period::for_day( $layout, Request::text( 'day' ) );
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
	 * List | Week | Month, each keeping what the list is narrowed to.
	 *
	 * @param array<string, mixed> $config  The list's configuration.
	 * @param string               $current The one on show.
	 *
	 * @return string Markup; '' for a list with no calendar.
	 * @since 1.0.0
	 */
	public static function switcher( array $config, string $current ): string {
		$html = '';

		foreach ( self::layouts( $config ) as $layout => $label ) {
			$html .= sprintf(
				'<a href="%1$s" class="button%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $config, [ 'layout' => $layout ] ) ),
				$layout === $current ? ' active' : '',
				$layout === $current ? ' aria-current="true"' : '',
				esc_html( $label )
			);
		}

		return '' === $html ? '' : sprintf(
			'<div class="alignleft sugarcommerce-calendar-layouts button-group" role="group" aria-label="%1$s">%2$s</div>',
			esc_attr__( 'Show as', 'sugarcommerce' ),
			$html
		);
	}

	/**
	 * Which days are on show and the way to the ones either side, where a
	 * list has its page numbers.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 * @param Period               $period The days.
	 *
	 * @return string Markup.
	 * @since 1.0.0
	 */
	public static function pager( array $config, Period $period ): string {
		$month = self::MONTH === $period->layout;
		$step  = static fn( int $by, string $label, string $arrow ): string => sprintf(
			'<a href="%1$s" class="button" aria-label="%2$s"><span aria-hidden="true">%3$s</span></a>',
			esc_url( self::url( $config, [ 'day' => $period->beside( $by ) ] ) ),
			esc_attr( $label ),
			$arrow
		);

		return sprintf(
			'<div class="sugarcommerce-calendar-pager"><h2 class="sugarcommerce-calendar-pager__label">%1$s</h2><a href="%2$s" class="button">%3$s</a><span class="button-group">%4$s%5$s</span></div>',
			esc_html( $period->label() ),
			esc_url( self::url( $config, [ 'day' => '' ] ) ),
			esc_html__( 'Today', 'sugarcommerce' ),
			$step( -1, $month ? __( 'Previous month', 'sugarcommerce' ) : __( 'Previous week', 'sugarcommerce' ), '&lsaquo;' ),
			$step( 1, $month ? __( 'Next month', 'sugarcommerce' ) : __( 'Next week', 'sugarcommerce' ), '&rsaquo;' )
		);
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
		$args = array_merge( ViewState::from( $config, Request::all(), false ), $changes );

		return Tables::page_url( $config, array_filter( $args, static fn( $value ): bool => '' !== $value ) );
	}

	/**
	 * Load its styles, on a list that has one.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function enqueue( array $config ): void {
		if ( [] !== self::layouts( $config ) ) {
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
