<?php
/**
 * The "All dates" filter.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Query;

use PHPUnit\Framework\TestCase;
use SugarCommerce\ListTables\Months;

/**
 * Months a table has rows in, newest first; a month chosen narrows the
 * list to its first and last moments in the site's time zone, as UTC.
 */
final class MonthsTest extends TestCase {

	protected function setUp(): void {
		rt_reset_globals();
		Months::reset();

		$GLOBALS['wpdb'] = new class() {

			/**
			 * What was asked.
			 *
			 * @var array<int, array{0: string, 1: array}>
			 */
			public array $asked = [];

			/**
			 * Keep the query and its values together.
			 *
			 * @param string $sql     The query.
			 * @param mixed  ...$args Its values.
			 *
			 * @return array{0: string, 1: array}
			 */
			public function prepare( $sql, ...$args ) {
				return [ $sql, $args ];
			}

			/**
			 * The months, as MySQL would give them.
			 *
			 * @param array{0: string, 1: array} $query The prepared query.
			 *
			 * @return array<int, string>
			 */
			public function get_col( $query ) {
				$this->asked[] = $query;

				return [ '202612', '202611', '202401', 'nonsense' ];
			}
		};
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
	}

	public function test_the_months_are_listed_newest_first_once_a_request(): void {
		$options = Months::options( 'wp_shop_products', 'date_created' );

		$this->assertSame(
			[
				'202612' => 'December 2026',
				'202611' => 'November 2026',
				'202401' => 'January 2024',
			],
			$options,
			'Something that is not a month is left out.'
		);

		Months::options( 'wp_shop_products', 'date_created' );

		$this->assertCount( 1, $GLOBALS['wpdb']->asked, 'Asked once.' );

		[ $sql, $values ] = $GLOBALS['wpdb']->asked[0];

		$this->assertStringContainsString( 'SELECT DISTINCT', $sql );
		$this->assertStringContainsString( 'ORDER BY month DESC', $sql );
		$this->assertSame( [ 'date_created', 0, 'wp_shop_products', 'date_created' ], $values, 'UTC: no shift.' );
	}

	public function test_the_months_are_shifted_into_the_sites_time_zone(): void {
		$GLOBALS['rt_options']['timezone'] = 'Asia/Bangkok';

		Months::options( 'wp_shop_products', 'date_created' );

		$this->assertSame( 7 * 3600, $GLOBALS['wpdb']->asked[0][1][1] );
	}

	public function test_a_month_is_its_first_and_last_moments_as_utc(): void {
		$this->assertSame( [ '2026-12-01 00:00:00', '2026-12-31 23:59:59' ], Months::bounds( '202612' ) );
		$this->assertSame( [ '2024-02-01 00:00:00', '2024-02-29 23:59:59' ], Months::bounds( '202402' ), 'A leap year.' );

		// Seven hours ahead of UTC: the month starts the evening before.
		$GLOBALS['rt_options']['timezone'] = 'Asia/Bangkok';

		$this->assertSame( [ '2026-11-30 17:00:00', '2026-12-31 16:59:59' ], Months::bounds( '202612' ) );

		$this->assertNull( Months::bounds( '202613' ) );
		$this->assertNull( Months::bounds( '2026-12' ) );
		$this->assertNull( Months::bounds( '' ) );
	}

	public function test_the_filter_says_all_dates_and_a_month_narrows_the_query(): void {
		$filter = Months::filter( 'wp_shop_products', 'date_created' );

		$this->assertSame( 'All dates', $filter['label'] );
		$this->assertArrayHasKey( '202612', ( $filter['options_callback'] )() );

		$this->assertSame(
			[
				'status'             => 'active',
				'date_created_query' => [
					'after'     => '2026-12-01 00:00:00',
					'before'    => '2026-12-31 23:59:59',
					'inclusive' => true,
				],
			],
			Months::narrow( [ 'status' => 'active' ], '202612' )
		);

		$this->assertSame( [], Months::narrow( [], 'drop table' ), 'Not a month: nothing narrowed.' );
	}

	public function test_the_berlindb_source_narrows_by_m_when_told_the_column(): void {
		$args = [
			'm'      => '202612',
			'number' => 20,
		];

		$this->assertArrayHasKey( 'date_created_query', \SugarCommerce\ListTables\Sources\BerlinDB::query_args( $args, [ 'months' => 'date_created' ] ) );
		$this->assertArrayNotHasKey( 'date_created_query', \SugarCommerce\ListTables\Sources\BerlinDB::query_args( $args, [] ), 'Only when asked.' );
	}
}
