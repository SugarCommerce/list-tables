<?php
/**
 * One row, as a calendar draws it
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

use DateTimeImmutable;
use DateTimeInterface;
use SugarCommerce\Dates\Site;
use SugarCommerce\ListTables\Support\FlyoutLink;
use SugarCommerce\ListTables\Support\Row;

/**
 * When it is, what it says, how it is coloured and where it leads, read from
 * a row by the list's `calendar` settings (Calendar).
 *
 * @since 1.0.0
 */
final readonly class Entry {

	/**
	 * The colours one can be: sugarcommerce/status-badge's.
	 *
	 * @since 1.0.0
	 */
	private const array TONES = [ 'success', 'warning', 'danger', 'info' ];

	/**
	 * Put one together: see from().
	 *
	 * @param DateTimeImmutable $start In the site's time zone.
	 * @param DateTimeImmutable $end   As $start, for one with no end.
	 * @param string            $title Plain text.
	 * @param string            $about A second line, plain text; '' for none.
	 * @param string            $link  The title as markup, linked.
	 * @param string            $tone  One of TONES, or ''.
	 * @param bool              $off   No longer happening.
	 *
	 * @since 1.0.0
	 */
	private function __construct(
		public DateTimeImmutable $start,
		public DateTimeImmutable $end,
		public string $title,
		public string $about,
		public string $link,
		public string $tone,
		public bool $off,
	) {}

	/**
	 * A row as an entry.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 * @param mixed                $row    The row.
	 *
	 * @return self|null Null for a row with no time to draw it at.
	 * @since 1.0.0
	 */
	public static function from( array $config, mixed $row ): ?self {
		$calendar = (array) $config['calendar'];
		$start    = self::moment( self::read( $calendar['start'] ?? '', $row ) );

		if ( null === $start ) {
			return null;
		}

		$end   = self::moment( self::read( $calendar['end'] ?? '', $row ) );
		$title = (string) self::read( $calendar['title'] ?? $config['primary_column'], $row );
		$tone  = (string) self::read( $calendar['tone'] ?? '', $row );

		return new self(
			$start,
			null !== $end && $end > $start ? $end : $start,
			$title,
			(string) self::read( $calendar['about'] ?? '', $row ),
			self::link( $config, $row, $title ),
			in_array( $tone, self::TONES, true ) ? $tone : '',
			(bool) self::read( $calendar['off'] ?? '', $row )
		);
	}

	/**
	 * Hours from midnight to its start: 14.5 for half past two.
	 *
	 * By the clock on the wall, which is what the hours beside it say, so a
	 * day the clocks change on has 24 of them too.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function starts(): float {
		return self::hours( $this->start );
	}

	/**
	 * Hours from midnight to its end, no later than the end of its day.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public function ends(): float {
		return $this->end->format( 'Y-m-d' ) === $this->start->format( 'Y-m-d' ) ? max( self::hours( $this->end ), $this->starts() ) : 24.0;
	}

	/**
	 * What of a row a setting names: a callable given it, or a column.
	 *
	 * @param mixed $setting The setting.
	 * @param mixed $row     The row.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	private static function read( mixed $setting, mixed $row ): mixed {
		if ( ! is_string( $setting ) && is_callable( $setting ) ) {
			return $setting( $row );
		}

		return is_string( $setting ) && '' !== $setting ? Row::get( $row, $setting, '' ) : '';
	}

	/**
	 * A stored UTC date, or a date object, in the site's time zone.
	 *
	 * @param mixed $value What the row held.
	 *
	 * @return DateTimeImmutable|null
	 * @since 1.0.0
	 */
	private static function moment( mixed $value ): ?DateTimeImmutable {
		return $value instanceof DateTimeInterface
			? DateTimeImmutable::createFromInterface( $value )->setTimezone( Site::timezone() )
			: Site::local( (string) $value );
	}

	/**
	 * A time of day in hours.
	 *
	 * @param DateTimeImmutable $at The moment.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	private static function hours( DateTimeImmutable $at ): float {
		return (int) $at->format( 'G' ) + (int) $at->format( 'i' ) / 60;
	}

	/**
	 * The title, linked as a column's is: to one of the list's panels, or to
	 * the address a callable gives.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 * @param mixed                $row    The row.
	 * @param string               $title  What it says.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	private static function link( array $config, mixed $row, string $title ): string {
		$link   = ( (array) $config['calendar'] )['link'] ?? 'edit_flyout';
		$link   = is_string( $link ) ? $link : (string) self::read( $link, $row );
		$flyout = (string) ( $config['flyouts'][ str_replace( '_flyout', '', $link ) ] ?? '' );

		if ( str_ends_with( $link, '_flyout' ) ) {
			$opens = FlyoutLink::get( $flyout, Row::id( $row ), $title );

			return '' !== $opens ? $opens : esc_html( $title );
		}

		return '' !== $link ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $title ) ) : esc_html( $title );
	}
}
