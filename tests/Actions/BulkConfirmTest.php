<?php
/**
 * Asking before a bulk action.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Actions;

use SugarCommerce\ListTables\Support\BulkConfirm;
use PHPUnit\Framework\TestCase;

/**
 * A bulk action's `confirm` and `min` reach the script that asks them, and
 * a list with nothing to ask loads no script.
 */
final class BulkConfirmTest extends TestCase {

	/**
	 * A clean slate between tests.
	 */
	protected function setUp(): void {
		rt_reset_globals();
	}

	/**
	 * A list of collections: merge asks and needs two, delete asks with
	 * `true`, archive is a plain label.
	 *
	 * @return array<string, mixed>
	 */
	private static function config(): array {
		return [
			'bulk_actions' => [
				'archive' => 'Archive',
				'merge'   => [
					'label'   => 'Merge into the first ticked',
					'confirm' => 'Merge the %1$s ticked into “%2$s”?',
					'min'     => 2,
					'too_few' => 'Tick two or more to merge them.',
				],
				'delete'  => [
					'label'   => 'Delete',
					'confirm' => true,
				],
				'export'  => [
					'label' => 'Export',
					'min'   => 3,
				],
				'tag'     => [
					'label' => 'Tag',
					'min'   => 1,
				],
			],
		];
	}

	public function test_only_the_actions_that_ask_are_handed_on(): void {
		$this->assertSame(
			[
				'merge'  => [
					'confirm' => 'Merge the %1$s ticked into “%2$s”?',
					'accept'  => 'Merge into the first ticked',
					'danger'  => false,
					'min'     => 2,
					'tooFew'  => 'Tick two or more to merge them.',
				],
				'delete' => [
					'confirm' => 'Are you sure?',
					'accept'  => 'Delete',
					'danger'  => true,
				],
				'export' => [
					'min'    => 3,
					'tooFew' => 'Tick at least 3 to do this.',
				],
			],
			BulkConfirm::actions( self::config() )
		);
	}

	public function test_the_script_is_loaded_with_them(): void {
		BulkConfirm::enqueue( self::config() );

		$this->assertContains( 'sugarcommerce-list-tables-bulk-confirm', $GLOBALS['rt_enqueued_scripts'] ?? [] );
		$this->assertSame( 2, rt_script_config( 'sugarcommerce-list-tables-bulk-confirm' )['actions']['merge']['min'] ?? null );
		$this->assertSame( 'Cancel', rt_script_config( 'sugarcommerce-list-tables-bulk-confirm' )['words']['cancel'] ?? null );
	}

	/**
	 * A delete that says otherwise is not red; a merge that says so is.
	 */
	public function test_red_is_a_delete_or_trash_unless_the_action_says(): void {
		$actions = BulkConfirm::actions(
			[
				'bulk_actions' => [
					'trash' => [ 'label' => 'Bin', 'confirm' => true ],
					'merge' => [ 'label' => 'Merge', 'confirm' => true, 'danger' => true ],
					'delete' => [ 'label' => 'Delete', 'confirm' => true, 'danger' => false ],
				],
			]
		);

		$this->assertTrue( $actions['trash']['danger'] );
		$this->assertTrue( $actions['merge']['danger'] );
		$this->assertFalse( $actions['delete']['danger'] );
	}

	public function test_a_list_that_asks_nothing_loads_nothing(): void {
		BulkConfirm::enqueue( [ 'bulk_actions' => [ 'archive' => 'Archive' ] ] );

		$this->assertNotContains( 'sugarcommerce-list-tables-bulk-confirm', $GLOBALS['rt_enqueued_scripts'] ?? [] );
	}
}
