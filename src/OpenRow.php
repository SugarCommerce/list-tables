<?php
/**
 * Open Row
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables;

use SugarCommerce\ListTables\Support\FlyoutLink;
use SugarCommerce\ListTables\Support\Request;

defined( 'ABSPATH' ) || exit;

/**
 * An address for one row: its list, with the row's panel open over it.
 *
 * A list opens its rows in a panel, and a panel has no address of its own,
 * so there was nothing to send anybody to for "this order" or "the product
 * just made" -- not a redirect after an action, not a link in an email, not
 * an answer to an assistant. The list's own address with `open` on it is
 * one: the list is drawn as it would be, and the row's edit panel (the
 * table's `flyouts['edit']`) opens over it once the page is ready, through
 * the flyout library's `data-flyout-auto`.
 *
 *     add_query_arg( OpenRow::ARG, $id, $list_url )
 *
 * A row action's `handler` that makes a row -- a Duplicate -- returns
 * args() of the new one, and the redirect back to the list carries it.
 *
 * Core tidies the argument out of the address bar once the page has loaded
 * (`removable_query_args`, see Tables::init()). Left in, saving the panel
 * -- which loads the page again -- would open it again, and a copied link
 * would carry it to somebody else.
 *
 * Nothing is drawn for a table without an edit panel, for a row the
 * table's `get_item` cannot find, or for somebody the panel would refuse.
 *
 * @since 1.0.0
 */
final class OpenRow {

	/**
	 * The query argument naming the row.
	 *
	 * @since 1.0.0
	 */
	public const ARG = 'open';

	/**
	 * What a handler returns to have the list it redirects to open a row.
	 *
	 * @param int $id The row.
	 *
	 * @return array<string, int> Nothing for no row.
	 * @since 1.0.0
	 */
	public static function args( int $id ): array {
		return $id > 0 ? [ self::ARG => $id ] : [];
	}

	/**
	 * The trigger that opens the row the address names, hidden: it is
	 * pressed by the flyout library's script, not by anybody.
	 *
	 * @param array $config Table configuration.
	 *
	 * @return string Markup the flyout library escaped as it built it, or
	 *                an empty string when there is nothing to open.
	 * @since 1.0.0
	 */
	public static function trigger( array $config ): string {
		// Digits and nothing else: "-7" is not row 7, whatever absint()
		// would make of it.
		$given  = Request::text( self::ARG );
		$id     = ctype_digit( $given ) ? (int) $given : 0;
		$flyout = (string) ( $config['flyouts']['edit'] ?? '' );

		if ( $id < 1 || '' === $flyout ) {
			return '';
		}

		// A row that is not there would open a panel saying so, over a list
		// that does not have it either. Asked only of a table that can say.
		$get = $config['callbacks']['get_item'] ?? null;

		if ( is_callable( $get ) && ! call_user_func( $get, $id ) ) {
			return '';
		}

		return FlyoutLink::get(
			$flyout,
			$id,
			__( 'Open', 'sugarcommerce' ),
			'hidden',
			[ 'flyout-auto' => '1' ]
		);
	}
}
