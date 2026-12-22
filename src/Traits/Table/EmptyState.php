<?php
/**
 * The Empty Table
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Traits\Table;

use SugarCommerce\Support\Site;
use SugarCommerce\ListTables\Support\Columns;
use SugarCommerce\ListTables\Support\FlyoutLink;

/**
 * What to show when there is nothing to show.
 *
 * Two different nothings, and they need different words. A table with no rows
 * at all is a table waiting to be filled in, and gets an explanation and a
 * button. A search that matched nothing is a table that is working correctly,
 * and telling that user to add their first item is telling them the wrong
 * thing — they want the search cleared.
 *
 * @since 1.0.0
 */
trait EmptyState {

    /**
     * Display the table or the empty state
     *
     * Overrides the parent display() method to render a styled empty state
     * with a call-to-action when the table has zero items total (not filtered).
     * When the table is empty due to search or filters, the standard "no items"
     * message is shown instead.
     *
     * The empty state follows the same pattern used in WooCommerce and WordPress
     * core post type screens when no content exists yet.
     *
     * @since 1.0.0
     */
    #[\Override]
    public function display(): void {
        // Only show empty state when table is truly empty (no filters/search active)
        if ( $this->should_show_empty_state() ) {
            $this->render_empty_state();

            return;
        }

        if ( $this->in_calendar() ) {
            $this->display_calendar();

            return;
        }

        parent::display();
    }

    /**
     * Determine whether the empty state CTA should be shown
     *
     * Returns true only when the table has zero total items and no
     * search or filter is active (a status view is not a filter). When search/filters produce zero
     * results, the standard no_items() message is more appropriate.
     *
     * @return bool True if the empty state should be rendered.
     * @since 1.0.0
     */
    private function should_show_empty_state(): bool {
        // Must have no items
        if ( ! empty( $this->items ) ) {
            return false;
        }

        // Must have zero total (not just filtered to zero)
        $total = (int) ( $this->counts['total'] ?? 0 );
        if ( $total > 0 ) {
            return false;
        }

        // Must not be searching or filtering. A status view is neither: the
        // total is nought, so the table is empty whichever view is showing,
        // and a table whose views are lists of their own counts only the
        // one showing -- its own empty state is the one that applies.
        if ( ! empty( $this->get_search() ) ) {
            return false;
        }

        if ( $this->has_active_filters() ) {
            return false;
        }

        return true;
    }

    /**
     * Render the empty state with call-to-action
     *
     * Displays a centered message with optional icon, heading, description,
     * and action button when the table has no items. The button inherits
     * from the add_button configuration if no explicit empty_state config
     * is provided.
     *
     * Configuration via 'empty_state' key:
     * - `icon`        (string)          A `set:name` icon ('heroicons-outline:inbox', the
     *                                   default) or a Dashicons name ('dashicons-cart'); '' for none
     * - `heading`     (string)          Main heading text (auto-generated from labels if empty)
     * - `description` (string)          Subtext below the heading
     * - `button`      (string|callable) Override for add_button behavior
     * - `link`        (array)           A place to read more: [ 'text', 'url' ]
     *
     * @since 1.0.0
     */
    private function render_empty_state(): void {
        $empty_state = $this->config['empty_state'] ?? [];
        $singular    = $this->config['labels']['singular'] ?? 'item';
        $plural      = $this->config['labels']['plural'] ?? 'items';

        // Resolve heading
        $heading = $empty_state['heading'] ?? '';
        if ( empty( $heading ) ) {
            $heading = ! empty( $this->config['labels']['not_found'] )
                    ? $this->config['labels']['not_found']
                    : sprintf(
                    /* translators: %s: plural item label */
                            __( 'No %s yet.', 'sugarcommerce' ),
                            $plural
                    );
        }

        // Resolve description
        $description = $empty_state['description'] ?? '';
        if ( empty( $description ) ) {
            $description = sprintf(
            /* translators: %s: singular item label */
                    __( 'Create your first %s to get started.', 'sugarcommerce' ),
                    $singular
            );
        }

        // Resolve icon
        $icon = Columns::icon( $empty_state['icon'] ?? 'heroicons-outline:inbox' );

        // Resolve button — explicit empty_state button overrides add_button
        $button_config = $empty_state['button'] ?? $this->config['add_button'] ?? '';
        $add_new_label = $this->config['labels']['add_new'] ?? '';

        ?>
        <div class="list-table-empty-state">
            <?php if ( ! empty( $icon ) ) : ?>
                <div class="list-table-empty-state__icon">
                    <?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by sugarcommerce/fields' Icons::render(). ?>
                </div>
            <?php endif; ?>

            <h2 class="list-table-empty-state__heading">
                <?php echo esc_html( $heading ); ?>
            </h2>

            <?php if ( ! empty( $description ) ) : ?>
                <p class="list-table-empty-state__description">
                    <?php echo esc_html( $description ); ?>
                </p>
            <?php endif; ?>

            <?php if ( ! empty( $button_config ) && ! empty( $add_new_label ) ) : ?>
                <div class="list-table-empty-state__action">
                    <?php $this->render_empty_state_button( $button_config, $add_new_label ); ?>
                </div>
            <?php endif; ?>

            <?php
            /*
             * Somewhere to read more. Its own element rather than markup
             * inside the description, because the description is escaped --
             * a link written into it comes out as the text of an anchor tag
             * rather than as a link, which is the sort of thing nobody
             * notices until a screenshot arrives.
             */
            $link = $empty_state['link'] ?? [];

            if ( ! empty( $link['text'] ) && ! empty( $link['url'] ) ) :
                $external = 0 === strpos( (string) $link['url'], 'http' ) && ! Site::is_own_url( (string) $link['url'] );
                ?>
                <p class="list-table-empty-state__link">
                    <a href="<?php echo esc_url( (string) $link['url'] ); ?>"
                        <?php if ( $external ) : ?>
                            target="_blank" rel="noopener noreferrer"
                        <?php endif; ?>
                    >
                        <?php echo esc_html( (string) $link['text'] ); ?>
                        <?php if ( $external ) : ?>
                            <span class="screen-reader-text">
                                <?php esc_html_e( '(opens in a new tab)', 'sugarcommerce' ); ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render the empty state action button
     *
     * Supports the same formats as add_button: callable, URL string,
     * or flyout ID string.
     *
     * @param string|callable $button_config Button configuration.
     * @param string          $label         Button text.
     *
     * @since 1.0.0
     */
    private function render_empty_state_button( $button_config, string $label ): void {
        // Callable — full control. Through kses rather than printed raw: it
        // is markup this library did not build, and whatever a filter put
        // into it comes out here.
        if ( is_callable( $button_config ) ) {
            echo wp_kses_post( call_user_func( $button_config ) );

            return;
        }

        // URL string — render as link button
        if ( is_string( $button_config ) && filter_var( $button_config, FILTER_VALIDATE_URL ) ) {
            printf(
                    '<a href="%s" class="button button-primary">%s</a>',
                    esc_url( $button_config ),
                    esc_html( $label )
            );

            return;
        }

        // String — assume flyout ID
        if ( is_string( $button_config ) ) {
            $button = FlyoutLink::button( $button_config, [
				'text'  => $label,
				'class' => 'button button-primary',
				'icon'  => 'heroicons-outline:plus',
            ] );
            echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the flyout library as it was built.
        }
    }

    /**
     * Display message when no items found
     *
     * Shows contextual message based on current filters/search.
     * This is only called when items exist but filters/search returned
     * zero results — the true empty state is handled by render_empty_state().
     *
     * @since 1.0.0
     */
    #[\Override]
    public function no_items(): void {
        $search = $this->get_search();
        $plural = $this->config['labels']['plural'] ?? 'items';

        // Custom messages from config
        if ( ! empty( $search ) && ! empty( $this->config['labels']['not_found_search'] ) ) {
            $message = $this->config['labels']['not_found_search'];
        } elseif ( ! empty( $this->config['labels']['not_found'] ) ) {
            $message = $this->config['labels']['not_found'];
        } else {
            // Default contextual messages
            if ( ! empty( $search ) ) {
                $message = sprintf(
                /* translators: %s: plural item label */
                        __( 'No %s found for your search.', 'sugarcommerce' ),
                        $plural
                );
            } elseif ( ! empty( $this->status ) ) {
                $status_label = \SugarCommerce\StatusBadge\StatusBadge::format_label( $this->status );
                $message      = sprintf(
                /* translators: 1: status label, 2: plural item label */
                        __( 'No %1$s %2$s found.', 'sugarcommerce' ),
                        strtolower( $status_label ),
                        $plural
                );
            } else {
                $message = sprintf(
                /* translators: %s: plural item label */
                        __( 'No %s found.', 'sugarcommerce' ),
                        $plural
                );
            }
        }

        echo esc_html( $message );
    }
}
