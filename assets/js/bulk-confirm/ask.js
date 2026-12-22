/**
 * Asking before a bulk action runs (Support\BulkConfirm): its `confirm`,
 * with how many rows are ticked and the first one's name, and its `min`,
 * the fewest it can be applied to.
 *
 * The question is asked in the page, with sugarcommerce/fields' dialog
 * (bundled from the sibling package at build time): yes in the action's
 * own words, red for one that takes something away. Too few ticked is
 * said in a notice above the list, not a box that stops the page.
 */

import { ask as askInPage } from '../../../../fields/assets/js/dialog/ask.js';

import { fill, wayOut } from '../lib/text';

/**
 * What a row is called: its title, as the list draws it.
 *
 * @param {Element} row The row.
 * @return {string} Its name.
 */
export function nameOf( row ) {
	const title = row.querySelector(
		'.row-title, .column-primary strong, .column-primary a'
	);

	return title ? title.textContent.trim() : '';
}

/**
 * What to do about a bulk action about to be applied to some rows.
 *
 * @param {Object|undefined} action The action's settings: `confirm`, `min`, `tooFew`.
 * @param {Element[]}        ticked The ticked rows, top first.
 * @return {{tell: string}|{ask: string}|null} Something to say and stop,
 *                                             a question, or nothing.
 */
export function decide( action, ticked ) {
	if ( ! action || ! ticked.length ) {
		return null;
	}

	if ( action.min && ticked.length < action.min ) {
		return { tell: action.tooFew || '' };
	}

	if ( action.confirm ) {
		return {
			ask: fill(
				action.confirm,
				String( ticked.length ),
				nameOf( ticked[ 0 ] )
			),
		};
	}

	return null;
}

/**
 * Say why nothing was sent, in a warning notice above the list: one at a
 * time, the newest in place of the last.
 *
 * @param {Element} form The list's form.
 * @param {string}  text What to say.
 * @return {Element} The notice.
 */
export function tell( form, text ) {
	const doc = form.ownerDocument;
	const old = doc.querySelector( '.sugarcommerce-bulk-notice' );
	const notice = doc.createElement( 'div' );
	const words = doc.createElement( 'p' );

	notice.className = 'notice notice-warning inline sugarcommerce-bulk-notice';
	notice.setAttribute( 'role', 'alert' );
	words.textContent = text;
	notice.append( words );

	if ( old ) {
		old.replaceWith( notice );
	} else {
		form.before( notice );
	}

	return notice;
}

/**
 * Ask on the list's form as its Apply buttons are pressed: the form waits
 * for yes, and is then sent with the Apply that was pressed.
 *
 * @param {Element}  root    The screen.
 * @param {Object}   actions The bulk actions that ask, by key: `confirm`, `min`, `tooFew`, `accept`, `danger`.
 * @param {Object}   words   The copy's words: `cancel` and `back`.
 * @param {Function} ask     Asks a question (the dialog's ask()): a promise of yes or no.
 */
export function bindBulkConfirm( root, actions, words = {}, ask = askInPage ) {
	const list = root.querySelector( '#the-list' );
	const form = list ? list.closest( 'form' ) : null;
	let answered = false;

	if ( ! form ) {
		return;
	}

	form.addEventListener( 'submit', async ( event ) => {
		const pressed = event.submitter;

		// The send that follows yes.
		if ( answered ) {
			answered = false;

			return;
		}

		if (
			! pressed ||
			! [ 'doaction', 'doaction2' ].includes( pressed.id )
		) {
			return;
		}

		const picker = form.querySelector(
			'doaction2' === pressed.id
				? 'select[name="action2"]'
				: 'select[name="action"]'
		);
		const ticked = Array.from( list.children ).filter( ( row ) => {
			const box = row.querySelector( '.check-column input' );

			return box && box.checked;
		} );
		const action = actions[ picker ? picker.value : '' ];
		const answer = decide( action, ticked );

		if ( ! answer ) {
			return;
		}

		event.preventDefault();

		if ( 'tell' in answer ) {
			tell( form, answer.tell );

			return;
		}

		const chosen = picker ? picker.selectedOptions[ 0 ] : null;
		const accept =
			action.accept ||
			( chosen ? chosen.textContent.trim() : '' ) ||
			undefined;
		const yes = await ask( {
			title: answer.ask,
			accept,
			cancel: wayOut( accept, words ),
			danger: Boolean( action.danger ),
		} );

		if ( ! yes ) {
			return;
		}

		answered = true;
		form.requestSubmit( pressed );
	} );
}
