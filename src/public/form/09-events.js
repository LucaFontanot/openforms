		/* Piece 9: listeners, the API for modules and the start on page load; closes the function. */

		form.addEventListener( 'submit', ( event ) => {
			try {
				if ( busy ) {
					event.preventDefault();
					return;
				}
				// "Save and continue later", when its own script did not take the click: the browser posts it.
				if ( 'liberonda_forms_draft' === event.submitter?.name ) {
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
					all( '.lbf-messages .lbf-confirmation' )[ 0 ].append( make( 'p', { class: 'lbf-preview-note' }, ui.preview ) );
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
			const [ , first, row, sub ] = /^liberonda_forms\[([a-z0-9_]+)\](?:\[(\d+)\]\[([a-z][a-z0-9_]*)\])?/.exec( el.name ) || [];
			const key = groups.has( first ) && sub ? `${ first }][${ row }][${ sub }` : first;
			// Out of sight once "Other" is no longer chosen: its words would be sent all the same.
			const own = key && 'change' === event.type && /^(checkbox|radio|select)/.test( el.type ) && controls( key );
			const other = own && own.find( ( one ) => 'other' === partName( one, key ) );
			if ( other?.value && ! own.some( ( one ) => ( one.checked && '__other__' === one.value ) || [ ...( one.selectedOptions || [] ) ].some( ( o ) => '__other__' === o.value ) ) ) {
				other.value = '';
			}
			touched( key );
		};
		const touched = ( key ) => {
			// Other answers are another message, also those in the boxes of other plugins: what a
			// failed sending used is not used for them, or the server would think it a replay.
			attempt = '';
			if ( null !== pending ) {
				pending = token = null;
			}
			if ( key ) {
				delete typed[ key ];
			}
			update();
			if ( ! noneChosen() ) {
				markLine( false );
			}
			// An error goes away as soon as it is put right, and no new one appears while typing,
			// except too many characters: nothing cuts the text, so it is said at once.
			const field = key && fieldOf( key );
			if ( groups.has( field?.group ) && errorsOf( field.group ).length && ! checkRows( groups.get( field.group ) )[ field.group ] ) {
				clearError( field.group );
			}
			if ( groups.has( key ) ) {
				if ( errorsOf( key ).length && ! checkRows( field )[ key ] ) {
					clearError( key );
				}
				return;
			}
			const over = field?.maxlength && 'password' !== field.type && [ ...String( read( field ) ) ].length > field.maxlength;
			if ( field && ( over || errorsOf( key ).length ) ) {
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
			const button = event.target.closest?.( '[data-lbf-back], [data-lbf-next]' );
			if ( button && button.closest( `[data-lbf-form="${ dom }"]` ) ) {
				move( button.hasAttribute( 'data-lbf-next' ) ? 1 : -1 );
			}
		} );
		// Coming back, the browser fills the fields again: show what those answers ask for.
		window.addEventListener( 'pageshow', ( event ) => {
			if ( event.persisted ) {
				setBusy( false );
				// Asked for now, not when it is sent: a token as old as the message looks like a program.
				if ( ! data.preview && ! token && null === pending ) {
					fetchToken();
				}
			}
			update();
		} );

		const api = {
			config: data,
			get: ( key ) => current.values?.[ key ] ?? current.cells?.[ key ],
			set: ( key, value ) => {
				const field = fieldOf( key );
				if ( field && data.texts.fields[ key ] ) {
					delete typed[ key ];
					write( field, value );
					update();
				}
			},
			field: wrapper,
			// For types with controls of their own.
			controls,
			part: partName,
			changed: touched,
			state: ( key ) => current.state?.[ key ],
			token: async () => ( token || ( await fetchToken() ) )?.value || '',
			// What modules share with the form: words, digits, and days as the server counts them.
			count: wordCount,
			figures,
			number,
			day: { today, resolve, written, off: dayOff },
			before: ( fn ) => befores.push( fn ),
			// For what shows the form in its own way: the answer as people read it, whether these
			// fields are right (it says so under them), and the page of a field.
			shown: ( key ) => {
				const field = fieldOf( key );
				return field && data.texts.fields[ key ] ? shown( field ) : '';
			},
			check: ( keys ) => Object.entries( validate( keys ) ).map( ( [ key, error ] ) => showError( inner( key ), error ) ).length < 1,
			go: ( key ) => {
				const page = wrapper( key )?.closest( '.lbf-page' ) || pageNodes().find( ( node ) => node.dataset.lbfPage === key );
				if ( page ) {
					showPage( pageNodes().filter( pageShown ).indexOf( page ), true );
				}
			},
			on: ( name, fn ) => form.addEventListener( 'liberonda_forms:' + name.replace( /^liberonda_forms:/, '' ), fn ),
			// What a module starts on: all of the page but the rows of repeating groups, in which
			// repeater.js starts it again with these narrowed to one row.
			all: ( selector ) => [ ...document.querySelectorAll( selector ) ].filter( ( el ) => ! el.closest( '[data-lbf-row]' ) ),
			// Repeating groups: as many rows as asked for (gives how many there are), and what is in them.
			rows: ( key, count ) => {
				if ( undefined !== count && groups.has( key ) ) {
					own( groups.get( key ), 'rows' )?.( groups.get( key ), api, count );
				}
				return rowsOf( key ).length;
			},
			// What another module may watch for its controls: the same as all().
			holds: ( el ) => ! el.closest( '[data-lbf-row]' ),
			rowsOf: ( key ) => rowsOf( key ).map( ( row, n ) => ( { ...row, blank: !! current.raw?.[ key ]?.[ n ]?._blank } ) ),
			rowLimits: ( key ) => bounds( groups.get( key ), current.state?.[ key ] ),
			write,
			update: () => update(),
			request: ( path ) => fetch( data.rest + path ).then( ( response ) => response.json() ),
		};

		// A page put together by a script may hold what only a browser without one should see.
		groups.forEach( ( field, key ) => wrapper( key )?.querySelectorAll( 'noscript' ).forEach( ( el ) => el.remove() ) );
		form.classList.add( 'lbf-js' );
		update();
		for ( const module of Object.values( window.liberondaFormsModules || {} ) ) {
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
		const page = invalid?.closest( '.lbf-page' );
		if ( page ) {
			showPage( pageNodes().filter( pageShown ).indexOf( page ) );
		}
		all( '.lbf-messages .lbf-summary-errors' )[ 0 ]?.focus();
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
		const form = make( 'form', { id: dom, class: 'lbf-form', method: 'post', action: `#${ dom }-lbf-messages`, 'data-lbf-form': dom } );
		if ( wrap.classList.contains( 'lbf-piece' ) ) {
			// Parts: an element of its own, outside whatever surrounds them.
			document.body.append( form );
			return;
		}
		form.append( ...[ ...wrap.childNodes ].filter( ( node ) => node !== script ) );
		wrap.prepend( form );
	};

	// A page cached by 0.1.0 has the colours of the owner in its HTML and asks for form.css only,
	// which held their rules then. Both sheets set the property, so their addresses do not matter.
	const dress = ( { challenge } ) => {
		const old = document.querySelector( '.liberonda_forms[class*="lbf-d-"]:not([class*="lbf-f-"])' );
		const id = 'liberonda_forms_design-css';
		if ( old && challenge && ! document.getElementById( id ) && '0' === window.getComputedStyle( old ).getPropertyValue( '--lbf-dressed' ).trim() ) {
			document.head.append( make( 'link', { id, rel: 'stylesheet', href: challenge.replace( /challenge(\.min)?\.js/, 'design.min.css' ) } ) );
		}
	};

	const boot = () => {
		for ( const script of document.querySelectorAll( 'script[data-lbf-data]' ) ) {
			const dom = script.dataset.lbfData;
			if ( started.has( dom ) ) {
				continue;
			}
			started.add( dom );
			try {
				adopt( script, dom );
				const data = JSON.parse( script.textContent );
				dress( data );
				start( data, dom );
			} catch ( error ) {
				// Nothing may stay hidden in a form the script could not take over.
				document.querySelectorAll( `[data-lbf-form="${ dom }"]` ).forEach( ( root ) => {
					root.querySelectorAll( '.lbf-page, .lbf-field:not(.lbf-t-hidden), .lbf-section, .lbf-submit' ).forEach( ( el ) => ( el.hidden = false ) );
				} );
				window.console?.error( error );
			}
		}
	};

	// A form that opens over the page arrives when the others have long started.
	document.addEventListener( 'liberonda_forms:boot', boot );

	// Deferred scripts that add modules run before DOMContentLoaded. A script added after it
	// finds only "load" still to come; each form starts once.
	if ( 'complete' === document.readyState ) {
		boot();
	} else {
		document.addEventListener( 'DOMContentLoaded', boot );
		window.addEventListener( 'load', boot );
	}
}() );
