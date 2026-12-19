<?php
/**
 * Quick-edit-only field tests.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Editing;

use SugarCommerce\ListTables\InlineEdit;
use SugarCommerce\ListTables\Editing\InlineEditSave;
use PHPUnit\Framework\TestCase;

/**
 * A field that is one row's alone -- `'bulk' => false`.
 *
 * A slug or a version typed once into the bulk row would be given to every
 * ticked row, and an empty box there cannot mean "no change". So the bulk
 * row neither draws such a field nor saves one posted to it, and Quick Edit
 * has it as any other.
 */
final class QuickOnlyFieldTest extends TestCase {

	/**
	 * A table whose slug is quick edit only.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		return [
			'labels'     => [ 'plural' => 'products' ],
			'quick_edit' => [
				'status' => [
					'label'   => 'Status',
					'options' => [
						'active' => 'Active',
						'draft'  => 'Draft',
					],
				],
				'slug'   => [
					'label' => 'Slug',
					'bulk'  => false,
				],
			],
		];
	}

	protected function setUp(): void {
		rt_reset_globals();

		$_REQUEST = [];
	}

	/**
	 * Quick Edit has it; the bulk row does not.
	 */
	public function test_the_bulk_row_leaves_it_out(): void {
		$config = $this->config();

		$this->assertSame( [ 'status', 'slug' ], array_keys( InlineEdit::fields( 'demo', $config, 'quick_edit' ) ) );
		$this->assertSame( [ 'status' ], array_keys( InlineEdit::fields( 'demo', $config, 'bulk_edit' ) ) );
	}

	/**
	 * Nor is it drawn there.
	 */
	public function test_the_bulk_row_does_not_draw_it(): void {
		ob_start();
		InlineEdit::render_inline_rows( 'demo', $this->config() + [ 'bulk_actions' => [ 'edit' => 'Edit' ] ], 5 );
		$html = (string) ob_get_clean();

		$bulk  = (string) strstr( $html, 'id="bulk-edit"' );
		$quick = substr( $html, 0, strlen( $html ) - strlen( $bulk ) );

		$this->assertStringContainsString( 'name="slug"', $quick );
		$this->assertStringNotContainsString( 'name="slug"', $bulk );
	}

	/**
	 * One posted to the bulk row anyway is not handed over.
	 */
	public function test_a_bulk_post_of_it_is_ignored(): void {
		$_REQUEST = [
			'bulk_edit'        => 'Update',
			'table_id'         => 'demo',
			'_bulk_edit_nonce' => 'valid',
			'products'         => [ '4', '5' ],
			'status'           => 'draft',
			'slug'             => 'same-for-all',
		];

		$fired = null;

		add_action(
			'sugarcommerce_table_bulk_edit_demo',
			static function ( $ids, $values ) use ( &$fired ): void {
				$fired = $values;
			}
		);

		InlineEditSave::process_bulk_edit( 'demo', $this->config() );

		$this->assertSame( [ 'status' => 'draft' ], $fired );
	}
}
