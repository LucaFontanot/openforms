		/* Piece 7 (inside start): messages under the fields and the summary above the form. */

		const describe = ( el, id, on ) => {
			const ids = ( el.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( ( one ) => one && one !== id );
			if ( on ) {
				ids.push( id );
			}
			if ( ids.length ) {
				el.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				el.removeAttribute( 'aria-describedby' );
			}
		};

		// What carries the mark of a mistake: a type of its own may have no control with a name.
		const marked = ( key ) => {
			const list = controls( key ).filter( ( el ) => 'hidden' !== el.type );
			return list.length ? list : [ document.getElementById( idOf( key ) ) ].filter( Boolean );
		};

		// The messages of a field: one at its end, or one under each box it means.
		const errorsOf = ( key ) => [ document.getElementById( `${ idOf( key ) }-error` ), ...( ( ! groups.has( key ) && wrapper( key )?.querySelectorAll( '[data-lbf-part] > .lbf-error' ) ) || [] ) ].filter( Boolean );

		const clearError = ( key ) => {
			const list = marked( key );
			list.forEach( ( el ) => el.removeAttribute( 'aria-invalid' ) );
			for ( const said of errorsOf( key ) ) {
				list.forEach( ( el ) => describe( el, said.id, false ) );
				said.remove();
			}
		};

		// The products of which one at least must be chosen, and the line above them that says so.
		// When none is chosen the line itself is the error.
		const group = () => inputs.filter( ( field ) => field.one_of && current.state[ field.key ].visible && ! current.state[ field.key ].disabled );
		const noneChosen = () => {
			const list = group();
			return list.every( ( field ) => 0 === Number( read( field ) || 0 ) ) ? list[ 0 ] : undefined;
		};
		const line = () => all( '.lbf-one-of' )[ 0 ];
		const markLine = ( on ) => {
			const said = line()?.firstElementChild;
			said?.classList.toggle( 'lbf-error', on );
			said?.classList.toggle( 'lbf-help', ! on );
		};

		// Returns the id of the control to go to.
		const showError = ( key, error ) => {
			clearError( key );
			const wrap = wrapper( key );
			if ( ! wrap ) {
				return null;
			}
			// Hiding content never skips a required field: with a mistake it shows itself.
			for ( let node = wrap.closest( '[data-lbf-when]' ); node; node = node.parentElement.closest( '[data-lbf-when]' ) ) {
				node.dataset.lbfForced = 1;
				node.hidden = false;
			}
			const list = marked( key );
			if ( error.line && line() ) {
				markLine( true );
				return list[ 0 ]?.id;
			}
			const id = `${ idOf( key ) }-error`;
			const parts = error.part ? { [ error.part ]: error.message } : error.parts || {};
			// Under the box it means; the boxes of a telephone number are drawn as one.
			const boxes = [ ...wrap.querySelectorAll( '.lbf-parts:not(.lbf-phone) > [data-lbf-part]' ) ].filter( ( box ) => ! box.hidden && has( parts, box.dataset.lbfPart ) );
			const placed = boxes.map( ( box ) => box.dataset.lbfPart );
			for ( const box of boxes ) {
				box.append( make( 'span', { class: 'lbf-error', id: `${ idOf( key ) }-${ box.dataset.lbfPart }-error` }, parts[ box.dataset.lbfPart ] ) );
			}
			const elsewhere = placed.map( ( part ) => parts[ part ] );
			const messages = [ ...new Set( [ error.message, ...Object.keys( parts ).filter( ( part ) => ! placed.includes( part ) ).map( ( part ) => parts[ part ] ) ] ) ].filter( ( text ) => text && ! elsewhere.includes( text ) );
			if ( messages.length ) {
				( wrap.querySelector( 'fieldset' ) || wrap ).append( make( 'span', { class: 'lbf-error', id }, messages.join( ' ' ) ) );
			}
			const named = list.filter( ( el ) => has( parts, partName( el, key ) ) );
			const wrong = named.length ? named : list;
			for ( const el of wrong ) {
				const part = partName( el, key );
				el.setAttribute( 'aria-invalid', 'true' );
				if ( messages.length ) {
					describe( el, id, true );
				}
				if ( placed.includes( part ) ) {
					describe( el, `${ idOf( key ) }-${ part }-error`, true );
				}
			}
			return wrong[ 0 ]?.id;
		};

		const goTo = ( id ) => {
			const el = document.getElementById( id );
			const page = el?.closest( '.lbf-page' );
			if ( page ) {
				showPage( pageNodes().filter( pageShown ).indexOf( page ) );
			}
			el?.focus();
		};

		// A label that ends a sentence takes no second mark, a question takes no colon.
		const titled = ( label, text ) => ( /\?\s*$/.test( label ) ? `${ label.trim() } ${ text }` : `${ label.replace( /[\s.:]+$/, '' ) }: ${ text }` );

		const report = ( message, errors ) => {
			const items = [];
			for ( const [ name, error ] of Object.entries( errors || {} ) ) {
				const key = inner( name );
				const id = showError( key, error );
				const link = make( 'a', { href: '#' + ( id || dom ) }, error.line ? error.message : titled( data.texts.fields[ key ]?.label || key, error.message ) );
				link.addEventListener( 'click', ( event ) => {
					event.preventDefault();
					goTo( id );
				} );
				items.push( make( 'li', {}, link ) );
			}
			const summary = make(
				'div',
				{ class: 'lbf-summary-errors', role: 'group', tabindex: '-1', 'aria-labelledby': dom + '-errors' },
				make( 'h2', { class: 'lbf-errors-title', id: dom + '-errors' }, message || ui.check )
			);
			if ( items.length ) {
				summary.append( make( 'ul', {}, ...items ) );
			}
			const box = messageBox();
			box.replaceChildren( summary );
			box.closest( '.lbf-piece' )?.removeAttribute( 'hidden' );
			summary.focus();
		};

		const validate = ( keys ) => {
			const errors = {};
			// On a form of several pages, once the last product of the group is left behind.
			const last = group().pop();
			const none = last && ( ! keys || keys.includes( last.key ) ) && noneChosen();
			markLine( false );
			for ( const field of inputs ) {
				if ( keys && ! keys.includes( field.key ) && field !== none ) {
					continue;
				}
				if ( groups.has( field.key ) ) {
					Object.assign( errors, checkRows( field, true ) );
					continue;
				}
				clearError( field.key );
				const error = check( field ) || ( field === none ? { message: data.texts.fields[ field.key ].one_of, line: true } : null );
				if ( error ) {
					errors[ field.key ] = error;
				}
			}
			return errors;
		};

		const refused = ( errors ) => {
			if ( ! Object.keys( errors ).length ) {
				return false;
			}
			report( ui.check, errors );
			emit( 'error', { errors } );
			return true;
		};

		const move = ( by ) => {
			if ( by > 0 ) {
				const page = pageNodes().filter( pageShown )[ index ];
				if ( refused( validate( [ ...page.querySelectorAll( '.lbf-field[data-lbf-field]' ) ].map( ( el ) => el.dataset.lbfField ) ) ) ) {
					return;
				}
			}
			all( '.lbf-messages .lbf-summary-errors' ).forEach( ( el ) => el.remove() );
			showPage( index + by, true );
		};

