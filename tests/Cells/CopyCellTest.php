<?php
/**
 * Copy cell tests.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Cells;

use SugarCommerce\ListTables\Cells\Copy;
use PHPUnit\Framework\TestCase;

/**
 * A code to paste somewhere else is a chip with a button that copies it.
 */
final class CopyCellTest extends TestCase {

	/**
	 * A clean slate.
	 */
	protected function setUp(): void {
		rt_reset_globals();
	}

	/**
	 * The text shown, escaped, and on the button to copy.
	 */
	public function test_the_text_is_shown_and_copied(): void {
		$html = Copy::render( 'SAVE<20>' );

		$this->assertStringContainsString( '<code class="sugarcommerce-copy__text" title="SAVE&lt;20&gt;">SAVE&lt;20&gt;</code>', $html );
		$this->assertStringContainsString( 'data-copy="SAVE&lt;20&gt;"', $html );
		$this->assertStringContainsString( 'aria-label="Copy SAVE&lt;20&gt;"', $html );
		$this->assertStringContainsString( 'sugarcommerce-copy__done', $html, 'The tick is there to show once copied.' );
	}

	/**
	 * What is copied can be other than what is shown: a key shown short.
	 */
	public function test_it_can_copy_something_else(): void {
		$html = Copy::render( 'ABCD-…-WXYZ', [ 'copy' => 'ABCD-1234-WXYZ' ] );

		$this->assertStringContainsString( 'data-copy="ABCD-1234-WXYZ"', $html );
		$this->assertStringContainsString( '>ABCD-…-WXYZ</code>', $html );
	}

	/**
	 * Nothing to copy, no chip.
	 */
	public function test_nothing_to_copy_draws_nothing(): void {
		$this->assertSame( '', Copy::render( '   ' ) );
	}
}
