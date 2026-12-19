<?php
/**
 * Copy Cell
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Cells;

use SugarCommerce\Plugin\Assets;
use SugarCommerce\ListTables\Support\Columns;
use SugarCommerce\ListTables\Utils\Runtime;

defined( 'ABSPATH' ) || exit;

/**
 * Something to paste somewhere else -- a discount code, a licence key -- as
 * a chip with a copy button on it.
 *
 * The text in a monospaced chip, so a code reads as a code; a button after
 * it that copies it, turns into a tick and says "Copied" to a screen reader.
 * A long text is cut short with an ellipsis and copied whole. The script is
 * asked for the first time a cell is drawn, so a list without one loads
 * nothing.
 *
 * @since 1.0.0
 */
final class Copy {

	/**
	 * Whether the script has been asked for on this request.
	 */
	private static bool $enqueued = false;

	/**
	 * The cell.
	 *
	 * @param string               $text What is shown and copied. Not escaped.
	 * @param array<string, mixed> $args {
	 *     @type string $copy  What to copy instead of the text shown.
	 *     @type string $label What the button says to a screen reader;
	 *                         "Copy" and the text by default.
	 * }
	 *
	 * @return string Safe markup, or '' with nothing to copy.
	 * @since 1.0.0
	 */
	public static function render( string $text, array $args = [] ): string {
		$text = trim( $text );

		if ( '' === $text ) {
			return '';
		}

		$copy  = is_string( $args['copy'] ?? null ) && '' !== trim( $args['copy'] ) ? trim( $args['copy'] ) : $text;
		$label = is_string( $args['label'] ?? null ) && '' !== $args['label']
			? $args['label']
			/* translators: %s: what the button copies, such as a discount code. */
			: sprintf( __( 'Copy %s', 'sugarcommerce' ), $copy );

		self::enqueue();

		return sprintf(
			'<span class="sugarcommerce-copy"><code class="sugarcommerce-copy__text" title="%1$s">%2$s</code><button type="button" class="sugarcommerce-copy__button" data-copy="%1$s" data-copied="%3$s" aria-label="%4$s" title="%5$s">%6$s%7$s</button></span>',
			esc_attr( $copy ),
			esc_html( $text ),
			esc_attr__( 'Copied', 'sugarcommerce' ),
			esc_attr( $label ),
			esc_attr__( 'Copy', 'sugarcommerce' ),
			Columns::icon( 'heroicons-outline:square-2-stack', [
				'size' => 14,
				'class' => 'sugarcommerce-copy__icon',
			] ),
			Columns::icon( 'heroicons-outline:check', [
				'size' => 14,
				'class' => 'sugarcommerce-copy__done',
			] )
		);
	}

	/**
	 * The script that copies, once a request.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function enqueue(): void {
		if ( self::$enqueued || ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}

		self::$enqueued = true;

		Assets::enqueue_built_script( Runtime::handle( 'copy' ), __FILE__, 'copy', [ 'wp-a11y' ] );
	}
}
