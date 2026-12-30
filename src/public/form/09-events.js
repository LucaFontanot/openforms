		/* Piece 9: listeners, the API for modules and the start on page load; closes the function. */

		form.addEventListener( 'submit', ( event ) => {
			try {
				if ( busy ) {
					event.preventDefault();
					return;
				}
				update();
				const list = pageNodes().filter( pageShown );
				// Enter on an earlier page goes forward, it does not send.
				if ( list.length > 1 && index < list.length - 1 ) {
					move( 1 );
					event.preventDefault();
					return;
				}
				if ( refused( validate() ) ) {
					event.preventDefault();
					return;
				}
				if ( data.preview ) {
					// What visitors would read after sending; nothing leaves the page.
					event.preventDefault();
					const chosen = data.confirmations.find( ( item ) => test( item.when, current.values, numericKeys( data.fields ) ) );
					finish( { confirmation: { html: chosen?.html || ui.thanks } } );
					all( '.opf-messages .opf-confirmation' )[ 0 ].append( make( 'p', { class: 'opf-preview-note' }, ui.preview ) );
					return;
				}
				if ( ! emit( 'submit', { values: current.values } ) ) {
					event.preventDefault();
					return;
				}
				setBusy( true );
				event.preventDefault();
				last = undefined;
				stored = false;
				send()
					.then( handle )
					.catch( ( error ) => {
						// Something in the script broke: the browser posts the form by itself.
						if ( ! error.network ) {
							window.console?.error( error );
							if ( stored ) {
								finish( {} );
							} else {
								natively();
							}
							return;
						}
						// No network, or no answer: what was typed stays.
						setBusy( false );
						report( ui.network );
						emit( 'error', { error } );
					} );
			} catch ( error ) {
				// The browser posts the form by itself.
				window.console?.error( error );
			}
		} );

		const changed = ( event ) => {
			const el = event.target;
			if ( el.form !== form ) {
				return;
			}
			// Other answers are another message, also those in the boxes of other plugins: what a
			// failed sending used is not used for them, or the server would think it a replay.
			attempt = '';
			if ( null !== pending ) {
				pending = token = null;
			}
			const key = /^opf\[([a-z0-9_]+)\]/.exec( el.name )?.[ 1 ];
			if ( key ) {
				delete typed[ key ];
			}
			update();
			// An error goes away as soon as it is put right, and no new one appears while typing,
			// except too many characters: nothing cuts the text, so it is said at once.
			const field = key && data.fields.find( ( item ) => item.key === key );
			const over = field?.maxlength && 'password' !== field.type && [ ...String( read( field ) ) ].length > field.maxlength;
			if ( field && ( over || document.getElementById( `${ dom }-${ key }-error` ) ) ) {
				const error = check( field );
				if ( error ) {
					showError( key, error );
				} else {
					clearError( key );
				}
			}
		};
		document.addEventListener( 'input', changed );
		document.addEventListener( 'change', changed );
		for ( const [ name, signal ] of [ [ 'keydown', 'keys' ], [ 'pointerdown', 'pointer' ], [ 'paste', 'paste' ] ] ) {
			document.addEventListener( name, ( event ) => event.target.form === form && signals[ signal ]++, true );
		}
		document.addEventListener( 'click', ( event ) => {
			const button = event.target.closest?.( '[data-opf-back], [data-opf-next]' );
			if ( button && button.closest( `[data-opf-form="${ dom }"]` ) ) {
				move( button.hasAttribute( 'data-opf-next' ) ? 1 : -1 );
			}
		} );
		// Coming back, the browser fills the fields again: show what those answers ask for.
		window.addEventListener( 'pageshow', ( event ) => {
			if ( event.persisted ) {
				setBusy( false );
			}
			update();
		} );

		const api = {
			config: data,
			get: ( key ) => current.values?.[ key ],
			set: ( key, value ) => {
				const field = inputs.find( ( item ) => item.key === key );
				if ( field ) {
					delete typed[ key ];
					write( field, value );
					update();
				}
			},
			field: wrapper,
			on: ( name, fn ) => form.addEventListener( 'opf:' + name.replace( /^opf:/, '' ), fn ),
			request: ( path ) => fetch( data.rest + path ).then( ( response ) => response.json() ),
		};

		form.classList.add( 'opf-js' );
		update();
		for ( const module of Object.values( window.opfModules || {} ) ) {
			try {
				module( form, api );
			} catch ( error ) {
				window.console?.error( error );
			}
		}
		// Only now: had something failed above, the browser would still check the form.
		form.noValidate = true;
		// Open where the server found the first mistake.
		const invalid = [ ...form.elements ].find( ( el ) => 'true' === el.getAttribute( 'aria-invalid' ) );
		const page = invalid?.closest( '.opf-page' );
		if ( page ) {
			showPage( pageNodes().filter( pageShown ).indexOf( page ) );
		}
		all( '.opf-messages .opf-summary-errors' )[ 0 ]?.focus();
		// A preview saves nothing, and a draft has no token to give.
		if ( ! data.preview ) {
			fetchToken();
		}
		emit( 'ready' );
	}

	// Placed inside another form, the browser drops our form element: it is made here, and the
	// controls find it by their form attribute. A whole form cannot be sent from such a page
	// without JavaScript; fields placed as separate blocks or shortcodes can.
	const adopt = ( script, dom ) => {
		const wrap = script.parentElement;
		if ( document.getElementById( dom ) || ! wrap.querySelector( `[form="${ dom }"]` ) ) {
			return;
		}
		const form = make( 'form', { id: dom, class: 'opf-form', method: 'post', action: `#${ dom }-opf-messages`, 'data-opf-form': dom } );
		if ( wrap.classList.contains( 'opf-piece' ) ) {
			// Parts: an element of its own, outside whatever surrounds them.
			document.body.append( form );
			return;
		}
		form.append( ...[ ...wrap.childNodes ].filter( ( node ) => node !== script ) );
		wrap.prepend( form );
	};

	const boot = () => {
		for ( const script of document.querySelectorAll( 'script[data-opf-data]' ) ) {
			const dom = script.dataset.opfData;
			if ( started.has( dom ) ) {
				continue;
			}
			started.add( dom );
			try {
				adopt( script, dom );
				start( JSON.parse( script.textContent ), dom );
			} catch ( error ) {
				// Nothing may stay hidden in a form the script could not take over.
				document.querySelectorAll( `[data-opf-form="${ dom }"]` ).forEach( ( root ) => {
					root.querySelectorAll( '.opf-page, .opf-field:not(.opf-t-hidden), .opf-section, .opf-submit' ).forEach( ( el ) => ( el.hidden = false ) );
				} );
				window.console?.error( error );
			}
		}
	};

	// Deferred scripts that add modules run before DOMContentLoaded. A script added after it
	// finds only "load" still to come; each form starts once.
	if ( 'complete' === document.readyState ) {
		boot();
	} else {
		document.addEventListener( 'DOMContentLoaded', boot );
		window.addEventListener( 'load', boot );
	}
}() );
