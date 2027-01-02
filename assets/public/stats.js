/**
 * Liberonda Forms statistics: tells the site that a form was seen, that somebody began to fill it in,
 * and which field or page they touched last before they left. Numbers only: no cookie, nothing
 * that names a person, and never what was written. The message itself is counted by the server.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).stats = function ( form, api ) {
	'use strict';

	const { config } = api;
	// A browser driven by a program is no visitor.
	if ( ! config.stats || navigator.webdriver ) {
		return;
	}

	const paged = config.pages.length > 1;
	let token = '';
	let waiting = {};
	let timer = 0;
	let seen = false;
	let started = 0;
	let touched = false;
	let ended = false;
	let gone = null;
	let field = '';
	let page = paged ? config.pages[ 0 ].key : '';
	const pages = new Set();

	const host = () => {
		try {
			return new URL( document.referrer ).hostname;
		} catch ( error ) {
			return '';
		}
	};

	// Text and not JSON, so that no browser asks first whether it may: it leaves also while the page closes.
	const send = ( what ) => {
		const body = JSON.stringify( { token, ...what } );
		const url = config.rest + 'seen';
		try {
			if ( ! navigator.sendBeacon?.( url, body ) ) {
				fetch( url, { method: 'POST', body, keepalive: true } ).catch( () => {} );
			}
		} catch ( error ) {
			// A number less.
		}
	};

	const flush = () => {
		clearTimeout( timer );
		timer = 0;
		if ( token && Object.keys( waiting ).length ) {
			send( waiting );
			waiting = {};
		}
	};

	// What happens close together goes in one request.
	const tell = async ( what ) => {
		waiting = { ...waiting, ...what };
		try {
			token = token || ( await api.token() );
		} catch ( error ) {
			return;
		}
		timer = timer || setTimeout( flush, 1000 );
	};

	const reach = () => {
		if ( paged && ! pages.has( page ) ) {
			pages.add( page );
			tell( { pages: [ ...( waiting.pages || [] ), page ] } );
		}
	};

	const see = () => {
		if ( seen ) {
			return;
		}
		seen = true;
		tell( {
			view: 1,
			post: Number( form.elements.liberonda_forms_source?.value ) || 0,
			path: location.pathname,
			ref: host(),
			lang: config.lang,
		} );
		reach();
	};

	// What the server cannot know when the message arrives: how long it took and where people came from.
	const note = () => {
		let input = form.querySelector( 'input[name="liberonda_forms_stats"]' );
		if ( ! input ) {
			input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = 'liberonda_forms_stats';
			form.append( input );
		}
		input.value = JSON.stringify( { ...( started ? { t: Math.round( ( Date.now() - started ) / 1000 ) } : {} ), r: host() } );
	};

	const keyOf = ( el ) => /^liberonda_forms\[([a-z0-9_]+)\]/.exec( el.name || '' )?.[ 1 ];

	const begin = ( event ) => {
		const el = event.target;
		// Values written by a script, a prefilled field say, are no beginning.
		if ( ended || el.form !== form || ! ( event.isTrusted || touched ) ) {
			return;
		}
		const key = keyOf( el );
		if ( ! key ) {
			return;
		}
		field = key;
		if ( ! started ) {
			started = Date.now();
			see();
			tell( { start: 1 } );
		}
	};
	document.addEventListener( 'input', begin );
	document.addEventListener( 'change', begin );
	document.addEventListener( 'focusin', ( event ) => {
		if ( started && event.target.form === form ) {
			field = keyOf( event.target ) || field;
		}
	} );
	const roots = () => document.querySelectorAll( `[data-lbf-form="${ form.id }"]` );
	for ( const name of [ 'pointerdown', 'keydown' ] ) {
		document.addEventListener( name, ( event ) => {
			touched = touched || ( event.isTrusted && !! event.target.closest?.( `[data-lbf-form="${ form.id }"]` ) );
		}, { capture: true, passive: true } );
	}

	api.on( 'page', ( event ) => {
		page = event.detail?.key ?? page;
		if ( seen ) {
			reach();
		}
	} );
	// The message did not leave or was not accepted: the person is still here.
	const stays = () => ( ended = false );
	api.on( 'submit', ( event ) => {
		note();
		ended = true;
		setTimeout( () => event.defaultPrevented && stays() );
	} );
	api.on( 'error', stays );

	const leave = () => {
		if ( started && ! ended && ! gone ) {
			gone = { field, page };
			waiting.left = gone;
		}
		flush();
	};
	const comeBack = () => {
		if ( ! gone ) {
			return;
		}
		if ( waiting.left ) {
			// It had not been told yet.
			delete waiting.left;
		} else {
			tell( { back: gone } );
		}
		gone = null;
	};
	document.addEventListener( 'visibilitychange', () => ( 'hidden' === document.visibilityState ? leave() : comeBack() ) );
	window.addEventListener( 'pagehide', leave );
	window.addEventListener( 'pageshow', ( event ) => event.persisted && comeBack() );

	// In sight: also in a pop-up that opens later. A page loaded in advance is not in sight.
	if ( ! window.IntersectionObserver ) {
		see();
		return;
	}
	let inside = false;
	const look = () => {
		if ( inside && 'visible' === document.visibilityState && ! document.prerendering ) {
			observer.disconnect();
			document.removeEventListener( 'visibilitychange', look );
			see();
		}
	};
	const observer = new IntersectionObserver( ( entries ) => {
		inside = entries.some( ( entry ) => entry.isIntersecting );
		look();
	} );
	( roots().length ? roots() : [ form ] ).forEach( ( el ) => observer.observe( el ) );
	document.addEventListener( 'visibilitychange', look );
	document.addEventListener( 'prerenderingchange', look, { once: true } );
};
