<?php
/**
 * The bar over a calendar.
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * What a list's own bar has, for days in place of pages: the month and the
 * year to go to, where a list has "All dates"; the way to the days either
 * side, where it has its page numbers; and which way it is looked at, at
 * the far end, as the Media Library has its list and its grid.
 *
 * All in core's own classes, so it looks as the list beside it does.
 *
 * @since 1.0.0
 */
final class Bar {

	/**
	 * How many years either side of the one on show are offered.
	 *
	 * @since 1.0.0
	 */
	private const int YEARS = 5;

	/**
	 * The month and the year, for the list's Filter button to go to.
	 *
	 * @param Period $period The days on show.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function jump( Period $period ): string {
		$months = [];
		$years  = [];
		$year   = (int) $period->day->format( 'Y' );
		$now    = (int) Period::for_day( $period->layout, '' )->day->format( 'Y' );

		for ( $month = 1; $month <= 12; $month++ ) {
			$day = $period->day->setDate( $year, $month, 1 );

			$months[ $month ] = (string) wp_date( 'F', $day->getTimestamp(), $day->getTimezone() );
		}

		foreach ( range( min( $year, $now ) - self::YEARS, max( $year, $now ) + self::YEARS ) as $one ) {
			$years[ $one ] = (string) $one;
		}

		return self::select( Calendar::GO_MONTH, __( 'Month', 'sugarcommerce' ), $months, (int) $period->day->format( 'n' ) )
			. self::select( Calendar::GO_YEAR, __( 'Year', 'sugarcommerce' ), $years, $year );
	}

	/**
	 * Which days are on show and the way to those either side, where a list
	 * has its page numbers: one on, and a bigger step.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 * @param Period               $period The days.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function pager( array $config, Period $period ): string {
		$month = Calendar::MONTH === $period->layout;
		$words = $month
			? [ __( 'Previous year', 'sugarcommerce' ), __( 'Previous month', 'sugarcommerce' ), __( 'Next month', 'sugarcommerce' ), __( 'Next year', 'sugarcommerce' ) ]
			: [ __( 'Previous month', 'sugarcommerce' ), __( 'Previous week', 'sugarcommerce' ), __( 'Next week', 'sugarcommerce' ), __( 'Next month', 'sugarcommerce' ) ];
		$step  = static fn( string $day, string $label, string $arrow ): string => sprintf(
			'<a class="button" href="%1$s"><span class="screen-reader-text">%2$s</span><span aria-hidden="true">%3$s</span></a>',
			esc_url( Calendar::url( $config, [ 'day' => $day ] ) ),
			esc_html( $label ),
			$arrow
		);

		// The month and the year are said by their own boxes.
		return sprintf(
			'<div class="tablenav-pages sugarcommerce-calendar-pager"><h2 class="%1$s">%2$s</h2> <span class="pagination-links">%3$s</span></div>',
			$month ? 'screen-reader-text' : 'sugarcommerce-calendar-pager__label',
			esc_html( $period->label() ),
			implode(
				' ',
				[
					$step( $period->beside( -1, true ), $words[0], '&laquo;' ),
					$step( $period->beside( -1 ), $words[1], '&lsaquo;' ),
					sprintf( '<a class="button sugarcommerce-calendar-pager__today" href="%1$s">%2$s</a>', esc_url( Calendar::url( $config, [ 'day' => '' ] ) ), esc_html__( 'Today', 'sugarcommerce' ) ),
					$step( $period->beside( 1 ), $words[2], '&rsaquo;' ),
					$step( $period->beside( 1, true ), $words[3], '&raquo;' ),
				]
			)
		);
	}

	/**
	 * A list, a week or a month, each keeping what the list is narrowed to.
	 *
	 * @param array<string, mixed> $config  The list's configuration.
	 * @param string               $current The one on show.
	 *
	 * @return string Escaped markup; '' for a list with no calendar.
	 * @since 1.0.0
	 */
	public static function switcher( array $config, string $current ): string {
		$html = '';

		foreach ( Calendar::layouts( $config ) as $layout => $label ) {
			$html .= sprintf(
				'<a href="%1$s" class="view-%2$s%3$s" title="%4$s"%5$s><span class="screen-reader-text">%4$s</span></a>',
				esc_url( Calendar::url( $config, [ 'layout' => $layout ] ) ),
				esc_attr( $layout ),
				$layout === $current ? ' current' : '',
				esc_attr( $label ),
				$layout === $current ? ' aria-current="true"' : ''
			);
		}

		return '' === $html ? '' : sprintf(
			'<div class="view-switch sugarcommerce-calendar-layouts" role="group" aria-label="%1$s">%2$s</div>',
			esc_attr__( 'Show as', 'sugarcommerce' ),
			$html
		);
	}

	/**
	 * A box to choose from.
	 *
	 * @param string             $name    Its name.
	 * @param string             $label   What it is.
	 * @param array<int, string> $options The choices.
	 * @param int                $chosen  The one chosen.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function select( string $name, string $label, array $options, int $chosen ): string {
		$html = '';

		foreach ( $options as $value => $words ) {
			$html .= sprintf( '<option value="%1$d"%2$s>%3$s</option>', $value, $value === $chosen ? ' selected' : '', esc_html( $words ) );
		}

		return sprintf( '<label class="screen-reader-text" for="%1$s">%2$s</label><select name="%1$s" id="%1$s">%3$s</select>', esc_attr( $name ), esc_html( $label ), $html );
	}
}
