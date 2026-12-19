<?php
/**
 * Tabs Between Lists
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables;

/**
 * Two or more lists that are one subject, side by side under each one's
 * heading -- Collections | Tags, Reviews | Questions -- with what waits on
 * each in a bubble:
 *
 *     'tabs' => [
 *         'label' => __( 'Reviews and questions', 'my-plugin' ),
 *         'title' => __( 'Waiting for you', 'my-plugin' ),
 *         'items' => [
 *             'my_reviews'   => [ 'label' => __( 'Reviews', 'my-plugin' ), 'count' => fn (): int => my_waiting_reviews() ],
 *             'my_questions' => [ 'label' => __( 'Questions', 'my-plugin' ) ],
 *         ],
 *     ],
 *
 * Each item is a registered list, by its id, linked to its page; the one
 * being drawn is marked current. `count` may be a callable, asked only as
 * the tabs are drawn; nought draws no bubble. `label` names the group for a
 * screen reader, `title` is the bubble's tooltip. Give every list in the
 * group the same `tabs`.
 *
 * @since 1.0.0
 */
final class Tabs {

	/**
	 * The tabs, under a list's heading.
	 *
	 * @param string               $id     The list being drawn.
	 * @param array<string, mixed> $config Its configuration.
	 *
	 * @return string Markup; empty for a list with no tabs.
	 * @since 1.0.0
	 */
	public static function render( string $id, array $config ): string {
		$tabs  = (array) ( $config['tabs'] ?? [] );
		$items = (array) ( $tabs['items'] ?? [] );

		if ( count( $items ) < 2 ) {
			return '';
		}

		$html = '';

		foreach ( $items as $table_id => $item ) {
			$table = $table_id === $id ? $config : Tables::get_table( (string) $table_id );

			if ( null === $table ) {
				continue;
			}

			$item  = (array) $item;
			$count = $item['count'] ?? 0;
			$count = (int) ( is_callable( $count ) ? $count() : $count );
			$here  = $table_id === $id;

			$html .= sprintf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s%5$s</a>',
				esc_url( Tables::page_url( $table ) ),
				$here ? ' nav-tab-active' : '',
				$here ? ' aria-current="page"' : '',
				esc_html( (string) ( $item['label'] ?? $table['labels']['title'] ?? '' ) ),
				$count > 0 ? sprintf(
					' <span class="sugarcommerce-list-tables-tabs__count wp-ui-notification"%1$s>%2$s</span>',
					'' === (string) ( $tabs['title'] ?? '' ) ? '' : ' title="' . esc_attr( (string) $tabs['title'] ) . '"',
					esc_html( number_format_i18n( $count ) )
				) : ''
			);
		}

		return sprintf(
			'<nav class="nav-tab-wrapper sugarcommerce-list-tables-tabs" aria-label="%1$s">%2$s</nav>',
			esc_attr( (string) ( $tabs['label'] ?? '' ) ),
			$html
		);
	}
}
