<?php
/**
 * Page Addresses
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Traits\Tables;

use SugarCommerce\ListTables\Support\ViewState;

/**
 * Where a table's page lives, and what identifies it.
 *
 * One place decides this, because the bug it replaced was eight copies of
 * the same wrong line -- and the copy that was missed was the one in the
 * search form, which is a different shape and so did not look like the
 * others.
 *
 * @since 1.0.0
 */
trait Urls {

    /**
     * The admin file a table's screen is served by: its parent's, when the
     * parent is a core screen -- `users.php`, `tools.php`,
     * `edit.php?post_type=book` -- and `admin.php` otherwise, as it is for a
     * top-level page and for a parent that is itself a plugin page.
     *
     * @param array $config Table configuration.
     *
     * @return string `admin.php`, `users.php`, ...
     * @since 1.0.0
     */
    public static function served_by( array $config ): string {
        $file = explode( '?', (string) ( $config['parent_slug'] ?? '' ), 2 )[0];

        return str_contains( $file, '.php' ) ? $file : 'admin.php';
    }

    /**
     * The URL of a table's own admin page.
     *
     * Every URL this library builds used to be hardcoded to admin.php, which
     * is right only for a table with no parent. WordPress puts a submenu page
     * under whatever file its parent slug names — a table under
     * `edit.php?post_type=book` lives at
     * `edit.php?post_type=book&page=my-table`, and asking for
     * `admin.php?page=my-table` gets "Sorry, you are not allowed to access
     * this page." Views, filters, the search form's action, and every
     * post-action redirect were all built that way, so a table anywhere but
     * the top level linked to a page that refuses to load.
     *
     * The rule is core's own: a parent slug naming a .php file is the file;
     * anything else is a plugin page under admin.php. Query arguments in the
     * parent slug are part of the address and are kept.
     *
     * Every value is encoded on the way in: core's add_query_arg() puts a
     * value in as given, so a search for `a&page=x` would otherwise set
     * `page` on the address too.
     *
     * @param array $config Table configuration.
     * @param array $args   Extra query arguments.
     *
     * @return string
     * @since 1.0.0
     */
    public static function page_url( array $config, array $args = [] ): string {
        $parent = (string) ( $config['parent_slug'] ?? '' );
        $file   = self::served_by( $config );
        $extra  = [];

        if ( '' !== $parent ) {
            $parts = explode( '?', $parent, 2 );

            if ( isset( $parts[1] ) && str_contains( $parts[0], '.php' ) ) {
                parse_str( $parts[1], $extra );
            }
        }

        return add_query_arg(
            urlencode_deep( array_merge( $extra, [ 'page' => $config['menu_slug'] ], $args ) ),
            admin_url( $file )
        );
    }

    /**
     * The query arguments that identify this page.
     *
     * Everything page_url() puts in the query string, read back out of it --
     * `page`, plus whatever the parent menu carries, which for a table under
     * a post type is `post_type`.
     *
     * A GET form replaces the query string outright, so these have to be
     * written into it as hidden inputs or they are gone the moment it
     * submits. Losing post_type is losing the screen: WordPress builds the
     * page hook from $pagenow plus $typenow, and without it answers "Sorry,
     * you are not allowed to access this page."
     *
     * Derived rather than listed a second time, so the form cannot disagree
     * with the links and redirects about what identifies this page.
     *
     * @param array $config Table configuration.
     *
     * @return array<string, string>
     * @since 1.0.0
     */
    public static function page_args( array $config ): array {
        $args  = [];
        $query = (string) wp_parse_url( self::page_url( $config ), PHP_URL_QUERY );

        parse_str( $query, $args );

        return array_map( 'strval', $args );
    }

    /**
     * Where an action sends the browser back to: the list as it was being
     * looked at when the action was taken -- its status view, search,
     * filters, sort and page. See ViewState for why that is read from the
     * page the action came from and not from the action's own request.
     *
     * @param array $config Table configuration.
     *
     * @return string
     * @since 1.0.0
     */
    private static function get_clean_base_url( array $config ): string {
        return self::page_url( $config, ViewState::before_action( $config ) );
    }

    /* =========================================================================
     * BODY CLASSES
     * ========================================================================= */
}
