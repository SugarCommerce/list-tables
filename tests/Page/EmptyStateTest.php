<?php
/**
 * When a table shows its empty state, and when the plain "no items" line.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Page;

use ReflectionMethod;
use SugarCommerce\ListTables\Tables;
use SugarCommerce\ListTables\Table;
use PHPUnit\Framework\TestCase;

final class EmptyStateTest extends TestCase {

	protected function setUp(): void {
		rt_reset_globals();

		$_GET     = [];
		$_REQUEST = [];
	}

	/**
	 * Whether the table, as the request stands, would show its empty state.
	 *
	 * @param int $total What get_counts says the total is.
	 *
	 * @return bool
	 */
	private function shows_empty_state( int $total ): bool {
		Tables::register(
			'demo',
			[
				'columns'     => [ 'name' => 'Name' ],
				'views'       => [
					'all'     => 'All',
					'allowed' => 'Allowed',
				],
				'empty_state' => [ 'heading' => 'Nobody yet' ],
				'callbacks'   => [
					'get_items'  => static fn(): array => [],
					'get_counts' => static fn(): array => [ 'total' => $total ],
				],
			]
		);

		$table = new Table( 'demo', Tables::get_table( 'demo' ) );
		$table->get_counts();

		return ( new ReflectionMethod( $table, 'should_show_empty_state' ) )->invoke( $table );
	}

	/**
	 * Nothing at all, on the list's first view.
	 */
	public function test_an_empty_table_shows_its_empty_state(): void {
		$this->assertTrue( $this->shows_empty_state( 0 ) );
	}

	/**
	 * Nothing at all, on a status view: still the empty state.
	 *
	 * It was the bare "No allowed things found." line, as if a filter had
	 * matched nothing -- when the table has nothing in it whichever view is
	 * showing, and a view that is a list of its own declares the empty
	 * state that says what goes in it.
	 */
	public function test_a_status_view_of_an_empty_table_shows_the_empty_state(): void {
		$_GET['status']     = 'allowed';
		$_REQUEST['status'] = 'allowed';

		$this->assertTrue( $this->shows_empty_state( 0 ) );
	}

	/**
	 * A search that finds nothing is not an empty table.
	 */
	public function test_a_search_matching_nothing_does_not(): void {
		$_GET['s']     = 'nobody';
		$_REQUEST['s'] = 'nobody';

		$this->assertFalse( $this->shows_empty_state( 0 ) );
	}

	/**
	 * Rows somewhere else is not an empty table either.
	 */
	public function test_a_status_view_with_rows_elsewhere_does_not(): void {
		$_GET['status']     = 'allowed';
		$_REQUEST['status'] = 'allowed';

		$this->assertFalse( $this->shows_empty_state( 4 ) );
	}

	/**
	 * The empty state as drawn, with a link to read more.
	 *
	 * @param string $url Where the link goes.
	 *
	 * @return string
	 */
	private function drawn_with_link( string $url ): string {
		Tables::register(
			'demo',
			[
				'columns'     => [ 'name' => 'Name' ],
				'empty_state' => [
					'heading' => 'Nobody yet',
					'link'    => [
						'text' => 'Read more',
						'url'  => $url,
					],
				],
				'callbacks'   => [
					'get_items'  => static fn(): array => [],
					'get_counts' => static fn(): array => [ 'total' => 0 ],
				],
			]
		);

		$table = new Table( 'demo', Tables::get_table( 'demo' ) );

		ob_start();
		( new ReflectionMethod( $table, 'render_empty_state' ) )->invoke( $table );

		return (string) ob_get_clean();
	}

	/**
	 * A link to another site opens in a new tab; one to this site does not
	 * -- and a site whose address merely mentions this one's host is
	 * another site.
	 */
	public function test_only_a_link_to_another_site_opens_a_new_tab(): void {
		$this->assertStringContainsString( 'target="_blank"', $this->drawn_with_link( 'https://docs.other.test/guide' ) );
		$this->assertStringNotContainsString( 'target="_blank"', $this->drawn_with_link( 'https://example.test/wp-admin/admin.php?page=help' ) );
		$this->assertStringNotContainsString( 'target="_blank"', $this->drawn_with_link( '/wp-admin/admin.php?page=help' ) );
		$this->assertStringContainsString( 'target="_blank"', $this->drawn_with_link( 'https://other.test/?from=example.test' ), 'A mention of the host is not the host.' );
		$this->assertStringContainsString( 'target="_blank"', $this->drawn_with_link( 'https://example.test.other.test/' ) );
	}
}
