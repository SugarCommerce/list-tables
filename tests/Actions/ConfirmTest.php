<?php
/**
 * Row actions that ask first.
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Tests\Actions;

use SugarCommerce\ListTables\Outcome;
use SugarCommerce\ListTables\Support\Confirm;
use SugarCommerce\ListTables\Table;
use SugarCommerce\ListTables\Tables;
use PHPUnit\Framework\TestCase;

/**
 * An action with a `confirm` asks in the link's dialog, whose OK answers on
 * the way out, and the server will not act without the answer -- it asks
 * on a page of its own instead. A Delete declared with a `condition` is
 * offered, and carried out, only where the condition holds.
 */
final class ConfirmTest extends TestCase {

	/**
	 * A clean request between tests.
	 */
	protected function setUp(): void {
		rt_reset_globals();

		$_GET     = [];
		$_REQUEST = [];

		Outcome::reset();
	}

	/**
	 * A table of rows 5 and 6, whose refund asks, and whose Delete is only
	 * for row 6.
	 *
	 * @param array<int, int> $ran     Filled with the rows refunded.
	 * @param array<int, int> $deleted Filled with the rows deleted.
	 *
	 * @return void
	 */
	private function register( ?array &$ran = null, ?array &$deleted = null ): void {
		$ran     = [];
		$deleted = [];
		$rows    = [
			5 => (object) [
				'id' => 5,
				'name' => 'Kit',
				'test' => false,
			],
			6 => (object) [
				'id' => 6,
				'name' => 'Pad',
				'test' => true,
			],
		];

		Tables::register(
			'demo',
			[
				'menu_slug'   => 'demo',
				'labels'      => [
					'singular' => 'item',
					'plural' => 'items',
				],
				'columns'     => [ 'name' => 'Name' ],
				'row_actions' => [
					'refund' => [
						'label'   => 'Refund',
						'confirm' => static fn( object $row ): string => "Refund {$row->name}?",
						'handler' => function ( int $id ) use ( &$ran ) {
							$ran[] = $id;

							return true;
						},
					],
					'delete' => [
						'condition' => static fn( object $row ): bool => $row->test,
						'confirm'   => static fn( object $row ): string => "Delete the test {$row->name}?",
						'refused'   => static fn( object $row ): string => "{$row->name} is live",
					],
				],
				'callbacks'   => [
					'get_items' => static fn() => array_values( $rows ),
					'get_item'  => static fn( int $id ) => $rows[ $id ] ?? null,
					'delete'    => function ( int $id ) use ( &$deleted ): bool {
						$deleted[] = $id;

						return true;
					},
				],
			]
		);
	}

	/**
	 * The row actions under a row.
	 *
	 * @param int $id The row.
	 *
	 * @return string
	 */
	private function actions( int $id ): string {
		$table  = new Table( 'demo', (array) Tables::get_table( 'demo' ) );
		$method = new \ReflectionMethod( $table, 'handle_row_actions' );
		$item   = ( Tables::get_table( 'demo' )['callbacks']['get_item'] )( $id );

		return (string) $method->invoke( $table, $item, 'name', 'name' );
	}

	/**
	 * Follow an action's link.
	 *
	 * @param string               $action The action.
	 * @param int                  $id     The row.
	 * @param array<string, mixed> $more   Anything else in the address.
	 *
	 * @return string Where it went, or `asked:` and the page it asked on.
	 */
	private function follow( string $action, int $id, array $more = [] ): string {
		$_GET = [
			'page'     => 'demo',
			'action'   => $action,
			'item'     => (string) $id,
			'_wpnonce' => 'nonce',
		] + $more;

		try {
			Tables::process_early_actions();
		} catch ( \RT_Redirected $redirect ) {
			return $redirect->location;
		} catch ( \RuntimeException $died ) {
			return 'asked:' . $died->getMessage();
		}

		return '';
	}

	/**
	 * The link asks, by the row's name, in the page (the row-confirm
	 * script), and its yes answers on the way out; it carries no answer
	 * itself, and no onclick for the browser to ask with.
	 */
	public function test_the_link_asks_and_carries_no_answer(): void {
		$this->register();

		$html = $this->actions( 5 );

		$this->assertMatchesRegularExpression( '/<a href="[^"]*action=refund[^"]*" class="" data-sugarcommerce-confirm="Refund Kit\?" data-sugarcommerce-confirm-answer="confirmed">Refund<\/a>/', $html );
		$this->assertStringNotContainsString( 'confirmed=1', $html );
		$this->assertStringNotContainsString( 'onclick', $html );
		$this->assertContains( 'sugarcommerce-list-tables-row-confirm', $GLOBALS['rt_enqueued_scripts'] ?? [] );
	}

	/**
	 * Red for an action that takes something away: a delete or trash key,
	 * or one that says so; not for one that says it does not.
	 */
	public function test_red_is_for_taking_away(): void {
		$this->assertTrue( Confirm::danger( [], 'delete' ) );
		$this->assertTrue( Confirm::danger( [], 'trash' ) );
		$this->assertTrue( Confirm::danger( [ 'danger' => true ], 'refund' ) );
		$this->assertFalse( Confirm::danger( [], 'refund' ) );
		$this->assertFalse( Confirm::danger( [ 'danger' => false ], 'delete' ) );
		$this->assertStringContainsString( ' data-sugarcommerce-confirm-danger="1"', Confirm::attributes( 'Gone?', true, true ) );
		$this->assertStringNotContainsString( 'answer', Confirm::attributes( 'Leave?', false ) );
		$this->assertSame( '', Confirm::attributes( '' ) );
	}

	/**
	 * Without the answer nothing happens: the server asks on a page, whose
	 * button carries the answer, the nonce and the row.
	 */
	public function test_without_the_answer_it_asks_and_does_nothing(): void {
		$this->register( $ran );

		$asked = $this->follow( 'refund', 5 );

		$this->assertStringStartsWith( 'asked:<p>Refund Kit?</p>', $asked );
		$this->assertMatchesRegularExpression( '/href="[^"]*action=refund&(amp;)?item=5&(amp;)?_wpnonce=nonce&(amp;)?confirmed=1"/', $asked );
		$this->assertSame( [], $ran );
	}

	/**
	 * With it, the action runs.
	 */
	public function test_with_the_answer_it_acts(): void {
		$this->register( $ran );

		$this->assertStringNotContainsString( 'asked:', $this->follow( 'refund', 5, [ 'confirmed' => '1' ] ) );
		$this->assertSame( [ 5 ], $ran );
	}

	/**
	 * A declared Delete is offered only where its condition holds, asks
	 * its own question, and no other Delete is added in its place.
	 */
	public function test_a_declared_delete_is_offered_where_its_condition_holds(): void {
		$this->register();

		$this->assertStringNotContainsString( 'Delete', $this->actions( 5 ) );

		$html = $this->actions( 6 );

		$this->assertStringContainsString( 'class="delete-link" data-sugarcommerce-confirm="Delete the test Pad?" data-sugarcommerce-confirm-answer="confirmed" data-sugarcommerce-confirm-danger="1"', $html );
		$this->assertSame( 1, substr_count( $html, 'action=delete' ) );
	}

	/**
	 * And carried out only there, and only once answered.
	 */
	public function test_a_declared_delete_is_refused_where_it_is_not_offered(): void {
		$this->register( $ran, $deleted );

		$this->assertStringStartsWith( 'asked:<p>Delete the test Pad?</p>', $this->follow( 'delete', 6 ) );
		$this->assertSame( [], $deleted );

		$this->follow( 'delete', 5, [ 'confirmed' => '1' ] );
		$this->assertSame( [], $deleted, 'Row 5 is not one its Delete is offered on.' );
		$this->assertSame( [ 5 => 'Kit is live' ], Outcome::failed(), 'Refused, and why.' );

		$this->follow( 'delete', 6, [ 'confirmed' => '1' ] );
		$this->assertSame( [ 6 ], $deleted );
	}

	/**
	 * A reason a handler gave is kept when the library then says the row
	 * failed with none.
	 */
	public function test_a_handlers_reason_is_not_wiped(): void {
		Outcome::fail( 3, 'Order #3 is live' );
		Outcome::fail( 3 );

		$this->assertSame( [ 3 => 'Order #3 is live' ], Outcome::failed() );
	}

	/**
	 * A label of two words is one piece, as core writes "Quick&nbsp;Edit":
	 * a narrow column breaks between actions, never inside one.
	 */
	public function test_a_label_does_not_break_inside(): void {
		$this->register();

		Tables::register(
			'demo',
			array_merge(
				(array) Tables::get_table( 'demo' ),
				[
					'row_actions' => [
						'resend' => [
							'label'   => 'Resend receipt',
							'handler' => static fn() => true,
						],
						'delete' => [
							'label' => 'Delete for good',
						],
					],
				]
			)
		);

		$html = $this->actions( 6 );

		$this->assertStringContainsString( ">Resend\u{00A0}receipt</a>", $html );
		$this->assertStringContainsString( ">Delete\u{00A0}for\u{00A0}good</a>", $html );
	}

	/**
	 * A table whose Reject asks for a reason and an optional date, and
	 * hands what was typed to its handler.
	 *
	 * @param array<int, array<string, string>> $got Filled with what each run was handed.
	 *
	 * @return void
	 */
	private function register_reject( ?array &$got = null ): void {
		$got  = [];
		$rows = [ 5 => (object) [ 'id' => 5, 'name' => 'Kit', 'test' => false ] ];

		Tables::register(
			'demo',
			[
				'menu_slug'   => 'demo',
				'labels'      => [ 'singular' => 'item', 'plural' => 'items' ],
				'columns'     => [ 'name' => 'Name' ],
				'row_actions' => [
					'reject' => [
						'label'   => 'Reject',
						'fields'  => [
							'note'  => [ 'label' => 'Why', 'type' => 'textarea', 'required' => true, 'value' => static fn( object $row ): string => "About {$row->name}" ],
							'until' => [ 'label' => 'Until', 'type' => 'date', 'description' => 'Empty for never.' ],
							'kind'  => [ 'label' => 'Kind', 'options' => [ 'a' => 'A', 'b' => 'B' ] ],
						],
						'handler' => function ( int $id, array $config, array $answers ) use ( &$got ) {
							$got[] = $answers;

							return true;
						},
					],
				],
				'callbacks'   => [
					'get_items' => static fn() => array_values( $rows ),
					'get_item'  => static fn( int $id ) => $rows[ $id ] ?? null,
				],
			]
		);
	}

	/**
	 * The link carries its boxes for the dialog, its question the label
	 * when it names none, and a starting value worked out for the row.
	 */
	public function test_an_action_with_fields_carries_them_on_its_link(): void {
		$this->register_reject();

		$html = $this->actions( 5 );

		$this->assertStringContainsString( 'data-sugarcommerce-confirm="Reject"', $html );
		$this->assertStringContainsString( 'data-sugarcommerce-confirm-into="answers"', $html );
		$this->assertSame( 1, preg_match( '/data-sugarcommerce-confirm-fields="([^"]*)"/', $html, $match ) );

		$fields = json_decode( html_entity_decode( $match[1], ENT_QUOTES ), true );

		$this->assertSame( [ 'note', 'until', 'kind' ], array_column( $fields, 'name' ) );
		$this->assertSame( 'About Kit', $fields[0]['value'] );
		$this->assertTrue( $fields[0]['multiline'] );
		$this->assertTrue( $fields[0]['required'] );
		$this->assertSame( 'date', $fields[1]['type'] );
		$this->assertSame( 'Empty for never.', $fields[1]['description'] );
		$this->assertSame( [ [ 'value' => 'a', 'label' => 'A' ], [ 'value' => 'b', 'label' => 'B' ] ], $fields[2]['options'] );
	}

	/**
	 * Without the answer, or without a box that must be filled in, the
	 * server asks on a page of its own: a form that sends the list's
	 * address, the action and the boxes.
	 */
	public function test_without_what_it_asks_for_it_asks_on_a_form(): void {
		$this->register_reject( $got );

		$asked = $this->follow( 'reject', 5 );

		$this->assertStringStartsWith( 'asked:<p>Reject</p><form method="get"', $asked );
		$this->assertStringContainsString( '<input type="hidden" name="action" value="reject" />', $asked );
		$this->assertStringContainsString( '<input type="hidden" name="confirmed" value="1" />', $asked );
		$this->assertStringContainsString( '<input type="hidden" name="page" value="demo" />', $asked );
		$this->assertStringContainsString( 'name="answers[note]" rows="3" class="large-text" required>About Kit</textarea>', $asked );
		$this->assertStringContainsString( 'name="answers[until]" type="date"', $asked );

		$again = $this->follow( 'reject', 5, [ 'confirmed' => '1', 'answers' => [ 'note' => '  ' ] ] );

		$this->assertStringStartsWith( 'asked:', $again, 'A required box left empty is asked again.' );
		$this->assertSame( [], $got );
	}

	/**
	 * Answered, the handler is handed each value cleaned for its type.
	 */
	public function test_what_was_typed_reaches_the_handler_cleaned(): void {
		$this->register_reject( $got );

		$this->follow(
			'reject',
			5,
			[
				'confirmed' => '1',
				'answers'   => [ 'note' => "Torn\nand <b>late</b>", 'until' => '2027-02-30', 'kind' => 'z', 'extra' => 'x' ],
			]
		);

		$this->assertSame( [ [ 'note' => "Torn\nand late", 'until' => '', 'kind' => '' ] ], $got );

		$this->follow( 'reject', 5, [ 'confirmed' => '1', 'answers' => [ 'note' => 'Late', 'until' => '2027-02-28', 'kind' => 'b' ] ] );

		$this->assertSame( [ 'note' => 'Late', 'until' => '2027-02-28', 'kind' => 'b' ], $got[1] );
	}
}
