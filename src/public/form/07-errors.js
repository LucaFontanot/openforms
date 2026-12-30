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

		const clearError = ( key ) => {
			const id = `${ dom }-${ key }-error`;
			document.getElementById( id )?.remove();
			for ( const el of controls( key ) ) {
				el.removeAttribute( 'aria-invalid' );
				describe( el, id, false );
			}
		};

		// Returns the id of the control to go to.
		const showError = ( key, error ) => {
			clearError( key );
			const wrap = wrapper( key );
			if ( ! wrap ) {
				return null;
			}
			// Hiding content never skips a required field: with a mistake it shows itself.
			for ( let node = wrap.closest( '[data-opf-when]' ); node; node = node.parentElement.closest( '[data-opf-when]' ) ) {
				node.dataset.opfForced = 1;
				node.hidden = false;
			}
			const id = `${ dom }-${ key }-error`;
			const messages = [ ...new Set( [ error.message, ...Object.values( error.parts || {} ) ] ) ].filter( Boolean );
			( wrap.querySelector( 'fieldset' ) || wrap ).append( make( 'span', { class: 'opf-error', id }, messages.join( ' ' ) ) );
			const list = controls( key ).filter( ( el ) => 'hidden' !== el.type );
			const parts = error.part ? [ error.part ] : Object.keys( error.parts || {} );
			const named = list.filter( ( el ) => parts.includes( partName( el, key ) ) );
			const wrong = named.length ? named : list;
			for ( const el of wrong ) {
				el.setAttribute( 'aria-invalid', 'true' );
				describe( el, id, true );
			}
			return wrong[ 0 ]?.id;
		};

		const goTo = ( id ) => {
			const el = document.getElementById( id );
			const page = el?.closest( '.opf-page' );
			if ( page ) {
				showPage( pageNodes().filter( pageShown ).indexOf( page ) );
			}
			el?.focus();
		};

		// A label that ends a sentence takes no second mark, a question takes no colon.
		const titled = ( label, text ) => ( /\?\s*$/.test( label ) ? `${ label.trim() } ${ text }` : `${ label.replace( /[\s.:]+$/, '' ) }: ${ text }` );

		const report = ( message, errors ) => {
			const items = [];
			for ( const [ key, error ] of Object.entries( errors || {} ) ) {
				const id = showError( key, error );
				const link = make( 'a', { href: '#' + ( id || dom ) }, titled( data.texts.fields[ key ]?.label || key, error.message ) );
				link.addEventListener( 'click', ( event ) => {
					event.preventDefault();
					goTo( id );
				} );
				items.push( make( 'li', {}, link ) );
			}
			const summary = make(
				'div',
				{ class: 'opf-summary-errors', role: 'group', tabindex: '-1', 'aria-labelledby': dom + '-errors' },
				make( 'h2', { class: 'opf-errors-title', id: dom + '-errors' }, message || ui.check )
			);
			if ( items.length ) {
				summary.append( make( 'ul', {}, ...items ) );
			}
			const box = messageBox();
			box.replaceChildren( summary );
			box.closest( '.opf-piece' )?.removeAttribute( 'hidden' );
			summary.focus();
		};

		const validate = ( keys ) => {
			const errors = {};
			for ( const field of inputs ) {
				if ( keys && ! keys.includes( field.key ) ) {
					continue;
				}
				clearError( field.key );
				const error = check( field );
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
				if ( refused( validate( [ ...page.querySelectorAll( '.opf-field[data-opf-field]' ) ].map( ( el ) => el.dataset.opfField ) ) ) ) {
					return;
				}
			}
			all( '.opf-messages .opf-summary-errors' ).forEach( ( el ) => el.remove() );
			showPage( index + by, true );
		};

