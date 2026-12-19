<?php
/**
 * Inline Edit
 *
 * @package SugarCommerce\ListTables
 */

declare( strict_types=1 );

namespace SugarCommerce\ListTables;

use SugarCommerce\ListTables\Editing\InlineChecklist;

defined( 'ABSPATH' ) || exit;

/**
 * Core's bulk edit, on a table that is not a post type.
 *
 * The markup, the classes and the behaviour are copied from
 * WP_Posts_List_Table::inline_edit() and inline-edit-post.js deliberately,
 * not approximated. Core already styles `.inline-edit-row`, `.bulk-edit-row`,
 * `.inline-edit-col`, `.ntdelitem` and the rest in list-tables.css, which is
 * loaded on every list screen -- so being identical means this needs no
 * stylesheet of its own, and it means somebody who has bulk-edited a post
 * already knows how this works.
 *
 * The flow is core's too, and worth stating because it is not the obvious
 * one: the two editors do not work the same way. Bulk edit is a plain form
 * POST -- the script only reveals the row and lists what was selected, and
 * pressing Update submits the whole list form, selection included, and the
 * page reloads. Quick Edit is the ajax one: it saves a single row and swaps
 * the rendered markup back in without a reload.
 *
 * Both are extensible the way core's are. A per-table fields filter
 * adds inputs, `sugarcommerce_table_inline_edit_{$table_id}` prints markup at
 * the bottom of either row, and the save fires an action rather than writing
 * anything itself -- this renders and validates, the caller decides what a
 * save means.
 *
 * @since 1.0.0
 */
final class InlineEdit {

	/**
	 * Whether this table has anything to bulk edit.
	 *
	 * Either key counts, the same way fields() takes either. A table that
	 * declares only `quick_edit` still gets a bulk row, because the two are
	 * the same question asked of the same columns.
	 *
	 * Asking for the literal `bulk_edit` key here was a real bug: the fields
	 * resolved through the fallback, so every test passed, and the bulk row
	 * was never rendered at all -- leaving "Bulk edit" in the actions
	 * dropdown opening nothing, on a page that looked fine.
	 *
	 * @param array $config Table configuration.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function has_bulk_edit( array $config ): bool {
		return self::declares( $config );
	}

	/**
	 * The hidden per-row data the script reads a title out of.
	 *
	 * Core keeps this in a div inside the title cell and reads it back with
	 * `$( '#inline_' + id + ' .post_title' )`. The same idea, because the
	 * alternative is scraping the rendered cell -- which contains row
	 * actions, a thumbnail and whatever else a column decided to draw.
	 *
	 * Each div's class is the name of the input it fills, so the script can
	 * populate the editor by walking its own fields rather than being told
	 * about each one. A field added by the `fields` filter needs no script
	 * change to open with its current value in it.
	 *
	 * @param int                   $item_id The row id.
	 * @param string                $title   The row's title.
	 * @param array<string, scalar> $values  Current value per field name.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function inline_data( int $item_id, string $title, array $values = [] ): string {
		$fields = sprintf( '<div class="row_title">%s</div>', esc_html( $title ) );

		foreach ( $values as $name => $value ) {
			$fields .= sprintf(
				'<div class="%s">%s</div>',
				esc_attr( (string) $name ),
				esc_html( (string) $value )
			);
		}

		return sprintf( '<div class="hidden" id="inline_%d">%s</div>', $item_id, $fields );
	}

	/**
	 * Whether this table can quick edit a row.
	 *
	 * Declaring `bulk_edit` alone gives a table both editors, so one that
	 * wants only the bulk row says `'quick_edit' => false`: its rows have
	 * no Quick Edit link of the library's, and may have an action of their
	 * own by that name -- a panel, say.
	 *
	 * @param array $config Table configuration.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function has_quick_edit( array $config ): bool {
		return false !== ( $config['quick_edit'] ?? null ) && self::declares( $config );
	}

	/**
	 * Whether either inline editor was configured.
	 *
	 * @param array $config Table configuration.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function declares( array $config ): bool {
		foreach ( [ 'quick_edit', 'bulk_edit' ] as $key ) {
			if ( ! empty( $config[ $key ] ) && is_array( $config[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The fields a row exposes to the inline editors.
	 *
	 * Quick edit and bulk edit are usually the same set with a different
	 * question asked of it -- "what should this be" against "what should
	 * these all become" -- so a table that declares one gets the other unless
	 * it says otherwise.
	 *
	 * A field marked `'bulk' => false` is one row's alone -- a name, a
	 * slug, a version -- and is left out of the bulk row: a box there
	 * would set every ticked row to the same thing, and an empty one
	 * cannot say "no change". Its absence is decided here, before the
	 * filter, so the bulk row neither draws nor saves it.
	 *
	 * @param string $table_id The table id.
	 * @param array  $config   Table configuration.
	 * @param string $which    'quick_edit' or 'bulk_edit'.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	public static function fields( string $table_id, array $config, string $which ): array {
		$fields = $config[ $which ] ?? [];

		if ( [] === $fields ) {
			$fields = $config[ 'quick_edit' === $which ? 'bulk_edit' : 'quick_edit' ] ?? [];
		}

		if ( 'bulk_edit' === $which ) {
			$fields = array_filter(
				(array) $fields,
				static fn( $field ): bool => ! is_array( $field ) || false !== ( $field['bulk'] ?? true )
			);
		}

		/**
		 * Filter the fields an inline editor offers.
		 *
		 * How an add-on puts its own control in the row without the table
		 * having to know about it.
		 *
		 * Named for the table, not just the editor. Several plugins bundle
		 * this library and each registers several tables, so an unscoped
		 * `..._bulk_edit_fields` would hand every one of them the same
		 * fields -- an add-on adding a control to its own products table
		 * would add it to somebody else's orders table too.
		 *
		 * @param array<string, array<string, mixed>> $fields The fields.
		 * @param array<string, mixed>                $config Table configuration.
		 *
		 * @since 1.0.0
		 */
		// Spelled out rather than built from $which, so both names can be
		// found by grepping for them -- a hook assembled out of a variable is
		// a hook nobody discovers.
		if ( 'bulk_edit' === $which ) {
			return (array) apply_filters( "sugarcommerce_table_bulk_edit_fields_{$table_id}", $fields, $config );
		}

		return (array) apply_filters( "sugarcommerce_table_quick_edit_fields_{$table_id}", $fields, $config );
	}

	/**
	 * Whether a Quick Edit field is one this row has.
	 *
	 * A field's `when` ( $row ): bool says so, for a field only some rows
	 * use -- a version on the products sold with one. Without `when` every
	 * row has it. A row without it opens the editor with the field hidden,
	 * and a value posted for it anyway is not handed to the save.
	 *
	 * @param array        $field The field.
	 * @param object|array $row   The row.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function applies( array $field, object|array $row ): bool {
		$when = $field['when'] ?? null;

		return ! is_callable( $when ) || (bool) $when( $row );
	}

	/**
	 * The fields a row does not have, by name.
	 *
	 * @param array<string, mixed> $fields The editor's fields.
	 * @param object|array         $row    The row.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public static function not_for( array $fields, object|array $row ): array {
		$off = [];

		foreach ( $fields as $name => $field ) {
			if ( is_array( $field ) && ! self::applies( $field, $row ) ) {
				$off[] = (string) $name;
			}
		}

		return $off;
	}

	/**
	 * What to call the row's title field.
	 *
	 * The primary column's own heading, so the editor says "Product" over a
	 * table of products rather than a generic word the rest of the screen
	 * never uses. Core hard-codes "Title" because it only ever edits posts.
	 *
	 * @param array $config Table configuration.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function title_label( array $config ): string {
		$column = $config['columns'][ $config['primary_column'] ?? '' ] ?? null;

		// A column is either a label or an array carrying one.
		$label = is_array( $column ) ? ( $column['label'] ?? '' ) : (string) ( $column ?? '' );

		return '' !== $label ? (string) $label : __( 'Name', 'sugarcommerce' );
	}


	/**
	 * One control in an inline editor.
	 *
	 * A select when it has options and a text box when it does not, which
	 * covers what fits on a row. Anything needing more than that is a panel,
	 * and the row already has an Edit action leading to one.
	 *
	 * @param string $name     Field name.
	 * @param array  $field    Field configuration.
	 * @param bool   $bulk     Whether this is the bulk row.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function render_field( string $name, array $field, bool $bulk ): void {
		$options = (array) ( $field['options'] ?? [] );
		?>
		<label class="inline-edit-<?php echo esc_attr( sanitize_html_class( $name ) ); ?>">
			<span class="title"><?php echo esc_html( $field['label'] ?? $name ); ?></span>
			<?php if ( [] !== $options ) : ?>
				<select name="<?php echo esc_attr( $name ); ?>">
					<?php if ( $bulk ) : ?>
						<?php
						/*
						 * Bulk only, and first. A bulk editor that applies its
						 * own defaults to everything selected is how somebody
						 * sets forty rows to draft by opening it and pressing
						 * Update. Quick edit has no such option because it is
						 * editing one row whose values it already knows.
						 */
						?>
						<option value="-1"><?php esc_html_e( '&mdash; No Change &mdash;', 'sugarcommerce' ); ?></option>
					<?php endif; ?>
					<?php foreach ( $options as $value => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $value ); ?>"><?php echo esc_html( (string) $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php else : ?>
				<span class="input-text-wrap">
					<input type="text" name="<?php echo esc_attr( $name ); ?>" value="" autocomplete="off" />
				</span>
			<?php endif; ?>
		</label>
		<?php
	}

	/**
	 * Both editors, hidden until the script moves one into the table.
	 *
	 * One hidden table holding two rows, which is exactly what core does --
	 * `while ( $bulk < 2 )` in WP_Posts_List_Table::inline_edit(). The script
	 * clones #inline-edit into a row's place, or moves #bulk-edit to the top.
	 *
	 * @param string $table_id The table id.
	 * @param array  $config   Table configuration.
	 * @param int    $columns  How many columns the table has.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function render_inline_rows( string $table_id, array $config, int $columns ): void {
		$has_bulk  = self::has_bulk_edit( $config );
		$has_quick = self::has_quick_edit( $config );

		if ( ! $has_bulk && ! $has_quick ) {
			return;
		}
		?>
		<table style="display: none"><tbody id="inlineedit">
		<?php foreach ( [ false, true ] as $bulk ) : ?>
			<?php
			if ( $bulk ? ! $has_bulk : ! $has_quick ) {
				continue;
			}

			$fields = self::fields( $table_id, $config, $bulk ? 'bulk_edit' : 'quick_edit' );

			if ( [] === $fields ) {
				continue;
			}

			/*
			 * Which fields go in which column.
			 *
			 * Bulk edit puts them all on the right, because its left column
			 * is the list of what was selected -- core's layout, and the
			 * reason that column is only 30% wide.
			 *
			 * Quick edit splits them, because its left column holds one text
			 * input and nothing else. Core's posts screen has five fields a
			 * side and looks balanced by having enough of them; a generic
			 * table has three, and putting all three on the right leaves a
			 * column with one row beside a column with three. The title
			 * counts as a row, so the left takes floor(n/2) fields and the
			 * right the rest, which comes out even at any count.
			 */
			//
			// A checklist is neither. It goes in a fieldset of its own between
			// the two, as core's categories do, and so is not counted here.
			$lists  = array_filter( $fields, static fn( $field ): bool => InlineChecklist::is( (array) $field ) );
			$fields = array_diff_key( $fields, $lists );

			$half  = $bulk ? 0 : intdiv( count( $fields ), 2 );
			$left  = $bulk ? [] : array_slice( $fields, 0, $half, true );
			$right = $bulk ? $fields : array_slice( $fields, $half, null, true );

			// Core's own switch: a row with a category checklist is a "post"
			// row and one without is a "page" row, and list-tables.css sizes
			// the columns by it -- a third, a fifth for the list, and the
			// rest, against two halves.
			$shape = [] !== $lists ? 'post' : 'page';

			$classes = $bulk
				? "inline-edit-row inline-edit-row-{$shape} bulk-edit-row bulk-edit-row-{$shape} bulk-edit-" . $table_id
				: "inline-edit-row inline-edit-row-{$shape} quick-edit-row quick-edit-row-{$shape} inline-edit-" . $table_id;
			?>
			<tr id="<?php echo $bulk ? 'bulk-edit' : 'inline-edit'; ?>" class="<?php echo esc_attr( $classes ); ?>" style="display: none">
				<td colspan="<?php echo (int) $columns; ?>" class="colspanchange">
					<div class="inline-edit-wrapper" role="region" aria-labelledby="<?php echo $bulk ? 'bulk' : 'quick'; ?>-edit-legend">
						<fieldset class="inline-edit-col-left">
							<legend class="inline-edit-legend" id="<?php echo $bulk ? 'bulk' : 'quick'; ?>-edit-legend">
								<?php echo $bulk ? esc_html__( 'Bulk Edit', 'sugarcommerce' ) : esc_html__( 'Quick Edit', 'sugarcommerce' ); ?>
							</legend>
							<div class="inline-edit-col">
								<?php if ( $bulk ) : ?>
									<div id="bulk-title-div">
										<div id="bulk-titles"></div>
									</div>
								<?php else : ?>
									<?php
									/*
									 * Which row is being edited, said and not
									 * asked. This was a text box, as core's is
									 * for a post's title -- but nothing here
									 * ever saved it, so a name typed into it
									 * was thrown away, and on a table whose
									 * first column is a number it was an empty
									 * box that took the focus.
									 *
									 * A table whose first column CAN be changed
									 * says so the way it says anything else can:
									 * by listing it in `quick_edit`. Then it is an
									 * ordinary field, filled in and saved like the
									 * others, and this line would only repeat it.
									 */
									?>
									<?php if ( ! isset( $fields[ (string) ( $config['primary_column'] ?? '' ) ] ) ) : ?>
										<p class="inline-edit-row-title">
											<span class="title"><?php echo esc_html( self::title_label( $config ) ); ?></span>
											<strong class="inline-edit-row-title-text" data-row-title></strong>
										</p>
									<?php endif; ?>

									<?php foreach ( $left as $name => $field ) : ?>
										<?php self::render_field( (string) $name, (array) $field, $bulk ); ?>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						</fieldset>

						<?php InlineChecklist::render( $lists, $bulk ); ?>

						<fieldset class="inline-edit-col-right">
							<div class="inline-edit-col">
								<?php foreach ( $right as $name => $field ) : ?>
									<?php self::render_field( (string) $name, (array) $field, $bulk ); ?>
								<?php endforeach; ?>

								<?php
								/**
								 * Print extra markup inside an inline editor.
								 *
								 * The escape hatch for a control the `fields`
								 * filter cannot describe -- a media picker, a
								 * pair of inputs that only make sense
								 * together. Whatever is printed here posts
								 * with the rest of the row, and the save
								 * action receives it.
								 *
								 * @param bool                 $bulk   True on
								 *                                     the bulk
								 *                                     row.
								 * @param array<string, mixed> $config Table
								 *                                     configuration.
								 *
								 * @since 1.0.0
								 */
								do_action( "sugarcommerce_table_inline_edit_{$table_id}", $bulk, $config );
								?>
							</div>
						</fieldset>

						<div class="submit inline-edit-save">
							<?php if ( $bulk ) : ?>
								<?php wp_nonce_field( 'bulk-edit-' . $table_id, '_bulk_edit_nonce', false ); ?>
								<input type="hidden" name="table_id" value="<?php echo esc_attr( $table_id ); ?>" />
								<?php submit_button( __( 'Update', 'sugarcommerce' ), 'primary', 'bulk_edit', false ); ?>
							<?php else : ?>
								<input type="hidden" name="table_id" value="<?php echo esc_attr( $table_id ); ?>" />
								<input type="hidden" name="item_id" value="0" />
								<button type="button" class="button button-primary save"><?php esc_html_e( 'Update', 'sugarcommerce' ); ?></button>
							<?php endif; ?>

							<button type="button" class="button cancel"><?php esc_html_e( 'Cancel', 'sugarcommerce' ); ?></button>

							<?php if ( ! $bulk ) : ?>
								<span class="spinner"></span>
							<?php endif; ?>

							<?php
							// Core's quick edit writes its error box this way;
							// the inline-edit script fills the p.error.
							wp_admin_notice(
								'<p class="error"></p>',
								[
									'type'               => 'error',
									'additional_classes' => [ 'notice-alt', 'inline', 'hidden' ],
									'paragraph_wrap'     => false,
								]
							);
							?>
						</div>
					</div>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}
}
