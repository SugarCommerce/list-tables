<?php
/**
 * Tests of a Quick Edit field only some rows have.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Editing;

use SugarCommerce\ListTables\Editing\Routes;
use SugarCommerce\ListTables\InlineEdit;
use SugarCommerce\ListTables\Tables;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

/**
 * A field's `when` ( $row ): bool -- a version on the products sold with
 * one. A row it is false for has the field named in its data block's
 * `row_off`, which the script hides and leaves unposted, and a value
 * posted for it anyway is not handed to the save.
 */
final class RowFieldTest extends TestCase {

	/**
	 * A table whose version only versioned rows have.
	 *
	 * @param bool $versioned What the row is.
	 *
	 * @return array<string, mixed>
	 */
	private function config( bool $versioned ): array {
		return [
			'labels'     => [ 'plural' => 'products' ],
			'capability' => 'manage_options',
			'callbacks'  => [
				'get_item' => static fn( $id ): object => (object) [
					'id'        => $id,
					'versioned' => $versioned,
				],
			],
			'quick_edit' => [
				'sku'     => [ 'label' => 'SKU' ],
				'version' => [
					'label' => 'Version',
					'when'  => static fn( object $row ): bool => (bool) $row->versioned,
				],
			],
		];
	}

	/**
	 * Quick edit row 9 of the table.
	 *
	 * @param bool $versioned What the row is.
	 *
	 * @return array<string, mixed>|null What the save was handed.
	 */
	private function save( bool $versioned ): ?array {
		$seen = null;

		add_action(
			'sugarcommerce_table_quick_edit_demo',
			static function ( $id, $values ) use ( &$seen ): void {
				$seen = $values;
			},
			10,
			2
		);

		Tables::register( 'demo', $this->config( $versioned ) );

		$request = new WP_REST_Request( 'POST', '/' );
		$request->set_param( 'id', 9 );
		$request->set_body_params(
			[
				'sku'     => 'DHK-01',
				'version' => '2.0.0',
			]
		);

		Routes::quick_edit( 'demo', $request );

		return $seen;
	}

	protected function setUp(): void {
		rt_reset_globals();

		$_REQUEST = [];
	}

	/**
	 * The fields a row does not have are named; the rest are not.
	 */
	public function test_the_fields_a_row_lacks_are_named(): void {
		$fields = $this->config( true )['quick_edit'];

		$this->assertSame( [ 'version' ], InlineEdit::not_for( $fields, (object) [ 'versioned' => false ] ) );
		$this->assertSame( [], InlineEdit::not_for( $fields, (object) [ 'versioned' => true ] ) );
		$this->assertTrue( InlineEdit::applies( [ 'label' => 'SKU' ], (object) [] ) );
	}

	/**
	 * A row that has it saves it.
	 */
	public function test_a_row_with_it_saves_it(): void {
		$this->assertSame(
			[
				'sku'     => 'DHK-01',
				'version' => '2.0.0',
			],
			$this->save( true )
		);
	}

	/**
	 * A row without it does not, though it was posted.
	 */
	public function test_a_row_without_it_does_not(): void {
		$this->assertSame( [ 'sku' => 'DHK-01' ], $this->save( false ) );
	}
}
