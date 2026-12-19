<?php
/**
 * Open row tests.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Page;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SugarCommerce\ListTables\OpenRow;
use SugarCommerce\ListTables\Support\FlyoutLink;
use SugarCommerce\ListTables\Tables;

require_once __DIR__ . '/../fixtures/flyout-registry.php';

/**
 * A list's address with `open` on it opens that row's panel over the list:
 * the address a redirect, an email or an assistant can give for one row.
 */
final class OpenRowTest extends TestCase {

	/**
	 * A clean request between tests, and a panel to open.
	 */
	protected function setUp(): void {
		rt_reset_globals();

		$_GET     = [];
		$_REQUEST = [];

		$GLOBALS['rt_flyouts'] = [ 'shop_edit_item' => true ];
	}

	/**
	 * Clean up after the test.
	 */
	protected function tearDown(): void {
		$_GET     = [];
		$_REQUEST = [];
	}

	/**
	 * A table with an edit panel, and rows 7 and 8.
	 *
	 * @param array<string, mixed> $extra More configuration.
	 *
	 * @return array<string, mixed>
	 */
	private function config( array $extra = [] ): array {
		return array_replace_recursive(
			[
				'flyouts'   => [ 'edit' => 'shop_edit_item' ],
				'callbacks' => [
					'get_item' => static fn( int $id ): ?object => in_array( $id, [ 7, 8 ], true ) ? (object) [ 'id' => $id ] : null,
				],
			],
			$extra
		);
	}

	/**
	 * Ask for a row in the address.
	 *
	 * @param mixed $id What `open` says.
	 */
	private function asked( $id ): void {
		$_GET[ OpenRow::ARG ]     = $id;
		$_REQUEST[ OpenRow::ARG ] = $id;
	}

	/**
	 * The row asked for is opened by the edit panel's own trigger, marked
	 * to press itself, and not seen.
	 */
	public function test_the_row_asked_for_opens_its_edit_panel(): void {
		$this->asked( '7' );

		$html = OpenRow::trigger( $this->config() );

		$this->assertStringContainsString( 'class="wp-flyout-trigger hidden"', $html );
		$this->assertStringContainsString( 'data-flyout-manager="shop" data-flyout="edit_item" data-id="7" data-flyout-auto="1"', $html );
	}

	/**
	 * Nothing asked, nothing drawn; and nothing for what is not a row id.
	 */
	public function test_nothing_is_drawn_unless_a_row_is_asked_for(): void {
		$this->assertSame( '', OpenRow::trigger( $this->config() ) );

		foreach ( [ '0', '-7', 'seven', '' ] as $given ) {
			$this->asked( $given );

			$this->assertSame( '', OpenRow::trigger( $this->config() ), $given );
		}
	}

	/**
	 * A row the table cannot find would open a panel saying so, over a list
	 * that does not have it either.
	 */
	public function test_a_row_that_is_not_there_is_not_opened(): void {
		$this->asked( '9' );

		$this->assertSame( '', OpenRow::trigger( $this->config() ) );
	}

	/**
	 * A table with no edit panel has nothing to open; nor one whose panel
	 * the person may not open.
	 */
	public function test_no_panel_opens_nothing(): void {
		$this->asked( '7' );

		$this->assertSame( '', OpenRow::trigger( [ 'flyouts' => [] ] ) );

		$GLOBALS['rt_flyouts'] = [];

		$this->assertSame( '', OpenRow::trigger( $this->config() ) );
	}

	/**
	 * A table that cannot look a row up is not second-guessed: the panel
	 * says whether the row is there.
	 */
	public function test_a_table_without_get_item_still_opens_it(): void {
		$this->asked( '12' );

		$html = OpenRow::trigger( [ 'flyouts' => [ 'edit' => 'shop_edit_item' ] ] );

		$this->assertStringContainsString( 'data-id="12" data-flyout-auto="1"', $html );
	}

	/**
	 * What a handler returns to have the list it goes back to open a row.
	 */
	public function test_a_handler_asks_for_a_row_with_args(): void {
		$this->assertSame( [ 'open' => 14 ], OpenRow::args( 14 ) );
		$this->assertSame( [], OpenRow::args( 0 ) );
	}

	/**
	 * More data attributes ride on a row's link, and the row's id is not
	 * one of them to change.
	 */
	public function test_a_link_carries_more_data_but_keeps_its_id(): void {
		$html = FlyoutLink::get( 'shop_edit_item', 7, 'Open', '', [ 'flyout-auto' => '1', 'id' => '99' ] );

		$this->assertStringContainsString( 'data-id="7" data-flyout-auto="1">Open</a>', $html );
		$this->assertStringNotContainsString( '99', $html );
	}

	/**
	 * Core tidies `open` out of the address bar once the page has loaded:
	 * left in, saving the panel reloads the page and opens it again.
	 */
	public function test_core_is_told_to_tidy_the_argument_away(): void {
		foreach ( [ 'initialized', 'assets_enqueued' ] as $flag ) {
			( new ReflectionProperty( Tables::class, $flag ) )->setValue( null, false );
		}

		Tables::init();

		$this->assertContains( OpenRow::ARG, apply_filters( 'removable_query_args', [] ) );
	}
}
