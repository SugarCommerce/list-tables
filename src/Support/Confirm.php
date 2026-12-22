<?php
/**
 * Asking First
 *
 * @package     SugarCommerce\ListTables
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables\Support;

use SugarCommerce\Fields\Dialog;
use SugarCommerce\Plugin\Assets;
use SugarCommerce\ListTables\Utils\Runtime;

/**
 * A row action that asks before it acts: `'confirm' => 'Refund £33.99 to
 * Sven Thomas?'`, or a callable given the row.
 *
 * The question used to be the link's `onclick` alone, so it was only ever
 * asked of a browser running the script: the link itself did the thing,
 * and a page opened from history, a link copied out of the source or a
 * browser with scripts off acted at a click. So the server asks too. The
 * link carries its question (`data-sugarcommerce-confirm`) and no answer;
 * the row-confirm script asks it in the page, with sugarcommerce/fields'
 * dialog -- yes in the link's own words, red for an action that takes
 * something away -- and its yes adds `confirmed=1` on the way out. An
 * action that declared a question is not carried out without it. Arriving
 * without it -- no script -- is the same question as a page, with the
 * action as a button and a way back to the list.
 *
 * The answer is not a secret. The nonce is what stops a forged request;
 * this stops a slip.
 *
 * @since 1.0.0
 */
final class Confirm {

	/**
	 * The query argument the answer rides in.
	 */
	public const string ARG = 'confirmed';

	/**
	 * What a row's link asks, from an action's `confirm`.
	 *
	 * @param mixed $confirm The action's `confirm`: a string, a callable given
	 *                       the row, or `true` for "Are you sure?".
	 * @param mixed $item    The row.
	 *
	 * @return string Plain text; empty for an action that does not ask.
	 * @since 1.0.0
	 */
	public static function question( mixed $confirm, mixed $item ): string {
		if ( empty( $confirm ) ) {
			return '';
		}

		if ( is_callable( $confirm ) ) {
			return trim( (string) call_user_func( $confirm, $item ) );
		}

		return is_string( $confirm ) ? trim( $confirm ) : __( 'Are you sure?', 'sugarcommerce' );
	}

	/**
	 * Whether the row-confirm script and the dialog's look are enqueued.
	 *
	 * @var bool
	 */
	private static bool $enqueued = false;

	/**
	 * The link's attributes that ask in the page, and load what asks.
	 *
	 * @param string                           $question What to ask.
	 * @param bool                             $answers  Whether yes carries `confirmed=1` to the server,
	 *                                                   which asks again without it (a handler action).
	 * @param bool                             $danger   Whether the action takes something away: a red yes.
	 * @param array<int, array<string, mixed>> $fields   What it asks for as well, from fields_for(): the
	 *                                                   dialog's boxes, whose values ride in `answers[...]`.
	 *
	 * @return string Attributes with a leading space, escaped; empty for no question.
	 * @since 1.0.0
	 */
	public static function attributes( string $question, bool $answers = true, bool $danger = false, array $fields = [] ): string {
		if ( '' === $question ) {
			return '';
		}

		self::enqueue();

		return sprintf( ' data-sugarcommerce-confirm="%s"', esc_attr( $question ) )
			. ( $answers ? sprintf( ' data-sugarcommerce-confirm-answer="%s"', esc_attr( self::ARG ) ) : '' )
			. ( $danger ? ' data-sugarcommerce-confirm-danger="1"' : '' )
			. ( [] !== $fields ? sprintf( ' data-sugarcommerce-confirm-fields="%1$s" data-sugarcommerce-confirm-into="%2$s"', esc_attr( (string) wp_json_encode( $fields ) ), esc_attr( self::ANSWERS ) ) : '' );
	}

	/**
	 * The query argument what was typed rides in: `answers[note]=...`.
	 */
	public const string ANSWERS = 'answers';

	/**
	 * An action's `fields`, as the dialog draws them, with their starting
	 * values worked out for the row.
	 *
	 * Each is keyed by its name and takes `label`, `type` (`text`, `date`,
	 * `number`, `email`, `textarea`), `required`, `placeholder`,
	 * `description`, `min`, `options` (value => label, a select) and
	 * `value` (a string, or a callable given the row).
	 *
	 * @param mixed $fields The action's `fields`.
	 * @param mixed $item   The row.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.0.0
	 */
	public static function fields_for( mixed $fields, mixed $item ): array {
		$drawn = [];

		foreach ( is_array( $fields ) ? $fields : [] as $name => $field ) {
			if ( ! is_array( $field ) || '' === sanitize_key( (string) $name ) ) {
				continue;
			}

			$value = $field['value'] ?? '';
			$value = is_callable( $value ) ? call_user_func( $value, $item ) : $value;
			$type  = (string) ( $field['type'] ?? 'text' );
			$box   = [
				'name'     => sanitize_key( (string) $name ),
				'label'    => (string) ( $field['label'] ?? $name ),
				'type'     => 'textarea' === $type ? 'text' : $type,
				'value'    => is_scalar( $value ) ? (string) $value : '',
				'required' => ! empty( $field['required'] ),
			];

			if ( 'textarea' === $type ) {
				$box['multiline'] = true;
			}

			foreach ( [ 'placeholder', 'description', 'min' ] as $key ) {
				if ( isset( $field[ $key ] ) && is_scalar( $field[ $key ] ) && '' !== (string) $field[ $key ] ) {
					$box[ $key ] = (string) $field[ $key ];
				}
			}

			if ( isset( $field['options'] ) && is_array( $field['options'] ) ) {
				$box['options'] = [];

				foreach ( $field['options'] as $option => $label ) {
					$box['options'][] = [
						'value' => (string) $option,
						'label' => (string) $label,
					];
				}
			}

			$drawn[] = $box;
		}

		return $drawn;
	}

	/**
	 * What was typed into an action's fields, each cleaned for its type: a
	 * date is `Y-m-d` or nothing, a choice one of its options or nothing.
	 *
	 * @param mixed $fields The action's `fields`.
	 *
	 * @return array<string, string> By name; '' for one left empty.
	 * @since 1.0.0
	 */
	public static function answers( mixed $fields ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read after the action's nonce; each value is cleaned below.
		$sent    = isset( $_GET[ self::ANSWERS ] ) && is_array( $_GET[ self::ANSWERS ] ) ? wp_unslash( $_GET[ self::ANSWERS ] ) : [];
		$answers = [];

		foreach ( is_array( $fields ) ? $fields : [] as $name => $field ) {
			$name = sanitize_key( (string) $name );

			if ( '' === $name || ! is_array( $field ) ) {
				continue;
			}

			$raw  = is_scalar( $sent[ $name ] ?? null ) ? (string) $sent[ $name ] : '';
			$type = (string) ( $field['type'] ?? 'text' );

			$answers[ $name ] = match ( true ) {
				isset( $field['options'] ) && is_array( $field['options'] ) => array_key_exists( $raw, $field['options'] ) ? $raw : '',
				'textarea' === $type => sanitize_textarea_field( $raw ),
				'date' === $type     => self::is_date( $raw ) ? $raw : '',
				'number' === $type   => is_numeric( $raw ) ? $raw : '',
				'email' === $type    => sanitize_email( $raw ),
				default              => sanitize_text_field( $raw ),
			};
		}

		return $answers;
	}

	/**
	 * Whether every required field was answered.
	 *
	 * @param mixed                 $fields  The action's `fields`.
	 * @param array<string, string> $answers What was typed (answers()).
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function complete( mixed $fields, array $answers ): bool {
		foreach ( is_array( $fields ) ? $fields : [] as $name => $field ) {
			if ( is_array( $field ) && ! empty( $field['required'] ) && '' === ( $answers[ sanitize_key( (string) $name ) ] ?? '' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether an action takes something away: its `danger`, or else a
	 * `delete` or `trash` key.
	 *
	 * @param array<string, mixed> $action The action.
	 * @param string               $key    Its key.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function danger( array $action, string $key ): bool {
		return (bool) ( $action['danger'] ?? in_array( $key, [ 'delete', 'trash' ], true ) );
	}

	/**
	 * The script that asks and the look of its question, once a request.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function enqueue(): void {
		if ( self::$enqueued || ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}

		self::$enqueued = true;

		Assets::enqueue_built_script( Runtime::handle( 'row-confirm' ), __FILE__, 'row-confirm' );
		ScriptConfig::attach( Runtime::handle( 'row-confirm' ), [ 'words' => self::words() ] );
		wp_enqueue_style( Dialog::style() );
	}

	/**
	 * The words for no: `back` in place of `cancel` for an action that is
	 * itself a Cancel.
	 *
	 * @return array{cancel: string, back: string}
	 * @since 1.0.0
	 */
	public static function words(): array {
		return [
			'cancel' => __( 'Cancel', 'sugarcommerce' ),
			'back'   => __( 'Go Back', 'sugarcommerce' ),
		];
	}

	/**
	 * Whether the request carries the answer.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function given(): bool {
		return '1' === Request::text( self::ARG );
	}

	/**
	 * Ask on a page of its own, for a request that arrived without the
	 * answer: the question, the action as a button, and the way back.
	 *
	 * @param string                           $question What to ask.
	 * @param string                           $label    What the button says: the action's own label.
	 * @param string                           $back     The list.
	 * @param array<string, string>            $args     What the action's link carried: `action`,
	 *                                                   `item`, `_wpnonce`.
	 * @param array<int, array<string, mixed>> $fields   What it asks for as well (fields_for()): drawn
	 *                                                   as a form that sends the answer with them.
	 *
	 * @return void Never returns.
	 * @since 1.0.0
	 */
	public static function ask( string $question, string $label, string $back, array $args, array $fields = [] ): void {
		if ( [] !== $fields ) {
			wp_die(
				sprintf(
					'<p>%1$s</p><form method="get" action="%2$s">%3$s%4$s<p><button type="submit" class="button button-primary">%5$s</button> <a class="button" href="%6$s">%7$s</a></p></form>',
					esc_html( $question ),
					esc_url( strtok( $back, '?' ) ),
					self::hidden( $back, $args + [ self::ARG => '1' ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as it is built.
					self::boxes( $fields ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as it is built.
					esc_html( $label ),
					esc_url( $back ),
					esc_html__( 'Go Back', 'sugarcommerce' )
				),
				esc_html( $label ),
				[ 'response' => 200 ]
			);

			return;
		}

		$url = add_query_arg( array_map( 'rawurlencode', $args + [ self::ARG => '1' ] ), $back );

		wp_die(
			sprintf(
				'<p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a> <a class="button" href="%4$s">%5$s</a></p>',
				esc_html( $question ),
				esc_url( $url ),
				esc_html( $label ),
				esc_url( $back ),
				esc_html__( 'Go Back', 'sugarcommerce' )
			),
			esc_html( $label ),
			[ 'response' => 200 ]
		);
	}

	/**
	 * The list's own query arguments and the action's, as hidden inputs, for
	 * a form that sends them on.
	 *
	 * @param string                $back The list.
	 * @param array<string, string> $args The action's.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function hidden( string $back, array $args ): string {
		$query = [];

		wp_parse_str( (string) wp_parse_url( $back, PHP_URL_QUERY ), $query );

		$html = '';

		foreach ( $args + $query as $name => $value ) {
			if ( is_scalar( $value ) ) {
				$html .= sprintf( '<input type="hidden" name="%s" value="%s" />', esc_attr( (string) $name ), esc_attr( (string) $value ) );
			}
		}

		return $html;
	}

	/**
	 * The boxes of a question asked on a page of its own.
	 *
	 * @param array<int, array<string, mixed>> $fields The boxes (fields_for()).
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function boxes( array $fields ): string {
		$html = '';

		foreach ( $fields as $field ) {
			$id   = 'sugarcommerce-answer-' . $field['name'];
			$name = self::ANSWERS . '[' . $field['name'] . ']';
			$req  = empty( $field['required'] ) ? '' : ' required';

			if ( isset( $field['options'] ) ) {
				$control = '';

				foreach ( $field['options'] as $option ) {
					$control .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $option['value'] ), selected( $option['value'], $field['value'], false ), esc_html( $option['label'] ) );
				}

				$control = sprintf( '<select id="%s" name="%s"%s>%s</select>', esc_attr( $id ), esc_attr( $name ), $req, $control );
			} elseif ( ! empty( $field['multiline'] ) ) {
				$control = sprintf( '<textarea id="%s" name="%s" rows="3" class="large-text"%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), $req, esc_textarea( $field['value'] ) );
			} else {
				$control = sprintf( '<input id="%s" name="%s" type="%s" value="%s" class="regular-text"%s />', esc_attr( $id ), esc_attr( $name ), esc_attr( $field['type'] ), esc_attr( $field['value'] ), $req );
			}

			$html .= sprintf(
				'<p><label for="%1$s">%2$s</label><br />%3$s%4$s</p>',
				esc_attr( $id ),
				esc_html( $field['label'] ),
				$control,
				isset( $field['description'] ) ? '<br /><span class="description">' . esc_html( $field['description'] ) . '</span>' : ''
			);
		}

		return $html;
	}

	/**
	 * Whether a value is a real calendar date, `Y-m-d`.
	 *
	 * @param string $value The value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_date( string $value ): bool {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
			return false;
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}
}
