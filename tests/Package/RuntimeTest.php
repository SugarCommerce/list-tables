<?php
/**
 * Runtime name derivation tests.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Package;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use SugarCommerce\ListTables\Editing\Routes;
use SugarCommerce\ListTables\Seen\Bars;
use SugarCommerce\ListTables\Seen\Rows;
use SugarCommerce\ListTables\Tables;
use SugarCommerce\ListTables\ToggleRoute;
use SugarCommerce\ListTables\Utils\Runtime;

/**
 * Every handle, route, admin-ajax action and cache group comes from the
 * namespace this copy is compiled under. A plain install is
 * `sugarcommerce-list-tables`; a Strauss build under `MyShop\` is
 * `myshop-sugarcommerce-list-tables`, so two plugins never answer each other's
 * requests or load each other's script.
 */
final class RuntimeTest extends TestCase {

	/**
	 * Unprefixed, the library's own id.
	 */
	public function test_unprefixed(): void {
		$this->assertSame( 'sugarcommerce-list-tables', Runtime::prefix() );
		$this->assertSame( 'sugarcommerce-list-tables', Runtime::prefix_for( 'SugarCommerce\ListTables\Utils' ) );
		$this->assertSame( 'sugarcommerce-list-tables', Runtime::prefix_for( '' ) );
	}

	/**
	 * Prefixed, the plugin's root namespace first, slugged.
	 */
	public function test_prefixed(): void {
		$this->assertSame( 'myshop-sugarcommerce-list-tables', Runtime::prefix_for( 'MyShop\SugarCommerce\ListTables\Utils' ) );
		$this->assertSame( 'my-shop-sugarcommerce-list-tables', Runtime::prefix_for( 'My_Shop\SugarCommerce\ListTables\Utils' ) );
	}

	/**
	 * What each accessor makes of the prefix, and where they are used.
	 */
	public function test_accessors(): void {
		$this->assertSame( 'sugarcommerce-list-tables/v1', Runtime::rest_namespace() );
		$this->assertSame( 'sugarcommerce-list-tables', Runtime::handle() );
		$this->assertSame( 'sugarcommerce-list-tables-toggle', Runtime::handle( 'toggle' ) );
		$this->assertSame( 'sugarcommerce_list_tables', Runtime::key() );
		$this->assertSame( 'sugarcommerce_list_tables_quick_edit', Runtime::key( 'quick_edit' ) );

		$this->assertSame( 'sugarcommerce-list-tables/v1/shop_orders/toggle', ToggleRoute::path( 'shop_orders' ) );
		$this->assertSame( 'sugarcommerce-list-tables/v1/shop_orders/reorder', Routes::path( 'shop_orders', 'reorder' ) );
		$this->assertSame( 'sugarcommerce-list-tables-highlights', Bars::handle() );
		$this->assertSame( 'sugarcommerce-list-tables-seen', Rows::cache_group() );
	}

	/**
	 * Quick Edit saves through a REST route under this copy's namespace, and
	 * the script is told which: one shared route would be answered by
	 * whichever bundled copy registered it first, against its own tables.
	 */
	public function test_quick_edit_saves_through_this_copys_route(): void {
		rt_reset_globals();

		foreach ( [ 'initialized', 'assets_enqueued' ] as $flag ) {
			( new ReflectionProperty( Tables::class, $flag ) )->setValue( null, false );
		}

		Tables::init();

		$this->assertSame( [], preg_grep( '/^wp_ajax_/', array_keys( $GLOBALS['rt_actions'] ?? [] ) ) );

		( new ReflectionMethod( Tables::class, 'do_enqueue_assets' ) )->invoke( null, [ 'quick_edit' => [ 'status' => [ 'label' => 'Status' ] ] ], 'orders' );

		$this->assertSame( 'sugarcommerce-list-tables/v1/orders/quick-edit', rt_script_config( 'sugarcommerce-list-tables-inline-edit' )['path'] ?? null );

		// The script sends it through api-fetch (tests/js/inline-edit.test.js),
		// from the build, with nothing of jQuery.
		[ $src, $deps ] = $GLOBALS['rt_scripts']['sugarcommerce-list-tables-inline-edit'] ?? [ '', [] ];

		$this->assertStringEndsWith( '/assets/build/inline-edit.js', (string) $src );
		$this->assertContains( 'wp-api-fetch', $deps );
		$this->assertSame( [], preg_grep( '/^jquery/', $deps ) );
	}

	/**
	 * A plugin of the family prefixes with a namespace that also starts
	 * "SugarCommerce", and its build is still its own; a plugin outside the
	 * family keeps the name its first segment always gave it.
	 */
	public function test_a_family_plugin_build_is_not_taken_for_the_library(): void {
		$this->assertSame(
			'sugarcommerce-playground-vendor-sugarcommerce-list-tables',
			Runtime::prefix_for( 'SugarCommerce\\Playground\\Vendor\\SugarCommerce\\ListTables\\Utils' )
		);
		$this->assertNotSame(
			Runtime::prefix_for( 'SugarCommerce\\Playground\\Vendor\\SugarCommerce\\ListTables\\Utils' ),
			Runtime::prefix_for( 'SugarCommerce\\Members\\Vendor\\SugarCommerce\\ListTables\\Utils' ),
			'Two family plugins share a name.'
		);
		$this->assertSame( 'sugarcart-sugarcommerce-list-tables', Runtime::prefix_for( 'SugarCart\\Vendor\\SugarCommerce\\ListTables\\Utils' ) );
		$this->assertSame( 'sugarcommerce-list-tables', Runtime::prefix_for( '\\SugarCommerce\\ListTables\\Utils\\' ) );
	}

	/**
	 * A plugin that bundles the packages into its own Lib namespace is named
	 * for every segment before Lib, so two plugins of one vendor are two
	 * builds; a one-segment Lib, a prefix and an unprefixed copy keep their
	 * names.
	 */
	public function test_a_plugins_own_lib_namespace_names_the_build(): void {
		$this->assertSame( 'arraypress-edd-fraudfilter-sugarcommerce-list-tables', Runtime::prefix_for( 'ArrayPress\\EDD\\FraudFilter\\Lib\\ListTables\\Utils' ) );
		$this->assertNotSame(
			Runtime::prefix_for( 'ArrayPress\\EDD\\FraudFilter\\Lib\\ListTables\\Utils' ),
			Runtime::prefix_for( 'ArrayPress\\EDD\\SalePrices\\Lib\\ListTables\\Utils' ),
			'Two plugins of one vendor share a name.'
		);
		$this->assertSame( 'playground-sugarcommerce-list-tables', Runtime::prefix_for( 'Playground\\Lib\\ListTables\\Utils' ), 'A one-segment Lib changed its name.' );
		$this->assertSame( 'sugarcart-sugarcommerce-list-tables', Runtime::prefix_for( 'SugarCart\\Vendor\\SugarCommerce\\ListTables\\Utils' ), 'A prefix changed its name.' );
		$this->assertSame( 'sugarcommerce-list-tables', Runtime::prefix_for( 'SugarCommerce\\ListTables\\Utils' ), 'The unprefixed copy changed its name.' );
	}
}
