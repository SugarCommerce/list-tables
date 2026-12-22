/**
 * A calendar's entries, dragged to another time (Calendar\Move).
 *
 * It asks before it saves; once saved the page is loaded again, saying so
 * above the list. A click still opens the entry. Only this build's own
 * screen is listened to (lib/config.js).
 */

import apiFetch from '@wordpress/api-fetch';
import domReady from '@wordpress/dom-ready';

import { ask, tell } from '../../../fields/assets/js/dialog/ask.js';
import { bindMoves } from './calendar-move/drag';
import { claim, own } from './lib/config';

const entry = own();

domReady( () => {
	const mine = claim( document, entry );

	if ( mine ) {
		bindMoves( mine.root, {
			settings: mine.config,
			apiFetch,
			ask,
			tell,
			go: ( href ) => window.location.assign( href ),
		} );
	}
} );
