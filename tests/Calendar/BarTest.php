<?php
/**
 * The bar over a calendar, and what its colours are.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Calendar;

use PHPUnit\Framework\TestCase;
use RT_Redirected;
use SugarCommerce\Dates\Clock;
use SugarCommerce\ListTables\Calendar\Calendar;
use SugarCommerce\ListTables\Calendar\Palette;
use SugarCommerce\ListTables\Tables;

/**
 * Going to other days, and telling entries apart.
 */
final class BarTest extends TestCase {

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
	 * A month and a year are where a list has "All dates", set to what is on show.
	 */
	public function test_the_month_and_year_stand_in_for_all_dates(): void {
		$list = $this->draw( [] );
		$week = $this->draw( [], [], [ 'layout' => 'week' ] );

		$this->assertStringContainsString( 'name="m"', $list );
		$this->assertStringNotContainsString( 'name="calendar_month"', $list );

		$this->assertStringNotContainsString( 'name="m"', $week );
		$this->assertStringContainsString( '<option value="12" selected>', $week );
		$this->assertStringContainsString( '<option value="2026" selected>2026</option>', $week );
		$this->assertStringContainsString( '<option value="2031">2031</option></select>', $week );
	}

	/**
	 * Another month goes to the first of it; the same one leaves the days alone.
	 */
	public function test_the_boxes_go_to_their_month(): void {
		$_GET += [
			'day'            => '2026-12-28',
			'calendar_month' => '3',
			'calendar_year'  => '2027',
		];

		$this->assertSame( '2027-03-01', Calendar::day() );

		$_GET['calendar_month'] = '12';
		$_GET['calendar_year']  = '2026';

		$this->assertSame( '2026-12-28', Calendar::day() );

		unset( $_GET['day'] );

		$this->assertSame( '', Calendar::day(), 'This month, with no day: today.' );
	}

	/**
	 * Filter ends in a tidy address, and that says the month chosen.
	 */
	public function test_filter_goes_to_the_month_chosen(): void {
		$_GET += [
			'day'            => '2026-12-28',
			'calendar_month' => '3',
			'calendar_year'  => '2027',
			'room'           => 'a',
			'filter_action'  => 'Filter',
		];

		$this->draw( [], [], [ 'layout' => 'week' ] );

		try {
			Tables::process_early_actions();
		} catch ( RT_Redirected ) {
			$this->assertStringContainsString( 'layout=week&day=2027-03-01', $GLOBALS['rt_redirect'] );
			$this->assertStringContainsString( 'room=a', $GLOBALS['rt_redirect'] );
			$this->assertStringNotContainsString( 'calendar_month', $GLOBALS['rt_redirect'] );

			return;
		}

		$this->fail( 'It went nowhere.' );
	}

	/**
	 * From a list filtered by a month the calendar opens on it, asks for no
	 * month besides, and Today is today.
	 */
	public function test_a_month_filtered_by_is_the_one_it_opens_on(): void {
		$list = $this->draw( [], [], [ 'm' => '202701' ] );

		$this->assertMatchesRegularExpression( '/href="[^"]*day=2027-01-01[^"]*layout=month[^"]*" class="view-month"|href="[^"]*layout=month[^"]*day=2027-01-01[^"]*" class="view-month"/', $list );

		$month = $this->draw( [], [], [ 'layout' => 'month' ] );

		$this->assertStringContainsString( 'January 2027', $month );
		$this->assertArrayNotHasKey( 'm', $this->asked );

		unset( $_GET['layout'] );

		$this->assertSame( 0, preg_match( '/[?&;]m=/', Calendar::url( Tables::get_table( 'shop_visits' ), [ 'day' => '' ] ) ) );
	}

	/**
	 * One in a colour of its own, and what each colour is, once, by name.
	 */
	public function test_each_colour_is_said_once(): void {
		$html = $this->draw(
			[
				self::visit( 1, '2026-12-22 09:00:00', '2026-12-22 10:00:00', 'Ana', 'yoga' ),
				self::visit( 2, '2026-12-23 09:00:00', '2026-12-23 10:00:00', 'Ben', 'yoga' ),
				self::visit( 3, '2026-12-24 09:00:00', '2026-12-24 10:00:00', 'Cat', 'loft & barn' ),
				self::visit( 4, '2026-12-24 11:00:00', '2026-12-24 12:00:00', 'Dee', 'nonsense' ),
			],
			[
				'color' => static fn( object $row ): string => [
					'yoga'        => '#16975a',
					'loft & barn' => '#2374d8',
				][ $row->status ] ?? 'red;position:fixed',
				'key'   => 'status',
				'quiet' => static fn( object $row ): bool => 2 === $row->id,
			],
			[ 'layout' => 'week' ]
		);

		$this->assertStringContainsString( 'has-color" style="--color:#16975a;--at:1;', $html );
		$this->assertStringContainsString( 'has-color is-quiet"', $html );
		$this->assertStringNotContainsString( 'position:fixed', $html );
		$this->assertStringContainsString( '<ul class="sugarcommerce-calendar-key" aria-label="Colours"><li style="--color:#2374d8">loft &amp; barn</li><li style="--color:#16975a">yoga</li></ul>', $html );
	}

	/**
	 * With no colours there is nothing to explain.
	 */
	public function test_no_colours_no_key(): void {
		$this->assertStringNotContainsString( 'sugarcommerce-calendar-key', $this->draw( [ self::visit( 1, '2026-12-22 09:00:00', '', 'Ana' ) ], [], [ 'layout' => 'week' ] ) );
	}

	/**
	 * The palette goes round again, and takes nothing that is not a colour.
	 */
	public function test_the_palette_goes_round(): void {
		$this->assertSame( Palette::pick( 0 ), Palette::pick( count( Palette::COLORS ) ) );
		$this->assertSame( count( Palette::COLORS ), count( array_unique( Palette::COLORS ) ) );
		$this->assertSame( [ '#2374d8', '', '' ], array_map( Palette::clean( ... ), [ '#2374d8', 'red', null ] ) );
	}

	/**
	 * The whole day for whoever asks, kept for them until they ask for less.
	 */
	public function test_all_the_hours_are_shown_when_asked(): void {
		$rows = [ self::visit( 1, '2026-12-22 09:00:00', '2026-12-22 10:00:00', 'Ana' ) ];
		$week = $this->draw( $rows, [], [ 'layout' => 'week' ] );

		$this->assertStringContainsString( '--hours:10;', $week );
		$this->assertMatchesRegularExpression( '/href="[^"]*all_hours=1[^"]*">Show All Hours</', $week );

		$all = $this->draw( $rows, [], [ 'all_hours' => '1' ] );

		$this->assertStringContainsString( '--hours:24;--rows:0" data-first="0"', $all );
		$this->assertStringContainsString( '--at:9;', $all );
		$this->assertMatchesRegularExpression( '/href="[^"]*all_hours=0[^"]*">Show Fewer Hours</', $all );

		unset( $_GET['all_hours'] );

		$this->assertStringContainsString( '--hours:24;', $this->draw( $rows ), 'Remembered.' );
		$this->assertStringContainsString( '--hours:10;', $this->draw( $rows, [], [ 'all_hours' => '0' ] ) );
	}

	/**
	 * No link to what is on show anyway, and none on a month.
	 */
	public function test_no_link_where_there_are_no_more_hours(): void {
		$this->assertStringNotContainsString( 'calendar-hours', $this->draw( [], [ 'hours' => [ 0, 24 ] ], [ 'layout' => 'week' ] ) );
		$this->assertStringNotContainsString( 'calendar-hours', $this->draw( [], [], [ 'layout' => 'month' ] ) );
	}
}
