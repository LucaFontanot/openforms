/* Opening hours, places and countdowns. The server decides who may send a form; this only keeps the
   page up to date, since a cached page may be hours old and is the same for everybody. */
( function () {
	'use strict';

	const KEY = 'liberonda_forms_browser';
	const MINUTE = 60000;
	let drift = 0;

	/* A random number for the forms that count by browser. It is made only for them, and it stays
	   here: the site stores a hash that is of no use elsewhere. */
	const browser = ( make ) => {
		try {
			let id = window.localStorage.getItem( KEY );
			if ( ! id && make ) {
				id = [ ...window.crypto.getRandomValues( new Uint8Array( 16 ) ) ].map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
				window.localStorage.setItem( KEY, id );
			}
			return id || '';
		} catch ( error ) {
			return '';
		}
	};

	/** How things are now, or null when the site does not answer. */
	const ask = async ( set ) => {
		const path = `${ set.rest }limits/${ set.id }`;
		const headers = browser() ? { 'X-Liberonda-Forms-Browser': browser() } : {};
		try {
			const response = await window.fetch( `${ path }${ path.includes( '?' ) ? '&' : '?' }lang=${ encodeURIComponent( set.lang ) }&page=${ Number( set.page ) || 0 }`, { headers, cache: 'no-store' } );
			const state = response.ok ? await response.json() : null;
			drift = state ? state.now * 1000 - Date.now() : drift;
			return state;
		} catch ( error ) {
			return null;
		}
	};

	/** Gets the page again past the caches. Not twice in ten minutes: then the page would go round. */
	const again = () => {
		const url = new URL( window.location.href );
		if ( Date.now() - Number( url.searchParams.get( 'liberonda_forms_open' ) || 0 ) < 10 * MINUTE ) {
			return false;
		}
		url.searchParams.set( 'liberonda_forms_open', Date.now() );
		window.location.replace( url );
		return true;
	};

	const wait = ( seconds, lang ) => {
		const parts = [
			[ 'day', Math.floor( seconds / 86400 ) ],
			[ 'hour', Math.floor( seconds / 3600 ) % 24 ],
			[ 'minute', Math.floor( seconds / 60 ) % 60 ],
			[ 'second', seconds % 60 ],
		];
		const first = Math.min( 2, Math.max( 0, parts.findIndex( ( part ) => part[ 1 ] ) ) );
		return parts
			.slice( first, first + 2 )
			.map( ( [ unit, value ] ) => new Intl.NumberFormat( lang, { style: 'unit', unit, unitDisplay: 'long' } ).format( value ) )
			.join( ' ' );
	};

	/** Counts down in an element, and says when it is over. Without the words of the browser the date stays. */
	const count = ( root, lang, done ) => {
		for ( const line of root.querySelectorAll( '.lbf-countdown[data-lbf-until]:not([data-lbf-runs])' ) ) {
			line.dataset.lbfRuns = 1;
			const tick = () => {
				const left = Math.ceil( Number( line.dataset.lbfUntil ) - ( Date.now() + drift ) / 1000 );
				if ( ! line.isConnected || left <= 0 ) {
					window.clearInterval( timer );
					if ( line.isConnected ) {
						line.hidden = true;
						// A moment later, so that the clock of the site is past it too.
						window.setTimeout( done, 1500 );
					}
					return;
				}
				try {
					const text = line.dataset.lbfLeft.replace( '%s', () => wait( left, lang ) );
					if ( line.textContent !== text ) {
						line.textContent = text;
					}
				} catch ( error ) {
					window.clearInterval( timer );
				}
			};
			const timer = window.setInterval( tick, 1000 );
			tick();
		}
	};
	const tongue = ( lang ) => ( lang || 'en' ).replace( /_/g, '-' );

	/* A form that was open when the page was made. */
	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).limits = function ( form, api ) {
		const set = api.config.limits;
		if ( ! set || api.config.done ) {
			return;
		}
		const root = `[data-lbf-form="${ form.id }"]`;
		const whole = form.closest( '.lbf-whole' );
		const blocks = whole ? [ whole ] : [ ...document.querySelectorAll( `.lbf-piece${ root }` ) ];
		const where = { id: api.config.id, rest: api.config.rest, lang: api.config.lang, page: set.page };
		let places = set.places;
		let notice = null;
		let holder = null;
		let sent = false;
		const gone = [];

		if ( set.browser && browser( true ) ) {
			form.append( Object.assign( document.createElement( 'input' ), { type: 'hidden', name: 'liberonda_forms_browser', value: browser() } ) );
		}

		const mark = ( el, text, free ) => {
			const option = 'OPTION' === el.tagName;
			if ( option ) {
				el.dataset.lbfName = el.dataset.lbfName ?? el.text;
				const name = text ? `${ el.dataset.lbfName } (${ text })` : el.dataset.lbfName;
				if ( el.text !== name ) {
					el.text = name;
				}
			} else {
				const label = el.closest( 'label' );
				let note = label?.querySelector( '.lbf-places' );
				if ( label && text && ! note ) {
					note = Object.assign( document.createElement( 'span' ), { className: 'lbf-places' } );
					label.append( ' ', note );
				}
				if ( note && note.textContent !== text ) {
					note.textContent = text;
				}
				label?.classList.toggle( 'lbf-full', ! free );
			}
			// What was chosen stays chosen: the site says so if the place is gone.
			if ( ! free && ! ( option ? el.selected : el.checked ) ) {
				el.disabled = true;
				el.dataset.lbfFull = 1;
			} else if ( el.dataset.lbfFull ) {
				el.disabled = false;
				delete el.dataset.lbfFull;
			}
		};
		const draw = () => {
			for ( const [ key, rows ] of Object.entries( places || {} ) ) {
				const box = api.field( key );
				const choices = box ? [ ...box.querySelectorAll( 'input[type="radio"], input[type="checkbox"], option' ) ] : [];
				for ( const [ value, text, free ] of rows ) {
					choices.filter( ( el ) => el.value === value ).forEach( ( el ) => mark( el, text, free ) );
				}
			}
		};

		const refresh = async ( first ) => {
			const state = await ask( where );
			if ( ! state || ! form.isConnected ) {
				return;
			}
			if ( ! state.reason ) {
				( holder || notice )?.remove();
				holder = null;
				notice = null;
				gone.splice( 0 ).forEach( ( block ) => ( block.hidden = false ) );
				places = state.places;
				draw();
				return;
			}
			// The thanks say it all: "already sent" above them would read as a mistake.
			if ( sent ) {
				return;
			}
			if ( first && state.again && again() ) {
				return;
			}
			if ( ! notice ) {
				notice = Object.assign( document.createElement( 'div' ), { className: 'lbf-limits' } );
				notice.setAttribute( 'role', 'status' );
				if ( whole ) {
					whole.prepend( notice );
				} else if ( blocks.length ) {
					// The parts hide one by one, so the notice has a box of its own that looks like theirs.
					holder = blocks[ 0 ].cloneNode( false );
					delete holder.dataset.lbfForm;
					holder.append( notice );
					blocks[ 0 ].before( holder );
				}
			}
			notice.innerHTML = state.html;
			count( notice, tongue( where.lang ), () => refresh( false ) );
			// Somebody who is writing keeps what they wrote, with the reason above it.
			if ( first ) {
				for ( const block of whole ? [ form ] : blocks ) {
					if ( ! block.hidden ) {
						block.hidden = true;
						gone.push( block );
					}
				}
			}
		};

		draw();
		api.on( 'change', draw );
		api.on( 'success', () => ( sent = true ) );
		for ( const block of blocks ) {
			count( block, tongue( where.lang ), () => refresh( false ) );
		}
		refresh( true );
		if ( Object.keys( places || {} ).length ) {
			window.setInterval( () => document.hidden || ! form.isConnected || refresh( false ), MINUTE );
		}
	};

	/* A box that took the place of a form. */
	const closed = ( box ) => {
		const set = JSON.parse( box.dataset.lbfLimits );
		delete box.dataset.lbfLimits;
		const refresh = async () => {
			const state = await ask( set );
			if ( ! state || ! box.isConnected ) {
				return;
			}
			// The page asks for the password by itself, whatever the rest says.
			if ( ! state.reason ) {
				if ( 'password' !== set.reason ) {
					again();
				}
			} else if ( state.reason !== set.reason && ! ( state.again && again() ) ) {
				set.reason = state.reason;
				box.innerHTML = state.html;
				count( box, tongue( set.lang ), refresh );
			}
		};
		count( box, tongue( set.lang ), refresh );
		refresh();
	};
	const start = () => document.querySelectorAll( '[data-lbf-limits]' ).forEach( closed );
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
	document.addEventListener( 'liberonda_forms:boot', start );
} )();
