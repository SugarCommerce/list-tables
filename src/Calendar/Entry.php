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
 * a row by the list's `calendar` settings (Calendar), or from what its `also`
 * gave. One that lasts past midnight is drawn on each of its days: on().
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
	 * Put one together: see from() and made().
	 *
	 * @param DateTimeImmutable $start  In the site's time zone.
	 * @param DateTimeImmutable $end    As $start, for one with no end.
	 * @param string            $title  Plain text.
	 * @param string            $about  A second line, plain text; '' for none.
	 * @param string            $link   The title as markup, linked.
	 * @param string            $tone   One of TONES, or ''.
	 * @param bool              $off    No longer happening.
	 * @param bool              $behind Drawn behind the rest: time nothing can be put in.
	 * @param bool              $long   Lasts a day or more.
	 * @param bool              $before Began on a day before the one it is drawn on.
	 * @param bool              $after  Goes on past the end of it.
	 * @param string            $color  A colour of its own, or ''.
	 * @param string            $key    What that colour stands for, plain text.
	 * @param bool              $quiet  Not settled yet.
	 * @param int               $moves  The row dragging it moves; nought for none.
	 * @param string            $from   When the whole of it starts, on the site's clock: `2026-12-22T14:30`.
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
		public bool $behind = false,
		public bool $long = false,
		public bool $before = false,
		public bool $after = false,
		public string $color = '',
		public string $key = '',
		public bool $quiet = false,
		public int $moves = 0,
		public string $from = '',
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

		$end = null !== $end && $end > $start ? $end : $start;

		return new self(
			$start,
			$end,
			$title,
			(string) self::read( $calendar['about'] ?? '', $row ),
			self::link( $config, $row, $title ),
			in_array( $tone, self::TONES, true ) ? $tone : '',
			(bool) self::read( $calendar['off'] ?? '', $row ),
			long: self::is_long( $start, $end ),
			color: Palette::clean( self::read( $calendar['color'] ?? '', $row ) ),
			key: (string) self::read( $calendar['key'] ?? '', $row ),
			quiet: (bool) self::read( $calendar['quiet'] ?? '', $row ),
			moves: Move::id( $config, $row ),
			from: $start->format( 'Y-m-d\TH:i' )
		);
	}

	/**
	 * Something that is no row of the list, as the list's `also` gave it.
	 *
	 * @param array<string, mixed> $item `start`, `end`, `title`, `about`, `tone` and
	 *                                   `off`; `color`, `key` and `quiet`; `url`, or `flyout` and `id`, for where
	 *                                   it leads; `behind`.
	 *
	 * @return self|null Null for one with no time to draw it at.
	 * @since 1.0.0
	 */
	public static function made( array $item ): ?self {
		$start = self::moment( $item['start'] ?? '' );

		if ( null === $start ) {
			return null;
		}

		$end   = self::moment( $item['end'] ?? '' );
		$end   = null !== $end && $end > $start ? $end : $start;
		$title = (string) ( $item['title'] ?? '' );
		$tone  = (string) ( $item['tone'] ?? '' );
		$link  = FlyoutLink::get( (string) ( $item['flyout'] ?? '' ), (int) ( $item['id'] ?? 0 ), $title );

		if ( '' === $link ) {
			$link = self::anchor( (string) ( $item['url'] ?? '' ), $title );
		}

		return new self(
			$start,
			$end,
			$title,
			(string) ( $item['about'] ?? '' ),
			$link,
			in_array( $tone, self::TONES, true ) ? $tone : '',
			! empty( $item['off'] ),
			! empty( $item['behind'] ),
			self::is_long( $start, $end ),
			color: Palette::clean( $item['color'] ?? '' ),
			key: (string) ( $item['key'] ?? '' ),
			quiet: ! empty( $item['quiet'] )
		);
	}

	/**
	 * The part of it on one day, or null when none of it is.
	 *
	 * @param DateTimeImmutable $day The day's first moment.
	 *
	 * @return self|null
	 * @since 1.0.0
	 */
	public function on( DateTimeImmutable $day ): ?self {
		$next = $day->modify( '+1 day' );

		// One with no end is only where it starts, midnight included.
		if ( $this->start >= $next || ( $this->end <= $day && $this->start < $day ) ) {
			return null;
		}

		$before = $this->start < $day;
		$after  = $this->end > $next;

		return new self( $before ? $day : $this->start, $after ? $next : $this->end, $this->title, $this->about, $this->link, $this->tone, $this->off, $this->behind, $this->long, $before, $after, $this->color, $this->key, $this->quiet, $this->moves, $this->from );
	}

	/**
	 * Whether it lasts a day or more, and so has no hour of its own.
	 *
	 * @param DateTimeImmutable $start Its start.
	 * @param DateTimeImmutable $end   Its end.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_long( DateTimeImmutable $start, DateTimeImmutable $end ): bool {
		// By the calendar, so a day the clocks change on is a day.
		return $end >= $start->modify( '+1 day' );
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

		return self::anchor( $link, $title );
	}

	/**
	 * A title, linked where there is somewhere to go.
	 *
	 * @param string $url   The address; '' for none.
	 * @param string $title What it says.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	private static function anchor( string $url, string $title ): string {
		return '' !== $url ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html( $title ) ) : esc_html( $title );
	}
}
