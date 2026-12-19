<?php
/**
 * Tabs between lists.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Page;

use SugarCommerce\ListTables\Tables;
use SugarCommerce\ListTables\Tabs;
use PHPUnit\Framework\TestCase;

/**
 * Reviews | Questions under each one's heading: each links to its list,
 * the one drawn is current, and what waits is a bubble, asked only as the
 * tabs are drawn.
 */
final class TabsTest extends TestCase {

	/**
	 * How many times a count was asked.
	 *
	 * @var int
	 */
	private int $asked = 0;

	/**
	 * A clean registry between tests.
	 */
	protected function setUp(): void {
		rt_reset_globals();

		$this->asked = 0;
	}

	/**
	 * The two lists, each with the same tabs.
	 *
	 * @return array<string, mixed> The reviews list's configuration.
	 */
	private function register(): array {
		$tabs = [
			'label' => 'Reviews and questions',
			'title' => 'Waiting for you',
			'items' => [
				'shop_reviews'   => [
					'label' => 'Reviews',
					'count' => function (): int {
						++$this->asked;

						return 1234;
					},
				],
				'shop_questions' => [
					'label' => 'Questions',
					'count' => 0,
				],
			],
		];

		foreach ( [ 'shop_reviews' => 'shop-reviews', 'shop_questions' => 'shop-questions' ] as $id => $slug ) {
			Tables::register(
				$id,
				[
					'menu_slug'   => $slug,
					'parent_slug' => 'shop',
					'labels'      => [ 'title' => ucfirst( substr( $slug, 5 ) ) ],
					'columns'     => [ 'name' => 'Name' ],
					'tabs'        => $tabs,
				]
			);
		}

		$this->assertSame( 0, $this->asked, 'Asked before the tabs were drawn.' );

		return Tables::get_table( 'shop_reviews' );
	}

	public function test_each_list_is_a_tab_and_the_one_drawn_is_current(): void {
		$html = Tabs::render( 'shop_reviews', $this->register() );

		$this->assertStringStartsWith( '<nav class="nav-tab-wrapper sugarcommerce-list-tables-tabs" aria-label="Reviews and questions">', $html );
		$this->assertStringContainsString( 'page=shop-reviews" class="nav-tab nav-tab-active" aria-current="page">Reviews <span class="sugarcommerce-list-tables-tabs__count wp-ui-notification" title="Waiting for you">1,234</span></a>', $html );
		$this->assertStringContainsString( 'page=shop-questions" class="nav-tab">Questions</a>', $html );
		$this->assertSame( 1, $this->asked );
	}

	public function test_a_list_with_one_tab_or_none_draws_none(): void {
		$this->assertSame( '', Tabs::render( 'demo', [] ) );
		$this->assertSame( '', Tabs::render( 'demo', [ 'tabs' => [ 'items' => [ 'demo' => [ 'label' => 'Demo' ] ] ] ] ) );
	}
}
