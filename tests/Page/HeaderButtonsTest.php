<?php
/**
 * A button of somebody else's beside a table's heading.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Page;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SugarCommerce\ListTables\Tables;

final class HeaderButtonsTest extends TestCase {

	protected function setUp(): void {
		rt_reset_globals();

		$_GET     = [];
		$_REQUEST = [];
	}

	/**
	 * After the table's own, before the rule that notices land under.
	 */
	public function test_a_button_is_added_after_the_tables_own(): void {
		add_action( 'sugarcommerce_table_header_buttons_demo', static fn( array $config ) => print( '<b>' . $config['labels']['title'] . '</b>' ) );

		ob_start();
		( new ReflectionMethod( Tables::class, 'render_header' ) )->invoke(
			null,
			'demo',
			[
				'labels'     => [
					'title'   => 'Things',
					'add_new' => 'Add Thing',
				],
				'add_button' => 'https://example.test/add',
			]
		);
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '{>Add Thing</a>\s*<b>Things</b><hr class="wp-header-end">}', $html );
	}
}
