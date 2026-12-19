<?php
/**
 * Column Rendering
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Traits\Table;

use SugarCommerce\ListTables\Support\FlyoutLink;
use SugarCommerce\ListTables\Editing\InlineChecklist;
use SugarCommerce\ListTables\InlineEdit;

use SugarCommerce\ListTables\Editing\Reorder;
use SugarCommerce\ListTables\Support\Request;
use SugarCommerce\ListTables\Support\Row;
use SugarCommerce\ListTables\Toggle;

use SugarCommerce\ListTables\Support\Columns;
use SugarCommerce\ListTables\Tables;

/**
 * Turning one value from one row into one cell.
 *
 * A column is drawn from a callback if the table gave one, from a structured
 * definition if it gave that, and otherwise from what the column's own name
 * suggests it is — `email` is an email, `created_at` is a date. Guessing is
 * convenient and quietly fragile, which is why the detection rules are pinned
 * down by tests rather than left to be discovered.
 *
 * Everything here escapes. A list table prints hundreds of cells straight out
 * of a database row, and one that does not escape is one XSS per column.
 *
 * @since 1.0.0
 */
trait ColumnRenderer {

    /**
     * Default column renderer
     *
     * Renders column content when no specific column_* method exists.
     * Checks for configured callbacks, then falls back to automatic
     * formatting based on column name patterns.
     *
     * @param object $item        Data object (typically a BerlinDB Row).
     * @param string $column_name Column identifier.
     *
     * @return string Rendered column HTML content.
     * @since 1.0.0
     *
     */
    #[\Override]
    public function column_default( $item, $column_name ) {
        // Check for column-specific config
        if ( isset( $this->config['columns'][ $column_name ] ) ) {
            $column_config = $this->config['columns'][ $column_name ];

            if ( is_array( $column_config ) ) {
                // A deferred column nobody is looking at, a person, one
                // thing the row names; see CellRenderer.
                $shared = $this->shared_cell( $column_config, $item, (string) $column_name );

                if ( null !== $shared ) {
                    return $shared;
                }

                // A switch that saves itself; see Toggle.
                if ( isset( $column_config['toggle'] ) && is_array( $column_config['toggle'] ) ) {
                    return Toggle::cell( $this->id, (string) $column_name, $this->config, $item );
                }
            }

            // The column a reorderable list's handle is in; see Reorder.
            $reorder = Reorder::config( $this->config );

            if ( null !== $reorder && $reorder['column'] === $column_name ) {
                $offset = max( 0, Request::count( 'paged', 1 ) - 1 ) * $this->per_page;

                return Reorder::cell( $this->id, $this->config, $item, $offset );
            }

            if ( is_array( $column_config ) ) {
                // Structured format with before/title/after/link
                if ( isset( $column_config['title'] ) ) {
                    return $this->render_structured_column( $column_config, $item );
                }

                // Legacy callback format (still supported)
                if ( isset( $column_config['callback'] ) && is_callable( $column_config['callback'] ) ) {
                    return call_user_func( $column_config['callback'], $item );
                }

                // Value resolver — transform the value before auto-formatting
                if ( isset( $column_config['value'] ) && is_callable( $column_config['value'] ) ) {
                    $value = call_user_func( $column_config['value'], $item );

                    return $this->auto_format_column( $column_name, $value, $item );
                }
            }
        }

        // A getter, a property or an array key — whichever the row has.
        // method_exists() and property_exists() both throw a TypeError on an
        // array, so a column with no callback used to fatal for any table
        // whose query returned arrays.
        if ( Row::has( $item, $column_name ) ) {
            return $this->auto_format_column( $column_name, Row::get( $item, $column_name ), $item );
        }

        // No value found
        return Columns::render_empty();
    }

    /**
     * Render a structured column with before/title/after/link support
     *
     * Allows columns to be defined with separate components:
     * - `before`: Content before the title (e.g., avatar)
     * - `title`: The main clickable title text
     * - `after`: Content after the title
     * - `link`: How to link the title ('view_flyout', 'edit_flyout', callable, or URL)
     *
     * @param array  $config Column configuration.
     * @param object $item   Data object.
     *
     * @return string Rendered column HTML.
     * @since 1.0.0
     *
     */
    private function render_structured_column( array $config, $item ): string {
        $output = '';

        // Render "before" content (e.g., avatar)
        //
        // Wrapped, because an avatar and a title emitted as bare siblings
        // stack: the title is a block-level <strong> in most themes, and a
        // A 40px image followed by a block-level title puts the name
        // underneath the picture rather than beside it. Core floats the
        // equivalent -- `.column-username img` in list-tables.css -- and the
        // stylesheet here does the same for a primary column's image, so a
        // consumer supplying one does not have to write the CSS.
        if ( isset( $config['before'] ) ) {
            $before = is_callable( $config['before'] )
                    ? call_user_func( $config['before'], $item )
                    : $config['before'];

            if ( '' !== (string) $before ) {
                /*
                 * Unwrapped, and followed by a space, which is exactly what
                 * users.php does:
                 *
                 *     $avatar = get_avatar( $user_object->ID, 32 );
                 *     ... "$avatar $edit"
                 *
                 * A span around it took the float, leaving the image inside
                 * it floated a second time by the rule meant for the image,
                 * and carried a border radius and a block display that no
                 * avatar in the admin has. Bare, one rule applies, and it is
                 * core's own.
                 */
                $output .= $before . ' ';
            }
        }

        // Render title (with optional link)
        $title = '';
        if ( isset( $config['title'] ) ) {
            if ( is_callable( $config['title'] ) ) {
                $title = call_user_func( $config['title'], $item );
            } else {
                $title = $config['title'];
            }
        }

        if ( ! empty( $title ) ) {
            $title_html = $this->render_column_title_link( $config, $item, $title );
            $title_html = $this->with_states( $title_html, $config, $item );
            $output     .= $title_html;
        }

        // Render "after" content
        if ( isset( $config['after'] ) ) {
            if ( is_callable( $config['after'] ) ) {
                $output .= call_user_func( $config['after'], $item );
            } else {
                $output .= $config['after'];
            }
        }

        return $output;
    }

    /**
     * A title with its states, such as " — Draft", inside its <strong>.
     *
     * Where core puts a post's states (`_post_states()`), and for core's
     * reason: list-tables.css makes the <strong> in a title column a block,
     * so anything after it -- an "after" included -- starts a new line. Inside
     * it, the state reads on the same line as the name, as it does on Posts.
     *
     * The callback returns markup it has escaped itself, empty for none:
     * `' &mdash; <span class="post-state">' . esc_html( $label ) . '</span>'`.
     *
     * @param string $title_html The title, as drawn.
     * @param array  $config     The column's configuration.
     * @param object $item       The row.
     *
     * @return string
     * @since 1.0.0
     */
    private function with_states( string $title_html, array $config, $item ): string {
        if ( ! isset( $config['states'] ) ) {
            return $title_html;
        }

        $states = is_callable( $config['states'] )
            ? (string) call_user_func( $config['states'], $item )
            : (string) $config['states'];

        $close = strrpos( $title_html, '</strong>' );

        if ( '' === $states || false === $close ) {
            return $title_html . $states;
        }

        return substr_replace( $title_html, $states, $close, 0 );
    }

    /**
     * Render the title with optional link
     *
     * Handles different link types including flyouts which need special attributes.
     *
     * @param array  $config Column configuration.
     * @param object $item   Data object.
     * @param string $title  Title text.
     *
     * @return string Title HTML with link if configured.
     * @since 1.0.0
     *
     */
    private function render_column_title_link( array $config, $item, string $title ): string {
        if ( ! isset( $config['link'] ) ) {
            return '<strong>' . esc_html( $title ) . '</strong>';
        }

        $link    = $config['link'];
        $item_id = $this->get_item_id( $item );

        // A callable answers for this row: an address, one of the two
        // panels below, or '' for no link.
        if ( is_callable( $link ) ) {
            $link = (string) call_user_func( $link, $item );
        }

        // View flyout link
        if ( $link === 'view_flyout' && ! empty( $this->config['flyouts']['view'] ) ) {
            return $this->build_flyout_title_link( $this->config['flyouts']['view'], $item_id, $title );
        }

        // Edit flyout link
        if ( $link === 'edit_flyout' && ! empty( $this->config['flyouts']['edit'] ) ) {
            return $this->build_flyout_title_link( $this->config['flyouts']['edit'], $item_id, $title );
        }

        // Direct URL string
        if ( is_string( $link ) && ! empty( $link ) ) {
            return sprintf(
                    '<strong><a class="row-title" href="%s">%s</a></strong>',
                    esc_url( $link ),
                    esc_html( $title )
            );
        }

        return '<strong>' . esc_html( $title ) . '</strong>';
    }

    /**
     * Build a flyout trigger link for column title
     *
     * Made by the flyout library's own class, never a global function; see
     * FlyoutLink for why.
     *
     * @param string $flyout_id Full flyout identifier (e.g., 'ate_view_customer').
     * @param int    $item_id   Item ID.
     * @param string $title     Title text.
     *
     * @return string Flyout link HTML.
     * @since 1.0.0
     *
     */
    private function build_flyout_title_link( string $flyout_id, int $item_id, string $title ): string {
        /*
         * Core's own shape for a row title: the link inside the <strong>,
         * carrying `row-title`. The other way round put a block inside the
         * link -- list-tables.css makes a primary cell's <strong> a block --
         * and a link holding a block has no box of its own, so its focus
         * ring drew as two ticks at the left edge instead of around the
         * words.
         */
        $link = FlyoutLink::get( $flyout_id, $item_id, $title, 'row-title' );

        if ( '' !== $link ) {
            return '<strong>' . $link . '</strong>';
        }

        // No panel to open (or not this user's to open): the name, unlinked.
        return '<strong>' . esc_html( $title ) . '</strong>';
    }

    /**
     * Auto-format column value based on naming patterns
     *
     * Passes the column config directly to the Columns utility, which
     * extracts what it needs (styles, size, decimals, etc.).
     *
     * @param string $column_name Column identifier.
     * @param mixed  $value       Raw column value.
     * @param object $item        Data object for context.
     *
     * @return string Formatted HTML content.
     * @since 1.0.0
     */
    private function auto_format_column( string $column_name, $value, $item ): string {
        $config = $this->config['columns'][ $column_name ] ?? [];
        $config = is_array( $config ) ? $config : [];

        // Build filter URL if configured
        if ( ! empty( $config['filter'] ) && is_object( $value ) ) {
            $filter_key = $config['filter'];
            $filter_id  = method_exists( $value, 'get_id' ) ? $value->get_id() : null;

            if ( $filter_id ) {
                $config['_filter_url'] = Tables::page_url( $this->config, [ $filter_key => $filter_id ] );
            }
        }

        // How this person wants the table's dates said; see ListDate.
        $config['_date_mode'] = $this->date_mode();

        return Columns::auto_format(
                $column_name,
                $value,
                $item,
                $config
        );
    }

    /**
     * Checkbox column renderer
     *
     * Renders the checkbox for bulk action selection.
     *
     * @param object $item Data object.
     *
     * @return string Checkbox input HTML.
     * @since 1.0.0
     *
     */
    #[\Override]
    public function column_cb( $item ): string {
        $id = $this->get_item_id( $item );

        $checkbox = sprintf(
                '<input type="checkbox" name="%s[]" value="%s" />',
                esc_attr( Tables::bulk_key( $this->config ) ),
                esc_attr( $id )
        );

        $bulk  = InlineEdit::has_bulk_edit( $this->config );
        $quick = InlineEdit::has_quick_edit( $this->config );

        if ( ! $bulk && ! $quick ) {
            return $checkbox;
        }

        // The title the bulk editor lists this row under, and the quick
        // editor opens with. Kept as its own hidden node rather than scraped
        // out of the rendered title cell, which by then contains row actions,
        // a thumbnail and whatever else a column decided to draw.
        //
        // Read through Row::get because a row is very often an array --
        // get_results() with ARRAY_A, or a plugin that never had objects --
        // and `$item->title` on one of those is a fatal, not an empty string.
        $title = '';

        foreach ( [ 'title', 'name', 'label' ] as $property ) {
            $value = (string) Row::get( $item, $property, '' );

            if ( '' !== $value ) {
                $title = $value;
                break;
            }
        }

        // What each field currently is, so the quick editor opens showing the
        // row as it stands rather than blank.
        //
        // A checklist's from either editor, not only Quick Edit's: the bulk
        // row reads every ticked row's list to decide which boxes open
        // ticked and which half-ticked, as core counts a post's categories.
        $values = [];

        $fields = $quick ? InlineEdit::fields( $this->id, $this->config, 'quick_edit' ) : [];

        if ( $bulk ) {
            $fields += array_filter(
                InlineEdit::fields( $this->id, $this->config, 'bulk_edit' ),
                static fn( $field ): bool => InlineChecklist::is( (array) $field )
            );
        }

        foreach ( $fields as $name => $field ) {
            $values[ $name ] = InlineChecklist::is( (array) $field )
                ? InlineChecklist::row_value( (array) $field, $item, (string) $name )
                : (string) Row::get( $item, (string) $name, '' );
        }

        // The Quick Edit fields this row does not have, by name, for the
        // script to hide and leave unposted. See InlineEdit::applies().
        $off = $quick ? InlineEdit::not_for( InlineEdit::fields( $this->id, $this->config, 'quick_edit' ), $item ) : [];

        if ( [] !== $off ) {
            $values['row_off'] = implode( ' ', $off );
        }

        return $checkbox . InlineEdit::inline_data( (int) $id, $title, $values );
    }
}
