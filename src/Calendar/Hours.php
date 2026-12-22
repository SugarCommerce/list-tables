<?php
/**
 * Which hours of the day a week shows.
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

use SugarCommerce\ListTables\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * The list's own hours, and more when something is outside them; or the
 * whole day, midnight to midnight, for whoever asks. A link under the week
 * goes from one to the other, and the choice is kept for that person.
 *
 * @since 1.0.0
 */
final class Hours {

	/**
	 * What the link says in the address: `1` for the whole day, `0` for not.
	 *
	 * @since 1.0.0
	 */
	public const string ARG = 'all_hours';

	/**
	 * Whether the whole day is wanted: as the address says, else as this
	 * person last had it.
	 *
	 * @param string $id The list.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function all( string $id ): bool {
		$asked = Request::key( self::ARG );

		return '1' === ( in_array( $asked, [ '0', '1' ], true ) ? $asked : (string) get_user_meta( get_current_user_id(), self::meta( $id ), true ) );
	}

	/**
	 * Keep it for next time, when it was asked for.
	 *
	 * @param string $id The list.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function remember( string $id ): void {
		if ( in_array( Request::key( self::ARG ), [ '0', '1' ], true ) ) {
			// Written only when it is not what is there.
			update_user_meta( get_current_user_id(), self::meta( $id ), Request::key( self::ARG ) );
		}
	}

	/**
	 * The hours a week shows.
	 *
	 * @param array<string, mixed>            $config The list's configuration.
	 * @param array<string, array<int,Entry>> $days   Entries by day.
	 * @param bool                            $all    The whole day.
	 *
	 * @return array{0: int, 1: int} The first, and the one it ends at.
	 * @since 1.0.0
	 */
	public static function shown( array $config, array $days, bool $all ): array {
		if ( $all ) {
			return [ 0, 24 ];
		}

		$hours   = ( (array) $config['calendar'] )['hours'] ?? [];
		$hours   = array_map( 'intval', array_values( (array) ( is_callable( $hours ) ? $hours() : $hours ) ) );
		$first   = max( 0, min( 23, $hours[0] ?? 8 ) );
		$last    = max( $first + 1, min( 24, $hours[1] ?? 18 ) );
		$entries = array_merge( ...array_values( array_map( 'array_values', $days ) ) );

		foreach ( $entries as $entry ) {
			if ( $entry->long || $entry->behind ) {
				continue;
			}

			$first = min( $first, (int) floor( $entry->starts() ) );
			$last  = max( $last, min( 24, (int) ceil( max( $entry->ends(), $entry->starts() + Grid::LEAST ) ) ) );
		}

		return [ $first, $last ];
	}

	/**
	 * The way to the other: the whole day, or back.
	 *
	 * @param array<string, mixed>            $config The list's configuration.
	 * @param array<string, array<int,Entry>> $days   Entries by day.
	 * @param bool                            $all    Whether the whole day is on show.
	 *
	 * @return string Escaped markup; '' when the whole day is on show anyway.
	 * @since 1.0.0
	 */
	public static function link( array $config, array $days, bool $all ): string {
		if ( [ 0, 24 ] === self::shown( $config, $days, false ) ) {
			return '';
		}

		return sprintf(
			'<a class="sugarcommerce-calendar-hours" href="%1$s">%2$s</a>',
			esc_url( Calendar::url( $config, [ self::ARG => $all ? '0' : '1' ] ) ),
			esc_html( $all ? __( 'Show Fewer Hours', 'sugarcommerce' ) : __( 'Show All Hours', 'sugarcommerce' ) )
		);
	}

	/**
	 * Where a person's choice is kept.
	 *
	 * @param string $id The list.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function meta( string $id ): string {
		return $id . '_all_hours';
	}
}
