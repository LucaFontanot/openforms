/**
 * Liberonda Forms calendar: chooses the day of a date, or the two of a period. The date input stays in
 * the page: it keeps the value, and can be written in.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).calendar = function ( form, api ) {
	const { config, day: days } = api;
	const words = config.texts.ui;
	const lang = config.lang.split( '_' ).slice( 0, 2 ).join( '-' );
	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const format = ( set ) => {
		try {
			return new Intl.DateTimeFormat( lang, { ...set, timeZone: 'UTC' } );
		} catch ( error ) {
			return new Intl.DateTimeFormat( undefined, { ...set, timeZone: 'UTC' } );
		}
	};
	const long = format( { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } );
	const month = format( { month: 'long' } );
	const narrow = format( { weekday: 'short' } );
	const weekday = format( { weekday: 'long' } );
	const digit = format( { day: 'numeric' } );
	const date = ( text ) => new Date( text + 'T00:00:00Z' );
	const text = ( value ) => value.toISOString().slice( 0, 10 );
	const plus = ( from, n ) => {
		const at = date( from );
		at.setUTCDate( at.getUTCDate() + n );
		return text( at );
	};
	// The same day of another month, or its last one.
	const months = ( from, n ) => {
		const at = date( from );
		const wanted = at.getUTCDate();
		at.setUTCDate( 1 );
		at.setUTCMonth( at.getUTCMonth() + n );
		const last = new Date( Date.UTC( at.getUTCFullYear(), at.getUTCMonth() + 1, 0 ) ).getUTCDate();
		at.setUTCDate( Math.min( wanted, last ) );
		return text( at );
	};
	const touch = window.matchMedia( '(pointer: coarse)' ).matches;
	const redraws = [];

	const arrow = ( back ) => {
		const svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		for ( const [ name, value ] of Object.entries( { viewBox: '0 0 16 16', width: 16, height: 16, 'aria-hidden': 'true', class: 'lbf-turn' } ) ) {
			svg.setAttribute( name, value );
		}
		const path = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		path.setAttribute( 'd', back ? 'M10 3 5 8l5 5' : 'm6 3 5 5-5 5' );
		path.setAttribute( 'fill', 'none' );
		path.setAttribute( 'stroke', 'currentColor' );
		path.setAttribute( 'stroke-width', '2' );
		svg.append( path );
		return svg;
	};

	// The end of the four digit years is no limit of the owner. As in class-date.php.
	const LAST = '9999-12-31';

	const calendar = ( field, inputs, host ) => {
		const range = 2 === inputs.length;
		const inline = 'inline' === field.calendar;
		const first = inputs[ 0 ];
		const id = `${ first.id }-cal`;
		const limit = ( name ) => ( field.relative?.[ name ] ? days.resolve( field.relative[ name ], days.today() ) : ( first.getAttribute( name ) || '' ).replace( LAST, '' ) );
		// While a year is typed, or with one of six digits, there is no day to show.
		const held = () => inputs.map( ( input ) => ( /^[1-9]\d{3}-\d\d-\d\d$/.test( input.value ) ? input.value : '' ) );
		const off = ( day ) => {
			const [ min, max ] = [ limit( 'min' ), limit( 'max' ) ];
			return ( min && day < min ) || ( max && day > max ) || days.off( field, day );
		};
		const pop = make( 'div', { class: `lbf-pop lbf-cal-pop${ inline ? ' lbf-box lbf-cal-inline' : '' }`, id, role: inline ? 'group' : 'dialog', 'aria-label': words.calTitle } );
		const said = make( 'p', { class: 'lbf-cal-note', role: 'status' } );
		const buttons = [];
		let opener = null;
		let shown = '';
		let focus = '';
		// The first day of a period, while the last one is not chosen yet.
		let start = '';
		let drawn = '';

		const start0 = () => {
			const at = held().find( Boolean ) || days.today();
			const [ min, max ] = [ limit( 'min' ), limit( 'max' ) ];
			return min && at < min ? min : max && at > max ? max : at;
		};

		const send = ( input, value ) => {
			if ( input.value !== value ) {
				input.value = value;
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		};

		const close = ( back ) => {
			if ( inline || pop.hidden ) {
				return;
			}
			pop.hidden = true;
			start = '';
			buttons.forEach( ( button ) => button.setAttribute( 'aria-expanded', 'false' ) );
			if ( back ) {
				opener?.focus();
			}
		};

		const choose = ( day ) => {
			if ( off( day ) ) {
				return;
			}
			if ( ! range ) {
				send( first, day );
				focus = day;
				if ( inline ) {
					draw( true );
					return;
				}
				close( true );
				// With a time to choose, that comes next.
				first.closest( '.lbf-datetime' )?.querySelector( '.lbf-time-list' )?.focus();
				return;
			}
			if ( ! start || day < start ) {
				start = day;
				send( inputs[ 1 ], '' );
				send( first, day );
				focus = day;
				said.textContent = words.calEnd;
				draw( true );
				return;
			}
			start = '';
			said.textContent = '';
			send( inputs[ 1 ], day );
			focus = day;
			if ( inline ) {
				draw( true );
			} else {
				close( true );
			}
		};

		const grid = ( from ) => {
			const at = date( from );
			const [ year, number ] = [ at.getUTCFullYear(), at.getUTCMonth() ];
			const head = make( 'tr' );
			// The second of January 2000 was a Sunday.
			for ( let n = 0; n < 7; n++ ) {
				const name = new Date( Date.UTC( 2000, 0, 2 + ( ( n + words.weekStart ) % 7 ) ) );
				head.append( make( 'th', { scope: 'col', abbr: weekday.format( name ) }, narrow.format( name ) ) );
			}
			const body = make( 'tbody' );
			const before = ( at.getUTCDay() - words.weekStart + 7 ) % 7;
			const count = new Date( Date.UTC( year, number + 1, 0 ) ).getUTCDate();
			const [ begin, end ] = range ? held() : [ held()[ 0 ], held()[ 0 ] ];
			const today = days.today();
			let row;
			for ( let cell = 0; cell < before + count || cell % 7; cell++ ) {
				if ( 0 === cell % 7 ) {
					row = make( 'tr' );
					body.append( row );
				}
				if ( cell < before || cell >= before + count ) {
					row.append( make( 'td' ) );
					continue;
				}
				const day = plus( from, cell - before );
				const no = !! off( day );
				const picked = day === begin || day === end;
				const button = make(
					'button',
					{ type: 'button', 'data-day': day, tabindex: day === focus ? '0' : '-1', 'aria-label': long.format( date( day ) ) + ( no ? `, ${ words.calOff }` : '' ) },
					digit.format( date( day ) ).replace( /[^\p{N}]/gu, '' ) || String( date( day ).getUTCDate() )
				);
				if ( no ) {
					button.setAttribute( 'aria-disabled', 'true' );
				}
				if ( day === today ) {
					button.setAttribute( 'aria-current', 'date' );
				}
				const classes = [];
				if ( picked ) {
					classes.push( 'lbf-picked' );
				}
				if ( range && begin && end && begin !== end && day >= begin && day <= end ) {
					classes.push( 'lbf-between', ...( day === begin ? [ 'lbf-from' ] : day === end ? [ 'lbf-to' ] : [] ) );
				}
				row.append( make( 'td', { role: 'gridcell', 'aria-selected': String( picked ), class: classes.join( ' ' ) }, button ) );
			}
			return make( 'table', { role: 'grid', 'aria-label': `${ month.format( at ) } ${ year }` }, make( 'thead', {}, head ), body );
		};

		const wide = () => range && host.getBoundingClientRect().width >= 580;

		const turn = ( n, name ) => {
			shown = months( shown, n );
			focus = shown;
			draw();
			pop.querySelector( `[data-turn="${ name }"]` )?.focus();
		};

		function draw( keep ) {
			if ( ! focus ) {
				focus = start0();
			}
			const two = wide();
			const from = focus.slice( 0, 7 ) + '-01';
			if ( ! shown || from < shown || from > ( two ? months( shown, 1 ) : shown ) ) {
				shown = from;
			}
			const [ min, max ] = [ limit( 'min' ), limit( 'max' ) ];
			const at = date( shown );
			const year = at.getUTCFullYear();
			const now = Number( days.today().slice( 0, 4 ) );
			const low = Math.min( year, min ? Number( min.slice( 0, 4 ) ) : now - 110 );
			const high = Math.max( year, max ? Number( max.slice( 0, 4 ) ) : now + 20 );

			const monthList = make( 'select', { 'aria-label': words.calMonth, 'data-turn': 'month' } );
			for ( let n = 0; n < 12; n++ ) {
				monthList.add( new Option( month.format( new Date( Date.UTC( 2000, n, 1 ) ) ), n, false, n === at.getUTCMonth() ) );
			}
			const yearList = make( 'select', { 'aria-label': words.calYear, 'data-turn': 'year' } );
			for ( let n = low; n <= high; n++ ) {
				yearList.add( new Option( n, n, false, n === year ) );
			}
			for ( const list of [ monthList, yearList ] ) {
				// Not an answer of the form.
				list.addEventListener( 'input', ( event ) => event.stopPropagation() );
				list.addEventListener( 'change', ( event ) => {
					event.stopPropagation();
					turn( 12 * ( yearList.value - year ) + ( monthList.value - at.getUTCMonth() ), list.dataset.turn );
				} );
			}
			const back = make( 'button', { type: 'button', class: 'lbf-cal-turn', 'aria-label': words.calPrev, 'data-turn': 'back' }, arrow( true ) );
			const next = make( 'button', { type: 'button', class: 'lbf-cal-turn', 'aria-label': words.calNext, 'data-turn': 'next' }, arrow( false ) );
			back.disabled = !! min && shown <= min.slice( 0, 7 ) + '-01';
			next.disabled = !! max && ( two ? months( shown, 1 ) : shown ) >= max.slice( 0, 7 ) + '-01';
			back.addEventListener( 'click', () => turn( -1, 'back' ) );
			next.addEventListener( 'click', () => turn( 1, 'next' ) );

			const today = make( 'button', { type: 'button', class: 'lbf-cal-link' }, words.calToday );
			today.disabled = !! off( days.today() );
			today.addEventListener( 'click', () => choose( days.today() ) );
			const clear = make( 'button', { type: 'button', class: 'lbf-cal-link' }, words.calClear );
			clear.addEventListener( 'click', () => {
				start = '';
				said.textContent = '';
				inputs.forEach( ( input ) => send( input, '' ) );
				draw();
				close( true );
			} );

			const second = months( shown, 1 );
			const sheets = [ make( 'div', { class: 'lbf-cal-month' }, grid( shown ) ) ];
			if ( two ) {
				sheets[ 0 ].prepend( make( 'p', { class: 'lbf-cal-name', 'aria-hidden': 'true' }, `${ month.format( at ) } ${ year }` ) );
				sheets.push( make( 'div', { class: 'lbf-cal-month' }, make( 'p', { class: 'lbf-cal-name', 'aria-hidden': 'true' }, `${ month.format( date( second ) ) } ${ second.slice( 0, 4 ) }` ), grid( second ) ) );
			}
			pop.replaceChildren(
				make( 'div', { class: 'lbf-cal-head' }, back, make( 'span', { class: 'lbf-cal-lists' }, monthList, yearList ), next ),
				make( 'div', { class: 'lbf-cal-months' }, ...sheets ),
				make( 'div', { class: 'lbf-cal-foot' }, ...( range ? [] : [ today ] ), said, clear )
			);
			pop.classList.toggle( 'lbf-cal-two', two );
			if ( first.disabled ) {
				pop.querySelectorAll( 'button, select' ).forEach( ( el ) => ( el.disabled = true ) );
			}
			drawn = inputs.map( ( input ) => input.value ).join() + first.disabled;
			if ( keep ) {
				pop.querySelector( `[data-day="${ focus }"]` )?.focus();
			}
		}

		const open = ( from ) => {
			if ( first.disabled ) {
				return;
			}
			opener = from;
			focus = '';
			shown = '';
			start = '';
			said.textContent = '';
			pop.hidden = false;
			pop.classList.remove( 'lbf-up', 'lbf-cal-end' );
			buttons.forEach( ( button ) => button.setAttribute( 'aria-expanded', 'true' ) );
			draw( true );
			const around = host.getBoundingClientRect();
			const under = window.innerHeight - around.bottom;
			pop.classList.toggle( 'lbf-up', pop.offsetHeight > under && around.top > pop.offsetHeight );
			const frame = host.closest( '.lbf' ).getBoundingClientRect();
			const rtl = 'rtl' === getComputedStyle( host ).direction;
			const out = rtl ? around.right - pop.offsetWidth < frame.left : around.left + pop.offsetWidth > frame.right;
			pop.classList.toggle( 'lbf-cal-end', out && ( rtl ? around.left + pop.offsetWidth <= frame.right : around.right - pop.offsetWidth >= frame.left ) );
		};

		pop.addEventListener( 'click', ( event ) => {
			const day = event.target.closest( '[data-day]' )?.dataset.day;
			if ( day ) {
				choose( day );
			}
		} );
		pop.addEventListener( 'keydown', ( event ) => {
			if ( 'Escape' === event.key && ! inline ) {
				event.stopPropagation();
				close( true );
				return;
			}
			if ( 'Tab' === event.key && ! inline ) {
				// The keyboard stays in the dialog until it is closed.
				const stops = [ ...pop.querySelectorAll( 'button:not(:disabled):not([tabindex="-1"]), select:not(:disabled)' ) ];
				const [ edge, other ] = event.shiftKey ? [ stops[ 0 ], stops[ stops.length - 1 ] ] : [ stops[ stops.length - 1 ], stops[ 0 ] ];
				if ( document.activeElement === edge ) {
					event.preventDefault();
					other.focus();
				}
				return;
			}
			if ( ! event.target.dataset.day ) {
				return;
			}
			const side = 'rtl' === window.getComputedStyle( pop ).direction ? -1 : 1;
			const place = ( date( focus ).getUTCDay() - words.weekStart + 7 ) % 7;
			const moves = {
				ArrowLeft: () => plus( focus, -side ),
				ArrowRight: () => plus( focus, side ),
				ArrowUp: () => plus( focus, -7 ),
				ArrowDown: () => plus( focus, 7 ),
				Home: () => plus( focus, -place ),
				End: () => plus( focus, 6 - place ),
				PageUp: () => months( focus, event.shiftKey ? -12 : -1 ),
				PageDown: () => months( focus, event.shiftKey ? 12 : 1 ),
			};
			if ( moves[ event.key ] ) {
				event.preventDefault();
				focus = event.target.dataset.day;
				focus = moves[ event.key ]();
				draw( true );
			}
		} );

		if ( inline ) {
			host.append( pop );
			if ( ! range ) {
				first.classList.add( 'lbf-native' );
				first.tabIndex = -1;
				first.setAttribute( 'aria-hidden', 'true' );
				first.addEventListener( 'focus', () => pop.querySelector( '[data-day][tabindex="0"]' )?.focus() );
			}
			draw();
		} else {
			pop.hidden = true;
			for ( const input of inputs ) {
				let finger = touch;
				const button = make( 'button', { type: 'button', class: 'lbf-cal-button', 'aria-label': words.calOpen, 'aria-haspopup': 'dialog', 'aria-expanded': 'false' }, make( 'span', { 'aria-hidden': 'true', class: 'lbf-cal-icon' } ) );
				const box = make( 'span', { class: 'lbf-cal' } );
				input.before( box );
				box.append( input, button );
				buttons.push( button );
				button.addEventListener( 'click', () => ( pop.hidden ? open( button ) : close( true ) ) );
				input.addEventListener( 'pointerdown', ( event ) => {
					finger = 'mouse' !== event.pointerType;
					if ( finger ) {
						// Only while the finger is on it, or the system opens its own on top of ours. At any
						// other time a keyboard or an assistive technology can write the date.
						input.readOnly = true;
					}
				} );
				for ( const end of [ 'pointerup', 'pointercancel' ] ) {
					// The click, and the focus of iOS, come a little after.
					input.addEventListener( end, () => setTimeout( () => ( input.readOnly = false ), 700 ) );
				}
				input.addEventListener( 'click', ( event ) => {
					// Firefox would open its own.
					event.preventDefault();
					if ( pop.hidden ) {
						// The focus that comes back to the input would open the one of the system.
						open( finger ? button : input );
						// With a mouse the date can still be written.
						if ( ! finger ) {
							input.focus();
						}
					}
				} );
				input.addEventListener( 'keydown', ( event ) => {
					if ( ( 'ArrowDown' === event.key && event.altKey ) || 'F4' === event.key || ( touch && 'Enter' === event.key ) ) {
						event.preventDefault();
						open( input );
					} else if ( 'Escape' === event.key ) {
						close();
					}
				} );
			}
			host.append( pop );
			document.addEventListener( 'pointerdown', ( event ) => ! host.contains( event.target ) && close() );
			host.addEventListener( 'focusout', ( event ) => event.relatedTarget && ! host.contains( event.relatedTarget ) && close() );
		}
		// Written by hand, by a rule or by a reset.
		redraws.push( () => {
			if ( ( inline || ! pop.hidden ) && drawn !== inputs.map( ( input ) => input.value ).join() + first.disabled && ! pop.contains( document.activeElement ) ) {
				focus = start0();
				draw();
			}
		} );
	};

	for ( const field of config.fields ) {
		if ( ! field.calendar ) {
			continue;
		}
		const inputs = [ ...form.elements ].filter( ( el ) => 'date' === el.type && ( el.name === `liberonda_forms[${ field.key }]` || el.name.startsWith( `liberonda_forms[${ field.key }][` ) ) );
		if ( ! inputs.length ) {
			continue;
		}
		let host = inputs[ 0 ].closest( '.lbf-range, .lbf-datetime' );
		if ( ! host ) {
			host = make( 'span', { class: 'lbf-cal-host' } );
			inputs[ 0 ].before( host );
			host.append( inputs[ 0 ] );
		}
		host.classList.add( 'lbf-cal-host' );
		calendar( field, inputs, host );
	}
	const redraw = () => redraws.forEach( ( one ) => one() );
	api.on( 'change', redraw );
	form.addEventListener( 'reset', () => setTimeout( redraw, 0 ) );
};
