/**
 * Liberonda Forms address: when the country changes, parts follow its rules.
 * Without this script the server applies the same rules.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).address = function ( form, api ) {
	const loaded = new Map();

	const load = ( code, lang ) => {
		const path = `country/${ code }?lang=${ encodeURIComponent( lang ) }`;
		if ( ! loaded.has( path ) ) {
			loaded.set(
				path,
				Promise.resolve( api.request( path ) ).then( ( answer ) =>
					answer && answer.json ? answer.json() : answer
				)
			);
			loaded.get( path ).catch( () => loaded.delete( path ) );
		}
		return loaded.get( path );
	};

	// A list where the country has states, a text input elsewhere; what was typed stays.
	// Where the list may be out of date, its last choice turns it into a text input.
	const offer = ( select ) => {
		if ( ! select.querySelector( 'option[value="__type__"]' ) ) {
			select.add( new Option( select.dataset.lbfUnlisted, '__type__' ) );
		}
	};

	const swap = ( old, control ) => {
		for ( const { name, value } of old.attributes ) {
			if ( ! [ 'type', 'value', 'maxlength', 'data-lbf-unlisted' ].includes( name ) ) {
				control.setAttribute( name, value );
			}
		}
		old.replaceWith( control );
	};

	const textInput = ( old, value ) => {
		const input = document.createElement( 'input' );
		swap( old, input );
		input.type = 'text';
		input.value = value;
		return input;
	};

	const stateControl = ( part, { states, strict, unlisted } ) => {
		const old = part.querySelector( 'input, select' );
		const list = 'SELECT' === old.tagName;
		const chosen = list && old.value && '__type__' !== old.value ? old.options[ old.selectedIndex ].text : old.value;
		const typed = chosen || old.dataset.typed || '';

		if ( ! states.length ) {
			textInput( old, typed ).dataset.typed = typed;
			return;
		}
		const select = document.createElement( 'select' );
		const wanted = typed.trim().toLowerCase();
		let found = false;
		swap( old, select );
		select.dataset.typed = typed;
		select.add( new Option( '—', '' ) );
		for ( const [ code, name ] of states ) {
			const match = !! wanted && [ code.toLowerCase(), name.toLowerCase() ].includes( wanted );
			found = found || match;
			select.add( new Option( name, code, match, match ) );
		}
		if ( ! strict ) {
			if ( wanted && ! found ) {
				select.add( new Option( typed, typed, true, true ) );
			}
			select.dataset.lbfUnlisted = unlisted;
			offer( select );
		}
	};

	const apply = ( box, config, data ) => {
		let after = box.querySelector( '[data-lbf-part="country"]' );
		// For the check before sending.
		const ask = config.ask || {};
		const needs = data.format.filter( ( name ) => 'required' === ask[ name ] || ( ! ask[ name ] && data.required.includes( name ) ) );
		box.dataset.lbfNeeds = needs.join( ' ' );

		for ( const part of box.querySelectorAll( '[data-lbf-part]' ) ) {
			const name = part.dataset.lbfPart;
			if ( 'country' === name ) {
				continue;
			}
			const used = data.format.includes( name );
			if ( 'state' === name && used ) {
				stateControl( part, data );
			}
			const control = part.querySelector( 'input, select' );
			part.hidden = ! used;
			// Disabled parts are not sent, and keep their value for later.
			control.disabled = ! used;
			control.required = used && config.ctx && needs.includes( name );
			const label = part.querySelector( 'label' );
			// The mark of a required box stands inside its label.
			const mark = label.querySelector( '.lbf-part-mark' );
			if ( mark ) {
				mark.hidden = ! control.required;
			}
			// Boxes the owner named keep their name.
			if ( data.labels[ name ] && ! config.named?.includes( name ) ) {
				label.replaceChildren( data.labels[ name ], ...( mark ? [ mark ] : [] ) );
				if ( box.classList.contains( 'lbf-sub-placeholder' ) && ! config.hints?.includes( name ) ) {
					if ( 'SELECT' === control.tagName ) {
						control.options[ 0 ].text = data.labels[ name ];
					} else {
						control.placeholder = data.labels[ name ];
					}
				}
			}
		}

		// The country stays where it is, so it does not lose the focus.
		for ( const name of data.format ) {
			const part = box.querySelector( `[data-lbf-part="${ name }"]` );
			if ( part && after && 'country' !== name ) {
				after.after( part );
				after = part;
			}
		}
	};

	const update = ( box ) => {
		const config = JSON.parse( box.dataset.lbfAddress );
		const code = box.querySelector( '[data-lbf-part="country"] select' )?.value;
		if ( code ) {
			load( code, config.lang ).then(
				( data ) => {
					// The choice may have changed while loading.
					if ( data?.format && code === box.querySelector( '[data-lbf-part="country"] select' ).value ) {
						apply( box, config, data );
					}
				},
				() => {}
			);
		}
	};

	const boxes = () =>
		api.all( '[data-lbf-address]' ).filter(
			( box ) => box.querySelector( 'select, input:not([type="hidden"])' )?.form === form
		);

	// Copies the country of the field the address depends on.
	const follow = ( box ) => {
		const { from } = JSON.parse( box.dataset.lbfAddress );
		const part = box.querySelector( '[data-lbf-part="country"]' );
		if ( ! from || ! part ) {
			return;
		}
		const source = form.elements[ `liberonda_forms[${ from }][country]` ] || form.elements[ `liberonda_forms[${ from }]` ];
		const select = part.querySelector( 'select' );
		const value = source?.value || '';
		part.hidden = !! value && [ ...select.options ].some( ( option ) => option.value === value );
		if ( part.hidden && select.value !== value ) {
			select.value = value;
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	};

	// Controls may sit anywhere on the page, so the document is watched.
	document.addEventListener( 'change', ( event ) => {
		if ( event.target.form !== form ) {
			return;
		}
		// In a repeating group this runs once for each row: each looks after its own boxes, and may
		// follow a country outside it.
		if ( ! api.holds( event.target ) ) {
			boxes().forEach( follow );
			return;
		}
		const box = event.target.closest( '[data-lbf-address]' );
		if ( box && event.target.closest( '[data-lbf-part="country"]' ) ) {
			update( box );
		}
		if ( '__type__' === event.target.value && event.target.dataset.lbfUnlisted !== undefined ) {
			textInput( event.target, '' ).focus();
		}
		boxes().forEach( follow );
	} );

	for ( const select of api.all( 'select[data-lbf-unlisted]' ) ) {
		if ( select.form === form ) {
			offer( select );
		}
	}

	for ( const box of boxes() ) {
		follow( box );
		update( box );
	}
};
