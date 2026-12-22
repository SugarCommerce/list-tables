<?php
/**
 * The week or month a calendar shows
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

use DateTimeImmutable;
use SugarCommerce\Dates\Calendar as Days;
use SugarCommerce\Dates\Site;

/**
 * Which days are drawn, what the stretch is called, and the ones before and
 * after it. Days are the site's: its time zone, and its first day of the
 * week.
 *
 * @since 1.0.0
 */
final readonly class Period {

	/**
	 * Put one together: see for_day().
	 *
	 * @param string            $layout Calendar::WEEK or Calendar::MONTH.
	 * @param DateTimeImmutable $day    The day asked for, at midnight.
	 * @param DateTimeImmutable $from   The first moment drawn.
	 * @param DateTimeImmutable $until  The first moment not drawn.
	 *
	 * @since 1.0.0
	 */
	private function __construct(
		public string $layout,
		public DateTimeImmutable $day,
		public DateTimeImmutable $from,
		public DateTimeImmutable $until,
	) {}

	/**
	 * The week or month a day is in.
	 *
	 * A month is drawn as whole weeks, so it starts and ends with the days
	 * of its neighbours that share them.
	 *
	 * @param string $layout Calendar::WEEK or Calendar::MONTH.
	 * @param string $day    `2026-12-22`; anything else is today.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function for_day( string $layout, string $day ): self {
		$at = new DateTimeImmutable( Days::is_day( $day ) ? $day : Days::today(), Site::timezone() );

		if ( Calendar::MONTH !== $layout ) {
			$from = self::week_start( $at );

			return new self( Calendar::WEEK, $at, $from, $from->modify( '+7 days' ) );
		}

		$first = $at->modify( 'first day of this month' );

		return new self( $layout, $at, self::week_start( $first ), self::week_start( $first->modify( 'last day of this month' ) )->modify( '+7 days' ) );
	}

	/**
	 * Every day drawn, in order.
	 *
	 * @return array<int, DateTimeImmutable> Each at midnight.
	 * @since 1.0.0
	 */
	public function days(): array {
		$days = [];

		for ( $day = $this->from; $day < $this->until; $day = $day->modify( '+1 day' ) ) {
			$days[] = $day;
		}

		return $days;
	}

	/**
	 * Whether a day is one of the period's own, and not a neighbouring
	 * month's.
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function holds( DateTimeImmutable $day ): bool {
		return Calendar::MONTH !== $this->layout || $day->format( 'Y-m' ) === $this->day->format( 'Y-m' );
	}

	/**
	 * A day in the period before, or after.
	 *
	 * @param int  $by  -1 or 1.
	 * @param bool $far A bigger step: a year from a month, a month from a week.
	 *
	 * @return string `2026-12-22`.
	 * @since 1.0.0
	 */
	public function beside( int $by, bool $far = false ): string {
		if ( Calendar::MONTH !== $this->layout && ! $far ) {
			return $this->day->modify( sprintf( '%+d days', 7 * $by ) )->format( 'Y-m-d' );
		}

		// From the first of the month: a month on from the 31st is not a day
		// of the next month in five of the twelve.
		$first = $this->day->modify( 'first day of this month' );

		return $first->modify( sprintf( Calendar::MONTH === $this->layout && $far ? '%+d years' : '%+d months', $by ) )->format( 'Y-m-d' );
	}

	/**
	 * What it is called: "December 2026", "21–27 December 2026".
	 *
	 * @return string Not escaped.
	 * @since 1.0.0
	 */
	public function label(): string {
		return Calendar::MONTH === $this->layout
			? (string) wp_date( 'F Y', $this->day->getTimestamp(), $this->day->getTimezone() )
			: Site::span( $this->from, $this->until->modify( '-1 day' ), true, [ 'month' => 'F' ] );
	}

	/**
	 * The first day of the week a day is in.
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return DateTimeImmutable
	 * @since 1.0.0
	 */
	private static function week_start( DateTimeImmutable $day ): DateTimeImmutable {
		return $day->modify( sprintf( '-%d days', ( (int) $day->format( 'w' ) - Site::week_starts() + 7 ) % 7 ) );
	}
}
