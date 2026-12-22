<?php
/**
 * A week or a month of entries, drawn
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

use DateTimeImmutable;

/**
 * The markup of the two calendars: a heading and a list for each day, which
 * is also how both read on a phone, one day under another.
 *
 * @since 1.0.0
 */
final class Grid {

	/**
	 * How many a day of a month has room for.
	 *
	 * @since 1.0.0
	 */
	private const int ROOM = 4;

	/**
	 * How long one with no end is drawn, in hours, and the least any is: a
	 * line of text high.
	 *
	 * @since 1.0.0
	 */
	private const float LEAST = 0.5;

	/**
	 * The calendar.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 * @param Period               $period The days on show.
	 * @param array<int, mixed>    $rows   The list's rows in them.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function render( array $config, Period $period, array $rows ): string {
		$days = [];

		foreach ( $rows as $row ) {
			$entry = Entry::from( $config, $row );

			if ( null !== $entry ) {
				$days[ $entry->start->format( 'Y-m-d' ) ][] = $entry;
			}
		}

		foreach ( $days as &$entries ) {
			usort( $entries, static fn( Entry $a, Entry $b ): int => $a->start <=> $b->start );
		}

		unset( $entries );

		$html = Calendar::MONTH === $period->layout ? self::month( $config, $period, $days ) : self::week( $config, $period, $days );

		if ( [] === $days ) {
			$html = sprintf( '<p class="sugarcommerce-calendar__none">%s</p>', esc_html( Calendar::MONTH === $period->layout ? __( 'Nothing this month.', 'sugarcommerce' ) : __( 'Nothing this week.', 'sugarcommerce' ) ) ) . $html;
		}

		if ( count( $rows ) >= Calendar::LIMIT ) {
			/* translators: %s: a number of rows. */
			$html .= sprintf( '<p class="description">%s</p>', esc_html( sprintf( __( 'Only the first %s are shown. Filter the list to see the rest.', 'sugarcommerce' ), number_format_i18n( Calendar::LIMIT ) ) ) );
		}

		return $html;
	}

	/**
	 * A week: the hours down the side, and each day's entries at theirs.
	 *
	 * @param array<string, mixed>            $config The list's configuration.
	 * @param Period                          $period The week.
	 * @param array<string, array<int,Entry>> $days   Entries by day.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function week( array $config, Period $period, array $days ): string {
		[ $first, $last ] = self::hours( $config, $days );

		$hours = '';
		$html  = '';

		for ( $hour = $first; $hour < $last; $hour++ ) {
			$hours .= sprintf( '<span>%s</span>', esc_html( (string) wp_date( (string) get_option( 'time_format', 'H:i' ), $period->from->setTime( $hour, 0 )->getTimestamp(), $period->from->getTimezone() ) ) );
		}

		foreach ( $period->days() as $day ) {
			$entries = $days[ $day->format( 'Y-m-d' ) ] ?? [];
			$items   = '';

			foreach ( self::lanes( $entries ) as $i => [ $lane, $lanes ] ) {
				$items .= self::item(
					$entries[ $i ],
					[
						'at'    => $entries[ $i ]->starts() - $first,
						'for'   => max( self::LEAST, $entries[ $i ]->ends() - $entries[ $i ]->starts() ),
						'lane'  => $lane,
						'lanes' => $lanes,
					]
				);
			}

			$html .= self::day( 'div', $day, $items );
		}

		return sprintf( '<div class="sugarcommerce-calendar is-week" style="--hours:%1$d"><div class="sugarcommerce-calendar__hours" aria-hidden="true">%2$s</div>%3$s</div>', $last - $first, $hours, $html );
	}

	/**
	 * A month: a row a week, and in each day the first few of its entries.
	 *
	 * @param array<string, mixed>            $config The list's configuration.
	 * @param Period                          $period The month.
	 * @param array<string, array<int,Entry>> $days   Entries by day.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function month( array $config, Period $period, array $days ): string {
		$head = '';
		$html = '';

		foreach ( $period->days() as $i => $day ) {
			if ( $i < 7 ) {
				$head .= sprintf( '<th scope="col"><span aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span></th>', esc_html( self::say( $day, 'D' ) ), esc_html( self::say( $day, 'l' ) ) );
			}

			$entries = $days[ $day->format( 'Y-m-d' ) ] ?? [];
			$more    = count( $entries ) - self::ROOM;
			$items   = implode( '', array_map( static fn( Entry $entry ): string => self::item( $entry ), $more > 0 ? array_slice( $entries, 0, self::ROOM - 1 ) : $entries ) );

			// "2 more" in place of the last there is room for, never "1 more"
			// where that one would have fitted.
			if ( $more > 0 ) {
				$items .= sprintf(
					'<li class="sugarcommerce-calendar__more"><a href="%1$s">%2$s</a></li>',
					esc_url(
						Calendar::url(
							$config,
							[
								'layout' => Calendar::WEEK,
								'day'    => $day->format( 'Y-m-d' ),
							]
						)
					),
					/* translators: %s: how many more there are that day. */
					esc_html( sprintf( _n( '%s more', '%s more', $more + 1, 'sugarcommerce' ), number_format_i18n( $more + 1 ) ) )
				);
			}

			$html .= ( 0 === $i % 7 ? ( 0 === $i ? '<tr>' : '</tr><tr>' ) : '' ) . self::day( 'td', $day, $items, ! $period->holds( $day ) );
		}

		return sprintf( '<table class="sugarcommerce-calendar is-month"><thead><tr>%1$s</tr></thead><tbody>%2$s</tr></tbody></table>', $head, $html );
	}

	/**
	 * A day: its heading, and its entries.
	 *
	 * @param string            $tag     What it is drawn as.
	 * @param DateTimeImmutable $day     The day.
	 * @param string            $items   Its entries, drawn.
	 * @param bool              $outside Another month's.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function day( string $tag, DateTimeImmutable $day, string $items, bool $outside = false ): string {
		$today   = $day->format( 'Y-m-d' ) === ( new DateTimeImmutable( 'now', $day->getTimezone() ) )->format( 'Y-m-d' );
		$classes = 'sugarcommerce-calendar__day' . ( $today ? ' is-today' : '' ) . ( $outside ? ' is-outside' : '' ) . ( '' === $items ? ' is-empty' : '' );

		return sprintf(
			'<%1$s class="%2$s"><h3 class="sugarcommerce-calendar__date"%3$s><span class="sugarcommerce-calendar__weekday">%4$s</span> <span class="sugarcommerce-calendar__number">%5$s</span></h3>%6$s</%1$s>',
			$tag,
			$classes,
			$today ? ' aria-current="date"' : '',
			esc_html( self::say( $day, 'D' ) ),
			esc_html( self::say( $day, 'j' ) ),
			'' === $items ? '' : '<ol class="sugarcommerce-calendar__items">' . $items . '</ol>'
		);
	}

	/**
	 * An entry. The whole of it opens what its title links to.
	 *
	 * @param Entry                    $entry The entry.
	 * @param array<string, int|float> $place Where it goes on a week.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function item( Entry $entry, array $place = [] ): string {
		$style = '';
		$time  = (string) wp_date( (string) get_option( 'time_format', 'H:i' ), $entry->start->getTimestamp(), $entry->start->getTimezone() );

		foreach ( $place as $name => $value ) {
			// Never a comma for the point, whatever the language.
			$style .= sprintf( '--%1$s:%2$s;', $name, rtrim( rtrim( number_format( (float) $value, 4, '.', '' ), '0' ), '.' ) );
		}

		return sprintf(
			'<li class="sugarcommerce-calendar__item%1$s"%2$s title="%3$s"><time datetime="%4$s">%5$s</time> <span class="sugarcommerce-calendar__title">%6$s</span>%7$s</li>',
			( '' !== $entry->tone ? ' is-' . $entry->tone : '' ) . ( $entry->off ? ' is-off' : '' ) . ( isset( $place['for'] ) && $place['for'] < 0.75 ? ' is-short' : '' ),
			'' !== $style ? ' style="' . esc_attr( $style ) . '"' : '',
			esc_attr( implode( ' · ', array_filter( [ $time, $entry->title, $entry->about ] ) ) ),
			esc_attr( $entry->start->format( 'c' ) ),
			esc_html( $time ),
			$entry->link,
			'' !== $entry->about ? ' <span class="sugarcommerce-calendar__about">' . esc_html( $entry->about ) . '</span>' : ''
		);
	}

	/**
	 * The hours a week shows: the list's own, and more when something is
	 * outside them.
	 *
	 * @param array<string, mixed>            $config The list's configuration.
	 * @param array<string, array<int,Entry>> $days   Entries by day.
	 *
	 * @return array{0: int, 1: int}
	 * @since 1.0.0
	 */
	private static function hours( array $config, array $days ): array {
		$hours   = ( (array) $config['calendar'] )['hours'] ?? [];
		$hours   = array_map( 'intval', array_values( (array) ( is_callable( $hours ) ? $hours() : $hours ) ) );
		$first   = max( 0, min( 23, $hours[0] ?? 8 ) );
		$last    = max( $first + 1, min( 24, $hours[1] ?? 18 ) );
		$entries = array_merge( ...array_values( $days ) );

		foreach ( $entries as $entry ) {
			$first = min( $first, (int) floor( $entry->starts() ) );
			$last  = max( $last, min( 24, (int) ceil( max( $entry->ends(), $entry->starts() + self::LEAST ) ) ) );
		}

		return [ $first, $last ];
	}

	/**
	 * Which of how many side by side each of a day's entries is, so two at
	 * once are both seen.
	 *
	 * @param array<int, Entry> $entries In order.
	 *
	 * @return array<int, array{0: int, 1: int}> The lane and how many.
	 * @since 1.0.0
	 */
	private static function lanes( array $entries ): array {
		$placed = [];
		$group  = [];
		$ends   = [];

		foreach ( $entries as $i => $entry ) {
			$start = $entry->starts();

			// Clear of everything so far: those are settled.
			if ( [] !== $ends && $start >= max( $ends ) ) {
				foreach ( $group as $one ) {
					$placed[ $one ][1] = count( $ends );
				}

				$group = [];
				$ends  = [];
			}

			$lane = 0;

			while ( isset( $ends[ $lane ] ) && $ends[ $lane ] > $start ) {
				++$lane;
			}

			$ends[ $lane ] = max( $entry->ends(), $start + self::LEAST );
			$placed[ $i ]  = [ $lane, 1 ];
			$group[]       = $i;
		}

		foreach ( $group as $one ) {
			$placed[ $one ][1] = count( $ends );
		}

		return $placed;
	}

	/**
	 * Something of a day, in the site's language.
	 *
	 * @param DateTimeImmutable $day    The day.
	 * @param string            $format A date format.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function say( DateTimeImmutable $day, string $format ): string {
		return (string) wp_date( $format, $day->getTimestamp(), $day->getTimezone() );
	}
}
