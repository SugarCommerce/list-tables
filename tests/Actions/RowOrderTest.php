<?php
/**
 * The order of a row's links.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Actions;

use SugarCommerce\ListTables\Table;
use SugarCommerce\ListTables\Tables;
use PHPUnit\Framework\TestCase;

/**
 * A list with Quick Edit reads as Posts does -- Edit, Quick Edit, Delete,
 * then the rest -- and one without keeps its own order, Delete last.
 */
final class RowOrderTest extends TestCase {

	protected function setUp(): void {
		rt_reset_globals();

		$_GET     = [];
		$_REQUEST = [];
	}

	/**
	 * The keys of the links under row 5 of a table.
	 *
	 * @param array<string, mixed> $more More of the table's config.
	 *
	 * @return array<int, string>
	 */
	private function order( array $more ): array {
		$row = (object) [
			'id'   => 5,
			'name' => 'Kit',
		];

		Tables::register(
			'order_demo',
			$more + [
				'menu_slug'   => 'order_demo',
				'labels'      => [
					'singular' => 'item',
					'plural'   => 'items',
				],
				'columns'     => [ 'name' => 'Name' ],
				'row_actions' => [
					'view'      => [
						'label' => 'View',
						'url'   => 'https://example.org/kit',
					],
					'edit'      => [
						'label' => 'Edit',
						'url'   => 'https://example.org/edit',
					],
					'duplicate' => [
						'label' => 'Duplicate',
						'url'   => 'https://example.org/copy',
					],
				],
				'callbacks'   => [
					'get_items' => static fn() => [ $row ],
					'get_item'  => static fn() => $row,
					'delete'    => static fn(): bool => true,
				],
			]
		);

		$table  = new Table( 'order_demo', (array) Tables::get_table( 'order_demo' ) );
		$method = new \ReflectionMethod( $table, 'handle_row_actions' );

		$html = (string) $method->invoke( $table, $row, 'name', 'name' );

		preg_match_all( '/<span class="([^"]+)">/', $html, $keys );

		return $keys[1];
	}

	public function test_a_list_with_quick_edit_reads_as_posts_does(): void {
		$this->assertSame(
			[ 'edit', 'inline hide-if-no-js', 'delete', 'view', 'duplicate' ],
			$this->order( [ 'quick_edit' => [ 'name' => [ 'label' => 'Name' ] ] ] )
		);
	}

	public function test_a_list_without_keeps_its_order_and_delete_last(): void {
		$this->assertSame( [ 'view', 'edit', 'duplicate', 'delete' ], $this->order( [] ) );
	}

	public function test_a_row_with_no_actions_still_opens_on_a_phone(): void {
		$row = (object) [
			'id'   => 5,
			'name' => 'Kit',
		];

		Tables::register(
			'bare_demo',
			[
				'menu_slug'   => 'bare_demo',
				'columns'     => [ 'name' => 'Name' ],
				'row_actions' => [
					'only_some' => [
						'label'     => 'Only some',
						'url'       => 'https://example.org/x',
						'condition' => static fn(): bool => false,
					],
				],
				'callbacks'   => [
					'get_items' => static fn() => [ $row ],
				],
			]
		);

		$table  = new Table( 'bare_demo', (array) Tables::get_table( 'bare_demo' ) );
		$method = new \ReflectionMethod( $table, 'handle_row_actions' );
		$html   = (string) $method->invoke( $table, $row, 'name', 'name' );

		$this->assertStringContainsString( '<button type="button" class="toggle-row">', $html );
		$this->assertStringNotContainsString( 'row-actions', $html );
		$this->assertSame( '', (string) $method->invoke( $table, $row, 'other', 'name' ), 'Only the primary column.' );
	}
}
