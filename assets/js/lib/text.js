/**
 * Filling the places in a translated sentence.
 */

/**
 * Fill the numbered places in a sentence, or its one bare %s.
 *
 * The sentences come from PHP, already translated, so the order of the
 * values is the translator's: %2$s may come before %1$s.
 *
 * @param {string}    text   The sentence, with %1$s, %2$s or a bare %s.
 * @param {...string} values What goes in them, in order.
 * @return {string} The sentence.
 */
export function fill( text, ...values ) {
	let bare = false;

	// One pass, a function for each place: what goes in is put in as it
	// is -- a "$&" in a name stays one, and a "%2$s" in the first value
	// is not filled by the second.
	return String( text || '' ).replace( /%(?:(\d)\$)?s/g, ( match, n ) => {
		if ( n ) {
			return String( values[ n - 1 ] ?? '' );
		}

		if ( bare ) {
			return match;
		}

		bare = true;

		return String( values[ 0 ] ?? '' );
	} );
}
