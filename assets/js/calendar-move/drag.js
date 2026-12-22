/**
 * Dragging an entry of a calendar: where it would go is drawn as it is
 * held, and letting go asks.
 *
 * On a week one goes to a day and a time; on a month, or when it lasts
 * days, to a day, at the time it had. With a mouse, on the layout that has
 * days beside each other.
 */

import { clock, daysBetween, later, quarter, say } from './when';

/** How far the mouse goes before it is a drag and not a click. */
const SLACK = 5;

/** How near the edge of the window it scrolls. */
const EDGE = 40;

/**
 * The day under the mouse.
 *
 * @param {Element} calendar The calendar.
 * @param {number}  x        Across the window.
 * @param {number}  y        Down it.
 * @return {Element|null} The day.
 */
function dayAt( calendar, x, y ) {
	return (
		Array.from( calendar.querySelectorAll( '[data-day]' ) ).find(
			( day ) => {
				const box = day.getBoundingClientRect();

				return (
					x >= box.left &&
					x < box.right &&
					y >= box.top &&
					y < box.bottom
				);
			}
		) || null
	);
}

/**
 * A week's hours, as measured: where the first starts, below the top of a
 * day, and how tall each is.
 *
 * @param {Element} calendar The calendar.
 * @return {{ first: number, head: number, tall: number }} The hours.
 */
function hoursOf( calendar ) {
	const column = calendar.querySelector( '.sugarcommerce-calendar__hours' );
	const view = calendar.ownerDocument.defaultView;

	return {
		first: Number( calendar.dataset.first ) || 0,
		head: parseFloat( view.getComputedStyle( column ).paddingTop ) || 0,
		tall:
			column.querySelector( 'span' ).getBoundingClientRect().height || 1,
	};
}

/**
 * What is being held, from where it was picked up.
 *
 * @param {Element}      item  The entry.
 * @param {PointerEvent} event The press.
 * @return {Object|null} It, or null when it is nowhere.
 */
function pick( item, event ) {
	const calendar = item.closest( '.sugarcommerce-calendar' );
	const day = item.closest( '[data-day]' );

	if ( ! calendar || ! day ) {
		return null;
	}

	const timed =
		calendar.classList.contains( 'is-week' ) &&
		! item.classList.contains( 'is-long' );
	const hours = timed ? hoursOf( calendar ) : null;
	const box = item.getBoundingClientRect();

	return {
		item,
		calendar,
		day: day.dataset.day,
		timed,
		hours,
		hour: timed
			? hours.first + Number( item.style.getPropertyValue( '--at' ) || 0 )
			: 0,
		x: event.clientX,
		y: event.clientY,
		held: event.clientY - box.top,
		height: box.height,
		ghost: null,
		over: null,
		start: '',
	};
}

/**
 * When it would start, held where the mouse is.
 *
 * @param {Object}  held It.
 * @param {Element} day  The day under the mouse.
 * @param {number}  y    How far down the window the mouse is.
 * @return {{ start: string, hour: number }} When, and the hour it is drawn at.
 */
function aim( held, day, y ) {
	let hour = 0;

	if ( held.timed ) {
		const { first, head, tall } = held.hours;
		const down = y - held.held - day.getBoundingClientRect().top - head;

		hour = Math.max( first, quarter( first + down / tall ) );
	}

	return {
		start: later(
			held.item.dataset.from,
			daysBetween( held.day, day.dataset.day ),
			held.timed ? hour - held.hour : 0
		),
		hour,
	};
}

/**
 * Let any entry that says it can be dragged be dragged.
 *
 * @param {Element}  root          The screen.
 * @param {Object}   deps          What it works with.
 * @param {Object}   deps.settings The route, the words and the clock.
 * @param {Function} deps.apiFetch Core's.
 * @param {Function} deps.ask      Ask yes or no.
 * @param {Function} deps.tell     Say something.
 * @param {Function} deps.go       Go to an address.
 */
export function bindMoves( root, { settings, apiFetch, ask, tell, go } ) {
	const doc = root.ownerDocument;
	const view = doc.defaultView;
	const words = settings.words || {};
	const lang = doc.documentElement.lang;

	// What is held, and whether it has gone far enough to be dragged.
	let held = null;
	let moving = false;
	let busy = false;

	const clear = () => {
		if ( held ) {
			held.ghost?.remove();
			held.over?.classList.remove( 'is-target' );
			held.item.classList.remove( 'is-held' );
			held.calendar.classList.remove( 'is-moving' );
		}

		held = null;
		moving = false;
	};

	const show = ( event ) => {
		const day = dayAt( held.calendar, event.clientX, event.clientY );

		held.over?.classList.remove( 'is-target' );
		held.over = day;
		held.start = '';

		if ( ! day ) {
			held.ghost?.remove();
			return;
		}

		const { start, hour } = aim( held, day, event.clientY );

		held.start = start;
		day.classList.add( 'is-target' );

		if ( held.timed ) {
			held.ghost ??= doc.createElement( 'div' );
			held.ghost.className = 'sugarcommerce-calendar__ghost';
			held.ghost.style.top = `${
				held.hours.head + ( hour - held.hours.first ) * held.hours.tall
			}px`;
			held.ghost.style.height = `${ held.height }px`;
			held.ghost.textContent = clock( start, lang, settings.hour12 );
			day.append( held.ghost );
		}
	};

	const settle = async () => {
		const { item, start, timed } = held;
		const name =
			item
				.querySelector( '.sugarcommerce-calendar__title' )
				?.textContent.trim() || '';

		busy = true;

		const yes = await ask( {
			title: words.title.replace( '%s', () => name ),
			text: [
				words.to.replace( '%s', () =>
					say( start, lang, settings.hour12, timed )
				),
				words.note,
			]
				.filter( Boolean )
				.join( ' ' ),
			accept: words.accept,
			cancel: words.cancel,
			document: doc,
		} );

		if ( yes ) {
			try {
				const saved = await apiFetch( {
					path: settings.path + item.dataset.moves,
					method: 'POST',
					data: { start },
				} );
				const href = new URL( view.location.href );

				href.searchParams.set( settings.arg, saved.notice );
				go( href.toString() );

				return;
			} catch ( error ) {
				await tell( {
					title: words.failed,
					text: error?.message || '',
					accept: words.ok,
					document: doc,
				} );
			}
		}

		clear();
		busy = false;
	};

	root.addEventListener( 'pointerdown', ( event ) => {
		const item = event.target.closest?.( '[data-moves]' );

		if (
			! item ||
			busy ||
			event.button !== 0 ||
			event.pointerType !== 'mouse' ||
			! view.matchMedia( '(min-width: 783px)' ).matches
		) {
			return;
		}

		held = pick( item, event );
	} );

	doc.addEventListener( 'pointermove', ( event ) => {
		if ( ! held || busy ) {
			return;
		}

		// Let go of outside the window, where nothing said so.
		if ( event.buttons === 0 ) {
			clear();
			return;
		}

		if ( ! moving ) {
			const far = Math.hypot(
				event.clientX - held.x,
				event.clientY - held.y
			);

			if ( far < SLACK ) {
				return;
			}

			moving = true;
			held.item.classList.add( 'is-held' );
			held.calendar.classList.add( 'is-moving' );
		}

		if ( event.clientY < EDGE ) {
			view.scrollBy( 0, -EDGE / 2 );
		} else if ( event.clientY > view.innerHeight - EDGE ) {
			view.scrollBy( 0, EDGE / 2 );
		}

		show( event );
	} );

	doc.addEventListener( 'pointerup', () => {
		if ( ! held || busy ) {
			return;
		}

		if ( ! moving ) {
			clear();
			return;
		}

		// The click that ends a drag opens nothing.
		const stop = ( event ) => {
			event.preventDefault();
			event.stopPropagation();
		};

		doc.addEventListener( 'click', stop, { capture: true, once: true } );
		view.setTimeout(
			() => doc.removeEventListener( 'click', stop, { capture: true } ),
			0
		);

		if ( '' === held.start || held.start === held.item.dataset.from ) {
			clear();
			return;
		}

		settle();
	} );

	doc.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' && moving && ! busy ) {
			clear();
		}
	} );

	// The browser's own dragging, of a link's address.
	root.addEventListener( 'dragstart', ( event ) => {
		if ( event.target.closest?.( '[data-moves]' ) ) {
			event.preventDefault();
		}
	} );
}
