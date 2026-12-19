<?php
/**
 * Row Actions
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Traits\Table;

use SugarCommerce\ListTables\Support\Confirm;
use SugarCommerce\ListTables\Support\FlyoutLink;
use SugarCommerce\ListTables\InlineEdit;
use SugarCommerce\ListTables\Seen\Highlights;

use SugarCommerce\ListTables\Tables;

/**
 * The links under a row: edit, delete, and whatever else a table declared.
 *
 * Each is built with the capability it demands and a nonce named for the
 * action and the row — a row action is a link, so without both it is a URL
 * anyone can be talked into visiting.
 *
 * Delete is added automatically when a table has a delete callback and has
 * not declared one itself, because a table that can delete and shows no way
 * to is a table with a missing feature rather than a deliberate one.
 *
 * @since 1.0.0
 */
trait RowActions {

    /**
     * Handle row actions for primary column
     *
     * Builds and renders row actions (Edit, View, Delete, etc.) that appear
     * on hover below the primary column content.
     *
     * @param object $item        Data object.
     * @param string $column_name Current column being rendered.
     * @param string $primary     Primary column identifier.
     *
     * @return string Row actions HTML (empty for non-primary columns).
     * @since 1.0.0
     *
     */
    #[\Override]
    protected function handle_row_actions( $item, $column_name, $primary ) {
        // Only show actions on primary column
        if ( $column_name !== $primary ) {
            return '';
        }

        $item_id = $this->get_item_id( $item );
        $actions = [];

        // Build actions from config or callback
        if ( is_callable( $this->config['row_actions'] ) ) {
            $actions = call_user_func( $this->config['row_actions'], $item, $item_id );
        } else {
            $actions = $this->build_row_actions( $item, $item_id );
        }

        // Auto-add delete action if delete callback exists and no explicit delete action
        if ( $this->should_add_auto_delete_action( $actions ) ) {
            $actions['delete'] = $this->build_delete_action( $item_id );
        }

        // Quick Edit is added here rather than being configured, because a
        // table declaring `quick_edit` fields has already said it wants it --
        // and a set of fields with nothing to open them is a feature that
        // silently does not exist.
        $quick = InlineEdit::has_quick_edit( $this->config )
                ? [
                    'inline hide-if-no-js' => sprintf(
                            '<button type="button" class="button-link editinline" aria-label="%s" aria-expanded="false">%s</button>',
                            esc_attr__( 'Quick edit this item inline', 'sugarcommerce' ),
                            esc_html__( 'Quick&nbsp;Edit', 'sugarcommerce' )
                    ),
                ]
                : [];

        // A list with Quick Edit is a list like Posts, and reads in core's
        // order: Edit, Quick Edit, Delete (core's Trash), then everything
        // else -- View, Preview, an add-on's own. A list without it keeps
        // the order it gave, with Delete last.
        if ( [] !== $quick ) {
            $edit   = array_intersect_key( $actions, [ 'edit' => true ] );
            $delete = array_intersect_key( $actions, [ 'delete' => true ] );

            $actions = array_merge(
                    $edit,
                    $quick,
                    $delete,
                    array_diff_key( $actions, $edit, $delete )
            );
        }

        /**
         * Filter row actions for a specific table
         *
         * @param array  $actions Row action links.
         * @param object $item    Data object.
         *
         * @since 1.0.0
         *
         */
        $actions = apply_filters( "sugarcommerce_table_row_actions_{$this->id}", $actions, $item );

        // What a lit row is, for whoever cannot see its colour: read aloud
        // in the row's first cell, after its content. See Seen\Highlights.
        // Core draws the button that opens a row on a phone inside
        // row_actions(), and draws nothing at all for a row without any --
        // so on a phone such a row showed its first column and no way to
        // see the rest. A row with nothing to do still gets the button.
        $links = [] === $actions ? self::toggle_button() : $this->row_actions( $actions );

        return Highlights::announce( $this->id, $item ) . $links;
    }

    /**
     * Core's button that opens a row's other columns on a phone, as
     * WP_List_Table::row_actions() draws it.
     *
     * @return string
     * @since 1.0.0
     */
    private static function toggle_button(): string {
        return '<button type="button" class="toggle-row"><span class="screen-reader-text">'
                . esc_html__( 'Show more details', 'sugarcommerce' )
                . '</span></button>';
    }

    /**
     * Build row actions from configuration
     *
     * Processes the row_actions config array to generate action links.
     * Supports conditions, capabilities, and various action types.
     *
     * @param object $item    Data object.
     * @param int    $item_id Item ID.
     *
     * @return array Associative array of action key => HTML link.
     * @since 1.0.0
     *
     */
    private function build_row_actions( $item, int $item_id ): array {
        $actions = [];

        foreach ( $this->config['row_actions'] as $key => $action ) {
            if ( ! is_array( $action ) ) {
                continue;
            }

            // Check condition callback
            if ( isset( $action['condition'] ) && is_callable( $action['condition'] ) ) {
                if ( ! call_user_func( $action['condition'], $item ) ) {
                    continue;
                }
            }

            // Check capability
            if ( isset( $action['capability'] ) && ! current_user_can( $action['capability'] ) ) {
                continue;
            }

            // Delete declared to say when it is offered, or what it asks:
            // still the built-in one, through the delete callback.
            if ( self::is_builtin_delete( $key, $action ) ) {
                if ( ! $this->can_delete() ) {
                    continue;
                }

                $actions['delete'] = $this->build_delete_action( $item_id, Confirm::question( $action['confirm'] ?? '', $item ), (string) ( $action['label'] ?? '' ) );

                continue;
            }

            $action_html = $this->build_single_action( $action, $item, $item_id, $key );

            if ( ! empty( $action_html ) ) {
                $actions[ $key ] = $action_html;
            }
        }

        return $actions;
    }

    /**
     * Build a single row action link
     *
     * Generates HTML for a single row action based on its type:
     * - callback: Custom HTML from callable
     * - flyout: Opens a flyout panel (requires wp-flyout library)
     * - handler: Server-side handler with automatic nonce
     * - url: Simple link to URL
     *
     * @param array  $action  Action configuration array.
     * @param object $item    Data object.
     * @param int    $item_id Item ID.
     * @param string $key     Action identifier.
     *
     * @return string Action link HTML.
     * @since 1.0.0
     *
     */
    private function build_single_action( array $action, $item, int $item_id, string $key ): string {
        // Custom callback — full control over output
        if ( isset( $action['callback'] ) && is_callable( $action['callback'] ) ) {
            return call_user_func( $action['callback'], $item );
        }

        // Flyout action — opens a panel on the row: `true` for the table's
        // edit panel, or a panel's full id. Nothing at all when there is no
        // panel to open; a link to `#` looked like an action and did nothing.
        if ( isset( $action['flyout'] ) && ( true === $action['flyout'] || is_string( $action['flyout'] ) ) ) {
            $flyout = true === $action['flyout'] ? (string) ( $this->config['flyouts']['edit'] ?? '' ) : $action['flyout'];

            return FlyoutLink::get( $flyout, $item_id, self::unbroken( (string) ( $action['label'] ?? ucfirst( $key ) ) ) );
        }

        // Handler-based action — processed by Tables::process_single_action()
        if ( isset( $action['handler'] ) && is_callable( $action['handler'] ) ) {
            $singular     = $this->config['labels']['singular'] ?? 'item';
            $nonce_action = $action['nonce_action'] ?? "{$key}_{$singular}_{$item_id}";
            $nonce_action = str_replace( '{id}', (string) $item_id, $nonce_action );

            $url = wp_nonce_url(
                    add_query_arg(
                            [
								'action' => $key,
								'item'   => $item_id,
                            ],
                            $this->get_current_url()
                    ),
                    $nonce_action
            );

            $class = $action['class'] ?? '';
            $attrs = '';

            // Asked in the page, whose yes answers on the way out; the
            // server asks again of a request without it. See Confirm.
            // Dynamic label
            $label = $action['label'] ?? ucfirst( $key );
            if ( is_callable( $label ) ) {
                $label = call_user_func( $label, $item );
            }

            // An action with `fields` asks for them in the same dialog, its
            // question the `confirm` or else the action's own label.
            $fields = Confirm::fields_for( $action['fields'] ?? [], $item );
            $asks   = Confirm::question( $action['confirm'] ?? '', $item );

            if ( '' === $asks && [] !== $fields ) {
                $asks = (string) $label;
            }

            $attrs .= Confirm::attributes( $asks, true, Confirm::danger( $action, $key ), $fields );

            return sprintf(
                    '<a href="%s" class="%s"%s>%s</a>',
                    esc_url( $url ),
                    esc_attr( $class ),
                    $attrs,
                    esc_html( self::unbroken( (string) $label ) )
            );
        }

        // URL-based action — simple link
        if ( isset( $action['url'] ) ) {
            $url = is_callable( $action['url'] )
                    ? call_user_func( $action['url'], $item )
                    : $action['url'];

            $class = $action['class'] ?? '';
            $attrs = '';

            // Asked in the page; a link to somewhere else carries no answer.
            $attrs .= Confirm::attributes( Confirm::question( $action['confirm'] ?? '', $item ), false, Confirm::danger( $action, $key ) );

            return sprintf(
                    '<a href="%s" class="%s"%s>%s</a>',
                    esc_url( $url ),
                    esc_attr( $class ),
                    $attrs,
                    esc_html( self::unbroken( (string) ( $action['label'] ?? ucfirst( $key ) ) ) )
            );
        }

        return '';
    }

    /**
     * Check if auto delete action should be added
     *
     * Automatically adds a delete row action when a delete callback exists
     * and no explicit delete action is already defined. To prevent the auto
     * delete action, define your own 'delete' row action or omit the delete
     * callback from the callbacks configuration.
     *
     * @param array $actions Current row actions.
     *
     * @return bool True if auto delete should be added.
     * @since 1.0.0
     *
     */
    private function should_add_auto_delete_action( array $actions ): bool {
        // Don't add if an explicit delete action already exists, or one
        // was declared and its condition left this row without it.
        if ( isset( $actions['delete'] ) || self::is_builtin_delete( 'delete', $this->config['row_actions']['delete'] ?? null ) ) {
            return false;
        }

        return $this->can_delete();
    }

    /**
     * Whether there is a delete callback and the user may use it.
     *
     * @return bool
     * @since 1.0.0
     */
    private function can_delete(): bool {
        // Don't add if no delete callback configured
        if ( ! isset( $this->config['callbacks']['delete'] ) || ! is_callable( $this->config['callbacks']['delete'] ) ) {
            return false;
        }

        // Don't add if user lacks delete capability
        if ( ! empty( $this->config['capabilities']['delete'] ) ) {
            if ( ! current_user_can( $this->config['capabilities']['delete'] ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build auto delete action HTML
     *
     * Generates a delete action link with nonce and confirmation dialog.
     *
     * @param int    $item_id  Item ID to delete.
     * @param string $question What a declared delete asks, which the server
     *                         asks again; empty for the stock question.
     * @param string $label    What a declared delete is called.
     *
     * @return string Delete action link HTML.
     * @since 1.0.0
     *
     */
    private function build_delete_action( int $item_id, string $question = '', string $label = '' ): string {
        $singular = $this->config['labels']['singular'] ?? 'item';

        $delete_url = wp_nonce_url(
                add_query_arg(
                        [
							'action' => 'delete',
							'item'   => $item_id,
                        ],
                        $this->get_current_url()
                ),
                "delete_{$singular}_{$item_id}"
        );

        $confirm_message = sprintf(
        /* translators: %s: singular item label */
                __( 'Are you sure you want to delete this %s?', 'sugarcommerce' ),
                $singular
        );

        // A declared delete's question is asked again by the server without
        // the answer; the stock one is asked in the page only, as it was.
        return sprintf(
                '<a href="%s" class="delete-link"%s>%s</a>',
                esc_url( $delete_url ),
                '' !== $question
                        ? Confirm::attributes( $question, true, true )
                        : Confirm::attributes( $confirm_message, false, true ),
                esc_html( self::unbroken( '' !== $label ? $label : __( 'Delete', 'sugarcommerce' ) ) )
        );
    }

    /**
     * An action's label as one piece: its spaces made non-breaking, as core
     * writes "Quick&nbsp;Edit", so a line of actions in a narrow column
     * breaks between them and never inside one ("Resend / receipt").
     *
     * @param string $label The label.
     *
     * @return string
     * @since 1.0.0
     */
    private static function unbroken( string $label ): string {
        return str_replace( ' ', "\u{00A0}", trim( $label ) );
    }

    /**
     * Whether a declared row action is the built-in Delete, declared only to
     * say when it is offered (`condition`) or what it asks (`confirm`).
     *
     * @param string $key    The action's key.
     * @param mixed  $action Its configuration.
     *
     * @return bool
     * @since 1.0.0
     */
    public static function is_builtin_delete( string $key, mixed $action ): bool {
        return 'delete' === $key
            && is_array( $action )
            && ! isset( $action['handler'] )
            && ! isset( $action['callback'] )
            && ! isset( $action['url'] )
            && ! isset( $action['flyout'] );
    }
}
