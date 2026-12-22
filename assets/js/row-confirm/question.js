/**
 * The question a row action's link asks before it goes (Support\Confirm):
 * its `data-sugarcommerce-confirm`, yes in the link's own words, red for
 * an action that takes something away, and -- for a link whose action the
 * server asks again without the answer -- `confirmed=1` added on yes. A link
 * with `data-sugarcommerce-confirm-fields` asks for them too, and what was
 * typed goes in the address as `answers[name]=...`.
 */

import { wayOut } from '../lib/text';

/**
 * What a link asks.
 *
 * @param {Element} link  The row action's link.
 * @param {Object}  words The copy's words: `cancel` and `back`.
 * @return {Object|null} What to ask (the dialog's ask(), with onAccept), or null for a link that asks nothing.
 */
export function questionFor( link, words = {} ) {
	const title = link.getAttribute( 'data-sugarcommerce-confirm' );

	if ( ! title ) {
		return null;
	}

	const accept = link.textContent.trim() || undefined;
	const answer = link.getAttribute( 'data-sugarcommerce-confirm-answer' );
	const fields = fieldsOf( link );
	const into =
		link.getAttribute( 'data-sugarcommerce-confirm-into' ) || 'answers';

	return {
		title,
		accept,
		cancel: wayOut( accept, words ) || undefined,
		danger:
			'1' === link.getAttribute( 'data-sugarcommerce-confirm-danger' ),
		fields: fields.length ? fields : undefined,
		onAccept: answer
			? ( element, values ) => {
					let href = withAnswer(
						element.getAttribute( 'href' ) || '',
						answer
					);

					if ( values ) {
						href = withValues( href, into, values );
					}

					element.setAttribute( 'href', href );
				}
			: undefined,
	};
}

/**
 * The boxes a link asks for, from its `data-sugarcommerce-confirm-fields`.
 *
 * @param {Element} link The link.
 * @return {Object[]} The boxes (the dialog's askForm() fields); none when it has none or they do not read.
 */
function fieldsOf( link ) {
	const json = link.getAttribute( 'data-sugarcommerce-confirm-fields' );

	if ( ! json ) {
		return [];
	}

	try {
		const fields = JSON.parse( json );

		return Array.isArray( fields ) ? fields : [];
	} catch {
		return [];
	}
}

/**
 * An address with what was typed added, each as `{into}[name]=value`, in
 * place of any already there.
 *
 * @param {string} href   The address.
 * @param {string} into   The query argument they ride in.
 * @param {Object} values What was typed, by name.
 * @return {string} The address.
 */
export function withValues( href, into, values ) {
	const [ before, hash ] = href.split( '#' );
	const [ path, query = '' ] = before.split( '?' );
	const prefix = encodeURIComponent( into + '[' );
	const kept = query
		.split( '&' )
		.filter(
			( pair ) =>
				pair &&
				! pair.startsWith( prefix ) &&
				! pair.startsWith( into + '[' )
		);

	Object.entries( values ).forEach( ( [ name, value ] ) => {
		kept.push(
			encodeURIComponent( into + '[' + name + ']' ) +
				'=' +
				encodeURIComponent( String( value ?? '' ) )
		);
	} );

	const joined = path + ( kept.length ? '?' + kept.join( '&' ) : '' );

	return undefined === hash ? joined : joined + '#' + hash;
}

/**
 * An address with the answer added: `{name}=1`, once.
 *
 * @param {string} href The address.
 * @param {string} name The answer's query argument.
 * @return {string} The address that answers.
 */
export function withAnswer( href, name ) {
	if ( new RegExp( '[?&]' + name + '=1(&|#|$)' ).test( href ) ) {
		return href;
	}

	const [ before, hash ] = href.split( '#' );
	const joined =
		before + ( before.includes( '?' ) ? '&' : '?' ) + name + '=1';

	return undefined === hash ? joined : joined + '#' + hash;
}
