/**
 * Front-end behavior of the departure board, on the Interactivity API.
 *
 * The server has already printed a full board. This module:
 *  - keeps a clock in the railroad's time zone,
 *  - lets a visitor switch station and flip between departures and arrivals,
 *  - repaints each row from state, flipping only the flaps whose character
 *    changed, the way a real split-flap board does.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

const DAY = 1440;
const GLYPHS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
const FLIP_MS = 70;

const reducedMotion =
	typeof window !== 'undefined' &&
	window.matchMedia( '(prefers-reduced-motion: reduce)' );

/**
 * Minutes since midnight in a time zone, or in the visitor's own zone when the
 * site's zone is not one the browser knows.
 *
 * @param {string} timeZone IANA zone name, for example "America/New_York".
 * @return {number} Minutes since midnight.
 */
function minutesNow( timeZone ) {
	const read = ( options ) =>
		new Intl.DateTimeFormat( 'en-GB', {
			hour: '2-digit',
			minute: '2-digit',
			hourCycle: 'h23',
			...options,
		} )
			.formatToParts( new Date() )
			.reduce(
				( parts, { type, value } ) => ( {
					...parts,
					[ type ]: Number( value ),
				} ),
				{}
			);

	let parts;
	try {
		parts = read( { timeZone } );
	} catch {
		parts = read( {} );
	}

	return parts.hour * 60 + parts.minute;
}

/**
 * The clock's text: "9:30 PM" on a 12-hour site, "21:30" on a 24-hour one.
 *
 * @param {number}  minutes Minutes since midnight.
 * @param {boolean} hour12  Whether the site uses the 12-hour clock.
 * @param {Object}  labels  Translated words, with `am` and `pm`.
 * @return {string} The time.
 */
function clockText( minutes, hour12, labels ) {
	const hours = Math.floor( minutes / 60 );
	const rest = String( minutes % 60 ).padStart( 2, '0' );

	if ( ! hour12 ) {
		return String( hours ).padStart( 2, '0' ) + ':' + rest;
	}

	return `${ hours % 12 || 12 }:${ rest } ${
		hours < 12 ? labels.am : labels.pm
	}`;
}

/**
 * What the status column says for a train, from how far away its time is.
 *
 * Times live on a 24-hour ring: a train that left ten minutes ago is 1430
 * minutes "ahead", which is how a departed train is told from tomorrow's.
 *
 * @param {number}      eventMinutes When the train leaves or arrives.
 * @param {number|null} now          The clock, or null before it has started.
 * @param {string}      mode         "dep" or "arr".
 * @param {Object}      labels       Translated status words.
 * @return {{text: string, key: string}} The word and a key for styling.
 */
function statusOf( eventMinutes, now, mode, labels ) {
	if ( now === null ) {
		return { text: labels.onTime, key: 'on-time' };
	}

	const ahead = ( eventMinutes - now + DAY ) % DAY;

	if ( ahead <= 20 ) {
		return mode === 'arr'
			? { text: labels.arriving, key: 'soon' }
			: { text: labels.boarding, key: 'soon' };
	}
	if ( ahead >= DAY - 90 ) {
		return mode === 'arr'
			? { text: labels.arrived, key: 'gone' }
			: { text: labels.departed, key: 'gone' };
	}

	return { text: labels.onTime, key: 'on-time' };
}

/**
 * Turns one flap to a character, through a few others on the way.
 *
 * @param {HTMLElement} flap  The flap element.
 * @param {string}      to    The character to land on.
 * @param {number}      index Position in the cell; later flaps turn a little longer.
 */
function flip( flap, to, index ) {
	if ( flap.dataset.to === to ) {
		return;
	}

	flap.dataset.to = to;
	clearTimeout( flap.flipTimer );

	if ( reducedMotion?.matches || ! flap.animate ) {
		flap.textContent = to;
		return;
	}

	let left = 2 + ( index % 4 );

	const step = () => {
		left -= 1;
		flap.textContent =
			left <= 0
				? to
				: GLYPHS[ Math.floor( Math.random() * GLYPHS.length ) ];
		flap.animate(
			[
				{ transform: 'rotateX(80deg)', filter: 'brightness(0.6)' },
				{ transform: 'rotateX(0deg)', filter: 'brightness(1)' },
			],
			{ duration: FLIP_MS, easing: 'ease-out' }
		);

		if ( left > 0 ) {
			flap.flipTimer = setTimeout( step, FLIP_MS );
		}
	};

	step();
}

/**
 * Shows a text in a cell: flips its flaps and updates the text read aloud.
 *
 * @param {HTMLElement} cell The table cell.
 * @param {string}      text The text on the flaps.
 * @param {string}      said The text read aloud, when it differs.
 */
function paintCell( cell, text, said = text ) {
	const flaps = cell.querySelectorAll( '.morrow-board__flap' );
	const shown = text.toUpperCase().slice( 0, flaps.length );

	flaps.forEach( ( flap, index ) => {
		// The server-printed character is the starting point of the first paint.
		flap.dataset.to ??= flap.textContent;
		flip( flap, shown[ index ] ?? ' ', index );
	} );

	cell.querySelector( '.morrow-board__text' ).textContent = said;
}

const { state } = store( 'morrow/departure-board', {
	state: {
		get clock() {
			return state.now === null
				? '--:--'
				: clockText( state.now, state.hour12, state.labels );
		},
		get isCurrentStation() {
			const context = getContext();
			return context.station === context.stationOption;
		},
		get isCurrentMode() {
			const context = getContext();
			return context.mode === context.modeOption;
		},
		get placeLabel() {
			return getContext().mode === 'arr'
				? state.labels.from
				: state.labels.to;
		},
		get caption() {
			const { station, mode } = getContext();
			const name = state.schedule[ station ]?.name ?? '';
			const label =
				mode === 'arr' ? state.labels.arrAt : state.labels.depFrom;

			return label.replace( '%s', name );
		},
	},
	actions: {
		setStation() {
			const context = getContext();
			context.station = context.stationOption;
		},
		setMode() {
			const context = getContext();
			context.mode = context.modeOption;
		},
	},
	callbacks: {
		/**
		 * Starts the clock. Statuses follow from it, so every board on the page
		 * shares the one timer.
		 */
		startClock() {
			const tick = () => {
				state.now = minutesNow( state.timeZone );
			};

			tick();
			const timer = setInterval( tick, 15000 );

			return () => clearInterval( timer );
		},

		/**
		 * Paints one row. It runs again whenever something it read changes:
		 * the station, the board, or the clock.
		 */
		paintRow() {
			const { station, mode, index } = getContext();
			const { ref } = getElement();
			const row = state.schedule[ station ]?.[ mode ]?.[ index ];
			const link = ref.querySelector( '.morrow-board__link' );
			const cell = ( column ) =>
				ref.querySelector( `[data-column="${ column }"]` );
			const status = row
				? statusOf( row.min, state.now, mode, state.labels )
				: { text: '', key: 'empty' };

			ref.dataset.status = status.key;

			// A row without a train stays on the board, blank and unannounced.
			if ( row ) {
				ref.removeAttribute( 'aria-hidden' );
				link.href = row.url;
			} else {
				ref.setAttribute( 'aria-hidden', 'true' );
				link.removeAttribute( 'href' );
			}

			paintCell( cell( 'time' ), row?.shown ?? '', row?.said ?? '' );
			paintCell( cell( 'place' ), row?.place ?? '' );
			paintCell( cell( 'train' ), row?.train ?? '' );
			paintCell( cell( 'status' ), status.text );
		},
	},
} );
