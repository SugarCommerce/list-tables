<?php
/**
 * The "All dates" filter
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A filter by month, as the Posts list has: "All dates", then every month
 * something on the list was made in, newest first.
 *
 *     'filters' => [
 *         'm' => Months::filter( $wpdb->prefix . 'shop_products', 'date_created' ),
 *     ],
 *
 * and, for rows from Sources\BerlinDB, `'months' => 'date_created'` in the
 * source's options, which turns `m` into the narrowing (narrow()).
 *
 * The value is the month as core writes it, `202612`, under the same
 * `m` core's lists use. Chosen, the list is narrowed with a BerlinDB
 * `{column}_query`: from the month's first moment to its last, in the
 * site's time zone, as UTC -- the column is UTC, as BerlinDB keeps dates.
 *
 * The months themselves are asked of the table once a request: one
 * DISTINCT over the column, shifted into the site's time zone by its
 * offset now. A month either side of a daylight-saving change can be an
 * hour out at its edge, which is a month listed or not, never a row
 * counted in the wrong one: the narrowing itself is exact.
 *
 * @since 1.0.0
 */
final class Months {

	/**
	 * The months found, by table and column, for the request.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $found = [];

	/**
	 * The filter's config, for a list's `filters`.
	 *
	 * @param string $table  The table, with its prefix.
	 * @param string $column The date column, UTC.
	 * @param string $label  What it says with nothing chosen.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function filter( string $table, string $column = 'date_created', string $label = '' ): array {
		return [
			'label'            => '' !== $label ? $label : __( 'All dates', 'sugarcommerce' ),
			'options_callback' => static fn(): array => self::options( $table, $column ),
		];
	}

	/**
	 * A query narrowed to a month: BerlinDB's `{column}_query`, from its
	 * first moment to its last. Unchanged when the value is not a month.
	 *
	 * Asked by Sources\BerlinDB for a list whose source names its
	 * `months` column; another source calls it with what it was handed.
	 *
	 * @param array<string, mixed> $query  The query so far.
	 * @param string               $month  `202612`.
	 * @param string               $column The date column, UTC.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public static function narrow( array $query, string $month, string $column = 'date_created' ): array {
		$bounds = self::bounds( $month );

		if ( null === $bounds ) {
			return $query;
		}

		// One clause, not a list of them: BerlinDB reads a `{column}_query`
		// as the clause itself, and a list inside it as nothing at all.
		$query[ $column . '_query' ] = [
			'after'     => $bounds[0],
			'before'    => $bounds[1],
			'inclusive' => true,
		];

		return $query;
	}

	/**
	 * Every month a table has rows in, newest first.
	 *
	 * @param string $table  The table, with its prefix.
	 * @param string $column The date column, UTC.
	 *
	 * @return array<string, string> `202612` => "December 2026".
	 * @since 1.0.0
	 */
	public static function options( string $table, string $column ): array {
		$key = $table . '.' . $column;

		if ( isset( self::$found[ $key ] ) ) {
			return self::$found[ $key ];
		}

		global $wpdb;

		if ( ! isset( $wpdb ) ) {
			return [];
		}

		$offset = self::zone()->getOffset( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One DISTINCT, kept for the request.
		$months = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT DATE_FORMAT( DATE_ADD( %i, INTERVAL %d SECOND ), '%%Y%%m' ) AS month FROM %i WHERE %i > '1000-01-01' ORDER BY month DESC",
				$column,
				$offset,
				$table,
				$column
			)
		);

		$options = [];

		foreach ( $months as $month ) {
			$label = self::label( (string) $month );

			if ( '' !== $label ) {
				$options[ (string) $month ] = $label;
			}
		}

		self::$found[ $key ] = $options;

		return $options;
	}

	/**
	 * A month's first and last moments, in the site's time zone, as UTC.
	 *
	 * @param string $month `202612`.
	 *
	 * @return array{0: string, 1: string}|null Null when it is not a month.
	 * @since 1.0.0
	 */
	public static function bounds( string $month ): ?array {
		$first = self::first_day( $month );

		if ( null === $first ) {
			return null;
		}

		$utc  = new DateTimeZone( 'UTC' );
		$last = $first->modify( 'first day of next month' )->modify( '-1 second' );

		return [
			$first->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$last->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
		];
	}

	/**
	 * A month as the dropdown says it: "December 2026", in the site's
	 * language.
	 *
	 * @param string $month `202612`.
	 *
	 * @return string Empty when it is not a month.
	 * @since 1.0.0
	 */
	public static function label( string $month ): string {
		$first = self::first_day( $month );

		return null === $first ? '' : (string) wp_date( 'F Y', $first->getTimestamp(), self::zone() );
	}

	/**
	 * Forget the months found. For the tests.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function reset(): void {
		self::$found = [];
	}

	/**
	 * A month's first moment in the site's time zone.
	 *
	 * @param string $month `202612`.
	 *
	 * @return DateTimeImmutable|null
	 * @since 1.0.0
	 */
	private static function first_day( string $month ): ?DateTimeImmutable {
		if ( ! preg_match( '/^(\d{4})(\d{2})$/', $month, $parts ) || (int) $parts[2] < 1 || (int) $parts[2] > 12 ) {
			return null;
		}

		return new DateTimeImmutable( sprintf( '%04d-%02d-01 00:00:00', (int) $parts[1], (int) $parts[2] ), self::zone() );
	}

	/**
	 * The site's time zone.
	 *
	 * @return DateTimeZone
	 * @since 1.0.0
	 */
	private static function zone(): DateTimeZone {
		return function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	}
}
