<?php
/**
 * The list drawn as a week or a month
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Traits\Table;

use SugarCommerce\ListTables\Calendar\Bar;
use SugarCommerce\ListTables\Calendar\Calendar;
use SugarCommerce\ListTables\Calendar\Grid;
use SugarCommerce\ListTables\Calendar\Hours;

/**
 * What a list with a `calendar` does while it is not a list: asks for the
 * days on show in place of a page, and draws them in place of the table. See
 * Calendar\Calendar.
 *
 * @since 1.0.0
 */
trait CalendarView {

	/**
	 * How it is being looked at, once asked.
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	private ?string $layout = null;

	/**
	 * How it is being looked at.
	 *
	 * @return string One of Calendar's three.
	 * @since 1.0.0
	 */
	private function layout(): string {
		return $this->layout ??= Calendar::layout( $this->id, $this->config );
	}

	/**
	 * Whether that is a calendar.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function in_calendar(): bool {
		return Calendar::LIST !== $this->layout();
	}

	/**
	 * Fetch the rows of the days on show, within the list's own search,
	 * status and filters.
	 *
	 * Nothing is counted for page numbers: there are none.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function prepare_calendar(): void {
		$this->get_counts();

		$get = $this->config['callbacks']['get_items'] ?? null;

		/** This filter is documented in src/Traits/Table/QueryBuilder.php */
		$args = apply_filters(
			"sugarcommerce_table_query_args_{$this->id}",
			Calendar::query( $this->config, array_diff_key( $this->view_args(), [ Calendar::MONTHS => true ] ), Calendar::period( $this->layout() ) ),
			$this->config
		);

		$this->items = is_callable( $get ) ? (array) $get( $args ) : [];
	}

	/**
	 * The page numbers, with the way to the calendar at the far end.
	 *
	 * @param string $which Position: 'top' or 'bottom'.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	#[\Override]
	protected function pagination( $which ) {
		if ( 'top' === $which ) {
			echo Bar::switcher( $this->config, $this->layout() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
		}

		parent::pagination( $which );
	}

	/**
	 * The calendar, under the bar its list has.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function display_calendar(): void {
		$period = Calendar::period( $this->layout() );

		echo '<div class="tablenav top">';

		$this->extra_tablenav( 'top' );

		echo Bar::switcher( $this->config, $this->layout() ) . Bar::pager( $this->config, $period ) . '<br class="clear" /></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
		echo Grid::render( $this->config, $period, $this->items, Hours::all( $this->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
	}
}
