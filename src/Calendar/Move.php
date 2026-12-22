<?php
/**
 * A calendar's entries, dragged to another time.
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Calendar;

use DateTimeImmutable;
use SugarCommerce\Dates\Site;
use SugarCommerce\Fields\Dialog;
use SugarCommerce\ListTables\ActionNotice;
use SugarCommerce\ListTables\Support\Row;
use SugarCommerce\ListTables\Support\ScriptConfig;
use SugarCommerce\ListTables\Tables;
use SugarCommerce\ListTables\Utils\Runtime;
use SugarCommerce\Plugin\Assets;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Moving one by hand: a calendar's `move`.
 *
 *     'move' => [
 *         'save'       => fn( int $id, DateTimeImmutable $start ): bool|string|WP_Error,
 *         'can'        => fn( object $row ): bool,
 *         'capability' => 'edit_shop_visits',
 *         'note'       => 'The visitor is emailed the new time.',
 *     ],
 *
 * On a week it goes to another day and time, in steps of a quarter of an
 * hour; on a month, or when it lasts days, to another day at the same time.
 * It asks first, says `note`, and only then saves. `save` answers false or
 * a WP_Error, whose message is said, when it cannot; and true, or what to
 * say of it above the list, when it has.
 *
 * It is for a mouse. The list's own form for the same thing is the way for
 * a keyboard or a phone.
 *
 * One route a table, `sugarcommerce-list-tables/v1/{table}/move/{id}`, for
 * the reason ToggleRoute gives.
 *
 * @since 1.0.0
 */
final class Move {

	/**
	 * Hook what a list that can be dragged needs, on any request.
	 *
	 * @param string               $table  The list.
	 * @param array<string, mixed> $config Its configuration.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function boot( string $table, array $config ): void {
		if ( null !== self::config( $config ) ) {
			add_action( 'rest_api_init', static fn() => self::route( $table ) );
		}
	}

	/**
	 * What a list says of moving, or null when it does not.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.0.0
	 */
	private static function config( array $config ): ?array {
		$move = $config['calendar']['move'] ?? null;

		return is_array( $move ) && is_callable( $move['save'] ?? null ) ? $move : null;
	}

	/**
	 * Whether whoever is looking may move anything.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function allowed( array $config ): bool {
		$move = self::config( $config );

		return null !== $move && current_user_can( (string) ( $move['capability'] ?? $config['capability'] ?? 'manage_options' ) );
	}

	/**
	 * The row an entry moves, or nought for one that stays where it is.
	 *
	 * @param array<string, mixed> $config The list's configuration.
	 * @param mixed                $row    The row.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public static function id( array $config, mixed $row ): int {
		if ( ! self::allowed( $config ) ) {
			return 0;
		}

		$can = self::config( $config )['can'] ?? null;

		return is_callable( $can ) && ! $can( $row ) ? 0 : (int) Row::id( $row );
	}

	/**
	 * Register a list's route.
	 *
	 * @param string $table The list.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function route( string $table ): void {
		register_rest_route(
			Runtime::rest_namespace(),
			'/' . sanitize_key( $table ) . '/move/(?P<id>\d+)',
			[
				'methods'             => 'POST',
				'callback'            => static fn( WP_REST_Request $request ): WP_REST_Response|WP_Error => self::save( $table, (int) $request->get_param( 'id' ), (string) $request->get_param( 'start' ) ),
				'permission_callback' => static fn(): bool => self::allowed( (array) Tables::get_table( $table ) ),
				'args'                => [
					'start' => [
						'type'     => 'string',
						'required' => true,
					],
				],
			]
		);
	}

	/**
	 * Move one.
	 *
	 * @param string $table The list.
	 * @param int    $id    The row.
	 * @param string $start When to, on the site's clock: `2026-12-22T14:30`.
	 *
	 * @return WP_REST_Response|WP_Error With the `notice` the list says next.
	 * @since 1.0.0
	 */
	public static function save( string $table, int $id, string $start ): WP_REST_Response|WP_Error {
		$config = (array) Tables::get_table( $table );
		$move   = self::config( $config );
		$at     = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $start, Site::timezone() );
		$row    = is_callable( $config['callbacks']['get_item'] ?? null ) ? call_user_func( $config['callbacks']['get_item'], $id ) : null;

		if ( null === $move || ! $row || self::id( $config, $row ) !== $id ) {
			return new WP_Error( 'move_failed', __( 'This one cannot be moved.', 'sugarcommerce' ), [ 'status' => 400 ] );
		}

		// A date that is not one, such as the 31st of June, is read as
		// another; what comes back out is then not what went in.
		if ( ! $at || $at->format( 'Y-m-d' ) !== substr( $start, 0, 10 ) ) {
			return new WP_Error( 'move_failed', __( 'That is not a time.', 'sugarcommerce' ), [ 'status' => 400 ] );
		}

		$saved = call_user_func( $move['save'], $id, $at );

		if ( is_wp_error( $saved ) ) {
			return new WP_Error( 'move_failed', $saved->get_error_message(), [ 'status' => 400 ] );
		}

		if ( false === $saved ) {
			return new WP_Error( 'move_failed', __( 'It could not be moved.', 'sugarcommerce' ), [ 'status' => 400 ] );
		}

		return new WP_REST_Response(
			[
				'notice' => ActionNotice::store(
					[
						'type'    => 'success',
						'message' => is_string( $saved ) && '' !== $saved ? $saved : __( 'Moved.', 'sugarcommerce' ),
					]
				),
			]
		);
	}

	/**
	 * Its script, on a list whose entries can be dragged.
	 *
	 * @param string               $table  The list.
	 * @param array<string, mixed> $config Its configuration.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function enqueue( string $table, array $config ): void {
		if ( ! self::allowed( $config ) || Calendar::LIST === Calendar::layout( $table, $config ) ) {
			return;
		}

		$handle = Runtime::handle( 'calendar-move' );

		wp_enqueue_style( Dialog::style() );
		Assets::enqueue_built_script( $handle, __FILE__, 'calendar-move' );
		ScriptConfig::attach(
			$handle,
			[
				'path'   => Runtime::rest_namespace() . '/' . sanitize_key( $table ) . '/move/',
				'arg'    => ActionNotice::ARG,

				// The site's clock: half past two, or 14:30.
				'hour12' => 1 === preg_match( '/(?<!\\\\)[gh]/', (string) get_option( 'time_format', 'H:i' ) ),
				'words'  => [
					/* translators: %s: what is being moved, such as somebody's name. */
					'title'  => __( 'Move %s?', 'sugarcommerce' ),
					/* translators: %s: a day, and a time when it changes. */
					'to'     => __( 'To %s.', 'sugarcommerce' ),
					'note'   => (string) ( self::config( $config )['note'] ?? '' ),
					'accept' => __( 'Move', 'sugarcommerce' ),
					'cancel' => __( 'Cancel', 'sugarcommerce' ),
					'failed' => __( 'It was not moved', 'sugarcommerce' ),
					'ok'     => __( 'OK', 'sugarcommerce' ),
				],
			]
		);
	}
}
