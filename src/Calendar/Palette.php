<?php
/**
 * Colours that are told apart.
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

defined( 'ABSPATH' ) || exit;

/**
 * A set of colours for a calendar's `color`, for what has none of its own:
 * the first few are the furthest apart. An entry is drawn on a light tint
 * of its colour, in a dark shade of it, so any colour can be read.
 *
 * @since 1.0.0
 */
final class Palette {

	/**
	 * The colours.
	 *
	 * @since 1.0.0
	 */
	public const array COLORS = [ '#2374d8', '#16975a', '#d08400', '#c23b8d', '#7650d6', '#0c98a8', '#d4552b', '#6f8a12', '#8d6544', '#4b5a7a' ];

	/**
	 * One of them, going round again after the last.
	 *
	 * @param int $at Which, from nought.
	 *
	 * @return string `#2374d8`.
	 * @since 1.0.0
	 */
	public static function pick( int $at ): string {
		return self::COLORS[ max( 0, $at ) % count( self::COLORS ) ];
	}

	/**
	 * A colour, or '' for what is not one.
	 *
	 * @param mixed $color What was said.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function clean( mixed $color ): string {
		return is_string( $color ) ? (string) sanitize_hex_color( $color ) : '';
	}
}
