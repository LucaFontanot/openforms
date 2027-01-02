	/* Piece 2: what every form on the page starts with, the message box and the copy button. */

	window.liberondaFormsLogic = { state, test };

	/* One form on the page. */

	const started = new Set();
	// The answers of the plugin; anything else comes from something in between.
	const KNOWN = /^(ok|invalid|challenge|error)$/;

	// Where the site asks for Trusted Types, HTML and script addresses go in through a policy of
	// this name, when the site allows it; the values are the server's own.
	let policy;
	const trusted = ( kind, value ) => {
		if ( ! window.trustedTypes ) {
			return value;
		}
		policy = policy || window.trustedTypes.createPolicy( 'liberonda-forms', { createHTML: ( text ) => text, createScriptURL: ( text ) => text } );
		return policy[ kind ]( value );
	};

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};

	// These checks are never stricter than the server's. A domain in other letters is left to it.
	const EMAIL = /^[A-Za-z0-9!#$%&'*+/=?^_`{|}~.-]+@([A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+|(?=[^@]*[^\x00-\x7f])[^\s@]+)$/;
	const URL_SHAPE = /^https?:\/\/([^\s/?#@]+@)?[^\s/?#@:.]+(\.[^\s/?#@:.]+)+\.?(:\d+)?([/?#][^\s<>"]*)?$/i;
	const CONSENT = /^(privacy|terms|toggle)$/;
	// Written as a number of the language.
	const WRITTEN = /^(number|currency|quantity|product)$/;
	const COMPOSED = /^(name|address|daterange)$/;
	// As the server cleans: control characters go, and only PHP's spaces are trimmed, so that a
	// no-break space stays part of what was written.
	const trim = ( text ) => text.replace( /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/g, '' ).replace( /^[ \t\n\r]+|[ \t\n\r]+$/g, '' );
	// Digits of every script become 0-9, as on the server: they come in runs of ten.
	const figures = ( text ) =>
		text.replace( /(?![0-9])\p{Nd}/gu, ( c ) => {
			const point = c.codePointAt( 0 );
			let zero = point;
			while ( /\p{Nd}/u.test( String.fromCodePoint( zero - 1 ) ) ) {
				zero--;
			}
			return ( point - zero ) % 10;
		} );

	function start( data, dom ) {
		const form = document.getElementById( dom );
		const all = ( selector ) => [ ...document.querySelectorAll( `[data-lbf-form="${ dom }"]${ selector }` ) ];
		const ui = data.texts.ui;
		// A request may not hang for ever. It fails only when no answer arrives: an answer that
		// is not JSON, a firewall page say, is null.
		const request = ( path, options, ms ) => {
			const stop = new AbortController();
			const timer = setTimeout( () => stop.abort(), ms );
			return fetch( data.rest + path, { ...options, signal: stop.signal } )
				.then( ( response ) =>
					response.json().catch( ( error ) => {
						if ( stop.signal.aborted ) {
							throw error;
						}
						return null;
					} )
				)
				.catch( ( error ) => {
					throw Object.assign( error, { network: true, late: stop.signal.aborted } );
				} )
				.finally( () => clearTimeout( timer ) );
		};
		const post = ( path, body ) => request( path, { method: 'POST', body, headers: { Accept: 'application/json' } }, 30000 );
		const emit = ( name, detail ) => ( form || document.body ).dispatchEvent( new CustomEvent( 'liberonda_forms:' + name, { bubbles: true, cancelable: true, detail } ) );

		const messageBox = () => {
			let box = all( '.lbf-messages' )[ 0 ];
			if ( ! box ) {
				box = make( 'div', { class: 'lbf-messages', 'data-lbf-form': dom } );
				const before = all( '.lbf-actions' )[ 0 ] || form;
				before.parentNode.insertBefore( box, before );
			}
			return box;
		};

		const wireCopy = () => {
			for ( const button of all( '.lbf-messages [data-lbf-copy]' ) ) {
				button.hidden = false;
				button.onclick = () => {
					if ( button.getAttribute( 'aria-disabled' ) ) {
						return;
					}
					button.setAttribute( 'aria-disabled', 'true' );
					const body = new FormData();
					body.append( 'copy', button.dataset.lbfCopy );
					post( 'copy', body ).then(
						( answer ) => {
							// An error page of WordPress is not for the visitor: the button stays.
							if ( ! KNOWN.test( answer?.status ) ) {
								button.removeAttribute( 'aria-disabled' );
								return;
							}
							const said = make( 'span', { role: 'status', tabindex: '-1' }, answer.message || '' );
							button.replaceWith( said );
							said.focus();
						},
						() => button.removeAttribute( 'aria-disabled' )
					);
				};
			}
		};

		if ( data.done ) {
			wireCopy();
			all( '.lbf-messages .lbf-confirmation' )[ 0 ]?.focus();
			return;
		}
		if ( ! form ) {
			return;
		}

		const options = data.options || {};
		const ruled = ( field ) => ( {
			...field,
			logic: data.logic[ field.key ] || [],
			options: ( options[ field.key ] || [] ).map( ( [ value, when ] ) => ( { value, when } ) ),
			...( field.fields ? { fields: field.fields.map( ruled ) } : {} ),
		} );
		const doc = { fields: data.fields.map( ruled ) };
		const inputs = data.fields.filter( ( field ) => data.texts.fields[ field.key ] );
		const opened = Date.now();
		const signals = { keys: 0, pointer: 0, paste: 0 };
		const typed = {};
		let current = {};
		let token = null;
		// The token of a sending whose answer never came: it goes again, so it is stored once.
		let pending = null;
		// What was last posted, and whether the server said it has the message.
		let last;
		let stored = false;
		// A name for this filled form, the same on every retry, so that it is stored once even
		// without a token. Empty until it is sent; a change of the answers or a success ends it.
		let attempt = '';
		let busy = false;
		let index = 0;

