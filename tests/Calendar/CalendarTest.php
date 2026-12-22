<?php
/**
 * A list as a week or a month.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Calendar;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Dates\Clock;
use SugarCommerce\ListTables\Calendar\Bar;
use SugarCommerce\ListTables\Calendar\Calendar;
use SugarCommerce\ListTables\Calendar\Entry;
use SugarCommerce\ListTables\Calendar\Period;
use SugarCommerce\ListTables\Sources\BerlinDB;
use SugarCommerce\ListTables\Support\ViewState;
use SugarCommerce\ListTables\Tables;

/**
 * The same rows, asked for by the days on show and drawn at theirs.
 */
final class CalendarTest extends TestCase {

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
				'filters'   => [ 'room' => [ 'options' => [ 'a' => 'Room A' ] ] ],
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
	 * A list that says nothing of a calendar has none.
	 */
	public function test_a_list_without_one_is_a_list(): void {
		$_GET['layout'] = 'week';

		$this->assertSame( [], Calendar::layouts( [ 'calendar' => [] ] ) );
		$this->assertSame( 'list', Calendar::layout( 'other', [ 'calendar' => [] ] ) );
		$this->assertSame( '', Bar::switcher( [ 'calendar' => [] ], 'list' ) );
		$this->assertNotContains( 'day', ViewState::keys( [] ) );
	}

	/**
	 * With one, it is a list first, with the way to the others.
	 */
	public function test_it_is_a_list_until_asked(): void {
		$html = $this->draw( [ self::visit( 1, '2026-12-22 14:00:00', '2026-12-22 15:00:00', 'Ana' ) ] );

		$this->assertStringContainsString( 'wp-list-table', $html );
		$this->assertStringNotContainsString( 'sugarcommerce-calendar is-', $html );
		$this->assertSame( 30, $this->asked['number'] );
		$this->assertMatchesRegularExpression( '/class="view-list current" title="List" aria-current="true"/', $html );
		$this->assertStringContainsString( 'layout=week', $html );
	}

	/**
	 * A week asks for its own days, within the status and the filters, and
	 * for no page.
	 */
	public function test_a_week_asks_for_its_days(): void {
		$html = $this->draw(
			[ self::visit( 1, '2026-12-22 14:30:00', '2026-12-22 15:30:00', 'Ana' ) ],
			[],
			[
				'layout' => 'week',
				'status' => 'booked',
				'room'   => 'a',
			]
		);

		$this->assertSame(
			[
				'after'     => '2026-12-21 00:00:00',
				'before'    => '2026-12-27 23:59:59',
				'inclusive' => true,
			],
			$this->asked['date_start_query']
		);
		$this->assertSame( [ 'booked', 'a', 0, 'date_start', 'ASC' ], [ $this->asked['status'], $this->asked['room'], $this->asked['offset'], $this->asked['orderby'], $this->asked['order'] ] );
		$this->assertStringNotContainsString( 'wp-list-table', $html );
		$this->assertStringContainsString( '21–27 December 2026', $html );

		// Half past two, on a week that starts at eight.
		$this->assertStringContainsString( '--at:6.5;--for:1;--lane:0;--lanes:1;', $html );
		$this->assertSame( 7, substr_count( $html, 'class="sugarcommerce-calendar__day' ) );

		// Every link keeps what it is narrowed to.
		$this->assertMatchesRegularExpression( '/href="[^"]*status=booked[^"]*room=a[^"]*day=2026-12-29[^"]*"><span class="screen-reader-text">Next week</', $html );
	}

	/**
	 * The week starts on the site's day, in the site's time zone.
	 */
	public function test_days_are_the_sites(): void {
		$GLOBALS['rt_options']['start_of_week']   = 0;
		$GLOBALS['rt_options']['timezone']        = 'America/New_York';
		$GLOBALS['rt_options']['timezone_string'] = 'America/New_York';

		$html = $this->draw( [ self::visit( 1, '2026-12-23 02:00:00', '2026-12-23 03:00:00', 'Late' ) ], [], [ 'layout' => 'week' ] );

		$this->assertSame( '2026-12-20 05:00:00', $this->asked['date_start_query']['after'] );

		// Nine in the evening of the 22nd, and the week grows to hold it.
		$this->assertStringContainsString( '--hours:14', $html );
		$this->assertStringContainsString( '--at:13;', $html );
		$this->assertStringContainsString( 'datetime="2026-12-22T21:00:00-05:00"', $html );
	}

	/**
	 * A month is whole weeks, with the days that are not its own marked.
	 */
	public function test_a_month_is_whole_weeks(): void {
		$rows = [];

		for ( $i = 1; $i <= 6; $i++ ) {
			$rows[] = self::visit( $i, sprintf( '2026-12-22 1%d:00:00', $i ), '', 'Visit ' . $i );
		}

		$html = $this->draw( $rows, [], [ 'layout' => 'month' ] );

		$this->assertSame( [ '2026-11-30 00:00:00', '2027-01-03 23:59:59' ], [ $this->asked['date_start_query']['after'], $this->asked['date_start_query']['before'] ] );
		$this->assertStringContainsString( 'December 2026', $html );
		$this->assertSame( 35, substr_count( $html, '<td class="sugarcommerce-calendar__day' ) );
		$this->assertSame( 4, substr_count( $html, 'is-outside' ) );

		// Room for four lines: three of the six, and the way to the rest.
		$this->assertSame( 3, substr_count( $html, '<li class="sugarcommerce-calendar__item' ) );
		$this->assertMatchesRegularExpression( '/layout=week[^"]*day=2026-12-22[^"]*">3 more</', $html );
	}

	/**
	 * A month on from the 31st is the next month, not the one after.
	 */
	public function test_the_month_after_january_is_february(): void {
		$january = Period::for_day( 'month', '2027-01-31' );

		$this->assertSame( [ '2026-12-01', '2027-02-01' ], [ $january->beside( -1 ), $january->beside( 1 ) ] );
		$this->assertSame( '2027-01-24', Period::for_day( 'week', '2027-01-31' )->beside( -1 ) );

		// The bigger step: a year, and from a week a month.
		$this->assertSame( [ '2026-01-01', '2028-01-01' ], [ $january->beside( -1, true ), $january->beside( 1, true ) ] );
		$this->assertSame( '2027-02-01', Period::for_day( 'week', '2027-01-31' )->beside( 1, true ) );
	}

	/**
	 * A day nobody wrote is today.
	 */
	public function test_a_day_that_is_not_one_is_today(): void {
		$this->assertSame( '2026-12-21', Period::for_day( 'week', '2026-02-31' )->from->format( 'Y-m-d' ) );
	}

	/**
	 * Two at once are side by side; the next has the width to itself.
	 */
	public function test_two_at_once_are_both_seen(): void {
		$html = $this->draw(
			[
				self::visit( 1, '2026-12-22 09:00:00', '2026-12-22 10:00:00', 'Ana' ),
				self::visit( 2, '2026-12-22 09:30:00', '2026-12-22 10:30:00', 'Ben' ),
				self::visit( 3, '2026-12-22 10:30:00', '2026-12-22 11:00:00', 'Cat' ),
			],
			[],
			[ 'layout' => 'week' ]
		);

		$this->assertStringContainsString( '--at:1;--for:1;--lane:0;--lanes:2;', $html );
		$this->assertStringContainsString( '--at:1.5;--for:1;--lane:1;--lanes:2;', $html );
		$this->assertStringContainsString( '--at:2.5;--for:0.5;--lane:0;--lanes:1;', $html );
	}

	/**
	 * What an entry says is the list's to decide, and is never markup.
	 */
	public function test_an_entry_says_what_it_is_told(): void {
		$html = $this->draw(
			[ self::visit( 1, '2026-12-22 09:00:00', '2026-12-22 10:00:00', '<b>Ana</b>', 'cancelled' ) ],
			[
				'about' => static fn(): string => 'Lesson & chat',
				'tone'  => static fn(): string => 'danger',
				'off'   => static fn( object $row ): bool => 'cancelled' === $row->status,
				'link'  => static fn( object $row ): string => 'https://example.test/?visit=' . $row->id,
			],
			[ 'layout' => 'week' ]
		);

		$this->assertStringContainsString( 'sugarcommerce-calendar__item is-danger is-off', $html );
		$this->assertStringContainsString( '<a href="https://example.test/?visit=1">&lt;b&gt;Ana&lt;/b&gt;</a>', $html );
		$this->assertStringContainsString( 'Lesson &amp; chat', $html );
		$this->assertStringNotContainsString( '<b>Ana', $html );
	}

	/**
	 * It opens the row's panel unless told otherwise.
	 */
	public function test_an_entry_opens_its_panel(): void {
		require_once dirname( __DIR__ ) . '/fixtures/flyout-registry.php';

		$GLOBALS['rt_flyouts']['shop_visit'] = true;

		$this->draw( [] );

		$config            = Tables::get_table( 'shop_visits' );
		$config['flyouts'] = [ 'edit' => 'shop_visit' ];

		Tables::register( 'shop_visits', $config );

		$entry = Entry::from( Tables::get_table( 'shop_visits' ), self::visit( 4, '2026-12-22 09:00:00', '', 'Ana' ) );

		$this->assertStringContainsString( 'Ana', $entry->link );
		$this->assertNotSame( 'Ana', $entry->link );
	}

	/**
	 * The one last used is the one next time, for that person.
	 */
	public function test_the_last_one_used_is_remembered(): void {
		$this->draw( [], [], [ 'layout' => 'month' ] );

		unset( $_GET['layout'] );

		$this->assertStringContainsString( 'is-month', $this->draw( [] ) );

		$GLOBALS['rt_user_id'] = 6;

		$this->assertStringNotContainsString( 'is-month', $this->draw( [] ) );
	}

	/**
	 * Searching, filtering and clearing stay on the week that was open.
	 */
	public function test_the_form_keeps_the_week(): void {
		$html = $this->draw(
			[],
			[],
			[
				'layout' => 'week',
				'day'    => '2027-01-05',
				'room'   => 'a',
			]
		);

		$this->assertStringContainsString( '<input type="hidden" name="layout" value="week">', $html );
		$this->assertStringContainsString( '<input type="hidden" name="day" value="2027-01-05">', $html );
		$this->assertMatchesRegularExpression( '/href="[^"]*layout=week[^"]*day=2027-01-05[^"]*" class="button">Clear/', $html );
		$this->assertStringContainsString( 'Nothing this week.', $html );
	}

	/**
	 * One that lasts days is on each of them, above the hours, on one row all week.
	 */
	public function test_one_that_lasts_days_is_on_each(): void {
		$rows = [
			self::visit( 1, '2026-12-19 15:00:00', '2026-12-22 11:00:00', 'Cottage' ),
			self::visit( 2, '2026-12-22 15:00:00', '2026-12-24 11:00:00', 'Barn' ),
			self::visit( 3, '2026-12-22 22:00:00', '2026-12-23 02:00:00', 'Night' ),
		];
		$html = $this->draw( $rows, [ 'spans' => 30 ], [ 'layout' => 'week' ] );

		$this->assertSame( [ '2026-11-21 00:00:00', '2026-12-21 00:00:00' ], [ $this->asked['date_start_query']['after'], $this->asked['date_end_query']['after'] ] );
		$this->assertSame( [ 2, 3 ], [ substr_count( $html, '>Cottage<' ), substr_count( $html, '>Barn<' ) ] );
		$this->assertStringContainsString( '--rows:2', $html );
		$this->assertStringContainsString( 'is-long is-from-before is-going-on" style="--row:0;" title="Cottage"', $html );
		$this->assertSame( 3, substr_count( $html, '--row:1;' ), 'The barn is on one row all week.' );

		// Past midnight is not days: each part is at its hours.
		$this->assertStringContainsString( '--hours:24', $html );
		$this->assertStringContainsString( '--at:22;--for:2;', $html );
		$this->assertStringContainsString( '--at:0;--for:2;', $html );

		$month = $this->draw( $rows, [ 'spans' => 30 ], [ 'layout' => 'month' ] );
		$this->assertSame( 4, substr_count( $month, '>Cottage<' ) );
		$this->assertSame( 1, substr_count( $month, 'datetime="2026-12-19T15:00:00+00:00"' ), 'Its time is said once.' );
	}

	/**
	 * What is no row is drawn too, and time off behind the rest, in the hours the week shows anyway.
	 */
	public function test_what_is_no_row_is_drawn_too(): void {
		$also = static fn( DateTimeImmutable $from, DateTimeImmutable $until ): array => [
			[
				'start'  => '2026-12-22 00:00:00',
				'end'    => '2026-12-24 00:00:00',
				'title'  => 'Closed & away',
				'behind' => true,
			],
			[
				'start' => $from->modify( '+3 days 18 hours' ),
				'end'   => $from->modify( '+3 days 19 hours' ),
				'title' => 'Yoga',
				'about' => '8 of 12',
				'tone'  => 'info',
				'url'   => 'https://example.test/?until=' . $until->format( 'Y-m-d' ),
			],
			[ 'title' => 'No time' ],
		];
		$html = $this->draw( [ self::visit( 1, '2026-12-22 09:00:00', '2026-12-22 10:00:00', 'Ana' ) ], [ 'also' => $also ], [ 'layout' => 'week' ] );

		$this->assertSame( 2, substr_count( $html, 'is-behind' ) );
		$this->assertStringContainsString( 'style="--at:0;--for:11;" title="Closed &amp; away"', $html );
		$this->assertStringContainsString( '--at:1;--for:1;--lane:0;--lanes:1;', $html, 'It takes no room from the others.' );
		$this->assertStringContainsString( '<a href="https://example.test/?until=2026-12-28">Yoga</a>', $html );
		$this->assertStringNotContainsString( 'No time', $html );
	}

	/**
	 * Rows from anywhere else are narrowed by whoever has them.
	 */
	public function test_another_source_narrows_itself(): void {
		$this->draw(
			[],
			[
				'narrow' => static fn( array $args, string $from, string $to ): array => $args + [ 'between' => [ $from, $to ] ],
			],
			[ 'layout' => 'week' ]
		);

		$this->assertSame( [ '2026-12-21 00:00:00', '2026-12-27 23:59:59' ], $this->asked['between'] );
		$this->assertArrayNotHasKey( 'date_start_query', $this->asked );
	}

	/**
	 * The library's own source hands the days on to the query, and nothing
	 * from the address in their place.
	 */
	public function test_a_berlindb_source_is_asked_for_the_days(): void {
		$days = [
			'after'     => '2026-12-21 00:00:00',
			'before'    => '2026-12-27 23:59:59',
			'inclusive' => true,
		];

		$this->assertSame( $days, BerlinDB::query_args( [ 'date_start_query' => $days ] )['date_start_query'] ?? null );
		$this->assertArrayNotHasKey( 'date_start_query', BerlinDB::query_args( [ 'date_start_query' => '2026' ] ) );
	}
}
