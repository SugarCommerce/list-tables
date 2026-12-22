<?php
/**
 * A calendar's entries, dragged to another time.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Calendar;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Dates\Clock;
use SugarCommerce\ListTables\ActionNotice;
use SugarCommerce\ListTables\Calendar\Move;
use SugarCommerce\ListTables\Tables;
use WP_Error;

/**
 * Who may, which, and what is said.
 */
final class MoveTest extends TestCase {

	/**
	 * What `get_items` was asked, last.
	 *
	 * @var array<string, mixed>
	 */
	private array $asked = [];

	/**
	 * Tuesday 22 December 2026, and nothing asked for.
	 */
	protected function setUp(): void {
		rt_reset_globals();

		$_GET     = [ 'page' => 'shop-visits' ];
		$_REQUEST = [];

		$GLOBALS['rt_user_id'] = 5;

		Clock::freeze( '2026-12-22 10:00:00' );
	}

	/**
	 * Back to now.
	 */
	protected function tearDown(): void {
		Clock::reset();

		$_GET = [];
	}

	/**
	 * A row.
	 *
	 * @param int    $id    Its id.
	 * @param string $start UTC.
	 * @param string $end   UTC.
	 * @param string $name  What it is called.
	 * @param string $state Its status.
	 *
	 * @return object
	 */
	private static function visit( int $id, string $start, string $end, string $name, string $state = 'booked' ): object {
		return (object) [
			'id'         => $id,
			'date_start' => $start,
			'date_end'   => $end,
			'name'       => $name,
			'status'     => $state,
		];
	}

	/**
	 * The list, drawn.
	 *
	 * @param array<int, object>    $rows     Its rows.
	 * @param array<string, mixed>  $calendar More of its `calendar`.
	 * @param array<string, string> $get      The address.
	 *
	 * @return string
	 */
	private function draw( array $rows, array $calendar = [], array $get = [] ): string {
		$_GET = array_merge( $_GET, $get );

		Tables::register(
			'shop_visits',
			[
				'menu_slug' => 'shop-visits',
				'labels'    => [ 'title' => 'Visits' ],
				'columns'   => [ 'name' => 'Name' ],
				'views'     => [
					'all'    => 'All',
					'booked' => 'Booked',
				],
				'filters'   => [
					'm'    => [ 'options' => [ '202701' => 'January 2027' ] ],
					'room' => [ 'options' => [ 'a' => 'Room A' ] ],
				],
				'callbacks' => [
					'get_items'  => function ( array $args ) use ( $rows ): array {
						$this->asked = $args;

						return $rows;
					},
					'get_item'   => static fn( int $id ): ?object => array_column( $rows, null, 'id' )[ $id ] ?? null,
					'get_counts' => static fn(): array => [
						'total'  => 9,
						'booked' => 9,
					],
				],
				'calendar'  => $calendar + [
					'start' => 'date_start',
					'end'   => 'date_end',
				],
			]
		);

		ob_start();
		Tables::render_table( 'shop_visits' );

		return (string) ob_get_clean();
	}

	/**
	 * A list whose visits move, but not one called off.
	 *
	 * @param mixed $answer What saving answers.
	 *
	 * @return string The week.
	 */
	private function week( mixed $answer = true ): string {
		return $this->draw(
			[
				self::visit( 1, '2026-12-22 14:30:00', '2026-12-22 15:30:00', 'Ana' ),
				self::visit( 2, '2026-12-23 09:00:00', '2026-12-23 10:00:00', 'Ben', 'cancelled' ),
			],
			[
				'move' => [
					'save' => function ( int $id, DateTimeImmutable $start ) use ( $answer ): mixed {
						$this->asked = [ $id, $start->format( 'c' ) ];

						return $answer;
					},
					'can'  => static fn( object $row ): bool => 'booked' === $row->status,
					'capability' => 'move_visits',
					'note' => 'Ana is told.',
				],
			],
			[ 'layout' => 'week' ]
		);
	}

	/**
	 * Only one that can be is marked, with when it starts on the site's clock.
	 */
	public function test_only_what_can_move_says_so(): void {
		$GLOBALS['rt_options']['timezone']        = 'America/New_York';
		$GLOBALS['rt_options']['timezone_string'] = 'America/New_York';

		$html = $this->week();

		$this->assertSame( 1, substr_count( $html, 'data-moves=' ) );
		$this->assertStringContainsString( 'data-moves="1" data-from="2026-12-22T09:30"', $html );
	}

	/**
	 * Whoever may not has nothing to drag, no script, and a route that refuses.
	 */
	public function test_who_may_not_cannot(): void {
		$GLOBALS['rt_caps'] = [ 'manage_options' ];

		$this->assertStringNotContainsString( 'data-moves', $this->week() );

		do_action( 'rest_api_init' );

		$route = array_find( $GLOBALS['rt_routes'], static fn( array $args, string $name ): bool => str_contains( $name, '/shop_visits/move/' ) );

		$this->assertSame( 'POST', $route['methods'] );
		$this->assertFalse( $route['permission_callback']() );

		$GLOBALS['rt_caps'][] = 'move_visits';

		$this->assertTrue( $route['permission_callback']() );
	}

	/**
	 * It is saved at the site's time, and what was said is kept for the list.
	 */
	public function test_it_is_saved_and_said(): void {
		$this->week( 'Ana was moved.' );

		$said = Move::save( 'shop_visits', 1, '2026-12-24T16:15' );

		$this->assertSame( [ 1, '2026-12-24T16:15:00+00:00' ], $this->asked );
		$this->assertSame(
			[
				'type'    => 'success',
				'message' => 'Ana was moved.',
			],
			ActionNotice::take( $said->get_data()['notice'] )
		);
	}

	/**
	 * What cannot be is not, and says why.
	 */
	public function test_what_cannot_be_is_not(): void {
		$this->week( new WP_Error( 'taken', 'Someone has that time.' ) );

		$this->assertSame( 'Someone has that time.', Move::save( 'shop_visits', 1, '2026-12-24T16:15' )->get_error_message() );

		$this->asked = [];

		// Called off; not there; not a day; not a time.
		foreach ( [ [ 2, '2026-12-24T16:15' ], [ 9, '2026-12-24T16:15' ], [ 1, '2026-02-31T16:15' ], [ 1, 'soon' ] ] as [ $id, $start ] ) {
			$this->assertInstanceOf( WP_Error::class, Move::save( 'shop_visits', $id, $start ) );
		}

		$this->assertSame( [], $this->asked );
	}
}
