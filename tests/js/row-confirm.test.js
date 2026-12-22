/**
 * A row action's question (Support\Confirm): the link's words, red only
 * where it says so, and the answer added to the address once, on yes.
 */

import { expect, test } from 'vitest';

import {
	questionFor,
	withAnswer,
	withValues,
} from '../../assets/js/row-confirm/question';

/**
 * A link as Confirm::attributes() draws one.
 *
 * @param {string} attributes Its data attributes.
 * @return {HTMLAnchorElement} The link.
 */
const link = ( attributes ) => {
	document.body.innerHTML = `<a href="/wp-admin/admin.php?page=o&action=refund&item=5" ${ attributes }>Refund</a>`;

	return document.querySelector( 'a' );
};

test( 'the question, yes in the link’s words, the copy’s Cancel', () => {
	const asked = questionFor(
		link(
			'data-sugarcommerce-confirm="Refund Kit?" data-sugarcommerce-confirm-answer="confirmed"'
		),
		{ cancel: 'Keep it' }
	);

	expect( asked ).toMatchObject( {
		title: 'Refund Kit?',
		accept: 'Refund',
		cancel: 'Keep it',
		danger: false,
	} );
} );

test( 'yes adds the answer; a link that carries none gets none', () => {
	const answers = link(
		'data-sugarcommerce-confirm="Refund Kit?" data-sugarcommerce-confirm-answer="confirmed" data-sugarcommerce-confirm-danger="1"'
	);
	const asked = questionFor( answers );

	expect( asked.danger ).toBe( true );
	asked.onAccept( answers );
	expect( answers.getAttribute( 'href' ) ).toBe(
		'/wp-admin/admin.php?page=o&action=refund&item=5&confirmed=1'
	);

	expect(
		questionFor( link( 'data-sugarcommerce-confirm="Leave?"' ) ).onAccept
	).toBeUndefined();
	expect( questionFor( link( '' ) ) ).toBeNull();
} );

test( 'the answer goes in once, before a fragment', () => {
	expect( withAnswer( '/x', 'confirmed' ) ).toBe( '/x?confirmed=1' );
	expect( withAnswer( '/x?a=1#top', 'confirmed' ) ).toBe(
		'/x?a=1&confirmed=1#top'
	);
	expect( withAnswer( '/x?confirmed=1', 'confirmed' ) ).toBe(
		'/x?confirmed=1'
	);
} );

test( 'a link with fields asks for them, and yes carries what was typed', () => {
	const fields = [
		{ name: 'note', label: 'Why', type: 'text', value: '', required: true },
	];
	const reject = link(
		`data-sugarcommerce-confirm="Reject Kit?" data-sugarcommerce-confirm-answer="confirmed" data-sugarcommerce-confirm-fields='${ JSON.stringify(
			fields
		) }' data-sugarcommerce-confirm-into="answers"`
	);
	const asked = questionFor( reject );

	expect( asked.fields ).toEqual( fields );
	asked.onAccept( reject, { note: 'Out of date & torn' } );
	expect( reject.getAttribute( 'href' ) ).toBe(
		'/wp-admin/admin.php?page=o&action=refund&item=5&confirmed=1&answers%5Bnote%5D=Out%20of%20date%20%26%20torn'
	);

	expect(
		questionFor(
			link(
				'data-sugarcommerce-confirm="Go?" data-sugarcommerce-confirm-fields="nope"'
			)
		).fields
	).toBeUndefined();
} );

test( 'values replace those already in the address', () => {
	expect(
		withValues( '/x?a=1&answers%5Bnote%5D=old#top', 'answers', {
			note: 'new',
		} )
	).toBe( '/x?a=1&answers%5Bnote%5D=new#top' );
} );

test( 'an action that is itself a Cancel is left with Go Back, and not a second Cancel', () => {
	const words = { cancel: 'Cancel', back: 'Go Back' };
	const asks = ( label ) => {
		const pressed = document.createElement( 'a' );

		pressed.setAttribute( 'data-sugarcommerce-confirm', 'Sure?' );
		pressed.textContent = label;

		return questionFor( pressed, words ).cancel;
	};

	expect( asks( 'Cancel' ) ).toBe( 'Go Back' );
	expect( asks( 'Cancel and Refund' ) ).toBe( 'Go Back' );
	expect( asks( 'Delete' ) ).toBe( 'Cancel' );
} );
