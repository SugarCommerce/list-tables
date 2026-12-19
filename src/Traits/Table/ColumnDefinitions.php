<?php
/**
 * Column Definitions
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Traits\Table;

use SugarCommerce\ListTables\HiddenColumns;

/**
 * Which columns exist, which are hidden, and which can be sorted by.
 *
 * The answers core asks for before a single row is drawn. Hidden columns come
 * from the user's own screen options, so this is where a per-user preference
 * meets a per-table configuration — and the primary column has to be decided
 * here too, because core hangs the row actions off it and silently picks the
 * first one if nobody says otherwise.
 *
 * @since 1.0.0
 */
trait ColumnDefinitions {

    /**
     * Get column definitions
     *
     * Returns array of column key => label pairs for the table header.
     * Automatically adds checkbox column if bulk actions are configured.
     *
     * @return array Column definitions where keys are column identifiers
     *               and values are display labels.
     * @since 1.0.0
     *
     */
    #[\Override]
    public function get_columns(): array {
        $columns = [];

        // Add checkbox column if bulk actions exist
        if ( ! empty( $this->config['bulk_actions'] ) ) {
            $columns['cb'] = '<input type="checkbox" />';
        }

        // Build columns from config
        foreach ( $this->config['columns'] as $key => $column ) {
            if ( is_string( $column ) ) {
                $columns[ $key ] = $column;
            } elseif ( is_array( $column ) && isset( $column['label'] ) ) {
                $columns[ $key ] = $column['label'];
            }
        }

        /**
         * Filter the table columns
         *
         * @param array  $columns Column definitions.
         * @param array  $config  Table configuration.
         *
         * @since 1.0.0
         *
         */
        return apply_filters( "sugarcommerce_table_columns_{$this->id}", $columns, $this->config );
    }

    /**
     * Get hidden columns
     *
     * What this person saved in Screen Options, or what the table declares
     * hidden when they have saved nothing; core's reading, see
     * HiddenColumns::of().
     *
     * @return array Column keys to hide by default.
     * @since 1.0.0
     *
     */
    public function get_hidden_columns(): array {
        return HiddenColumns::of( $this->id, $this->config );
    }

    /**
     * Get sortable columns
     *
     * Returns array defining which columns are sortable and their
     * default sort direction. Supports both simple array format
     * and explicit key => [orderby, desc_default] format.
     *
     * @return array Sortable column definitions where keys are column names
     *               and values are [orderby, is_descending_default] arrays.
     * @since 1.0.0
     *
     */
    #[\Override]
    public function get_sortable_columns(): array {
        $sortable = [];

        foreach ( $this->config['sortable'] as $key => $sort ) {
            if ( is_numeric( $key ) ) {
                // Simple format: ['column1', 'column2']
                $sortable[ $sort ] = [ $sort, false ];
            } else {
                // Advanced format: ['column' => ['orderby', true]], and
                // the short one beside it, ['column' => 'orderby']. The
                // short one has to be made a pair here: everything reading
                // this takes element 0 as the field, and element 0 of the
                // string 'name' is 'n' -- a sort link that sorts by nothing.
                $sortable[ $key ] = is_array( $sort )
                    ? [ (string) ( $sort[0] ?? $key ), (bool) ( $sort[1] ?? false ) ]
                    : [ (string) $sort, false ];
            }
        }

        /**
         * Filter the sortable columns
         *
         * @param array  $sortable Sortable column definitions.
         * @param array  $config   Table configuration.
         *
         * @since 1.0.0
         *
         */
        return apply_filters( "sugarcommerce_table_sortable_columns_{$this->id}", $sortable, $this->config );
    }

    /**
     * Get primary column name
     *
     * Returns the column that should display row actions.
     * Falls back to parent method if not configured.
     *
     * @return string Primary column identifier.
     * @since 1.0.0
     *
     */
    #[\Override]
    protected function get_primary_column_name(): string {
        return $this->config['primary_column'] ?? parent::get_primary_column_name();
    }
}
