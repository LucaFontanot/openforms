		/* Piece 3 (inside start): reading and writing the controls of a field. */

		const controls = ( key ) => {
			const name = `liberonda_forms[${ key }]`;
			// A group has none of its own.
			if ( groups.has( key ) ) {
				return [];
			}
			return [ ...form.elements ].filter( ( el ) => el.name === name || el.name.startsWith( name + '[' ) );
		};
		const wrapper = ( key ) => all( `.lbf-field[data-lbf-field="${ key }"]` )[ 0 ];
		// "liberonda_forms[key][city]" has the part "city"; "liberonda_forms[key]" and "liberonda_forms[key][]" have none.
		// What stands for a field without named controls (an order, files) has no name at all.
		const partName = ( el, key ) => ( el.name || '' ).slice( key.length + 17 ).replace( /^\[|(\]\[)?\]$/g, '' );

		const number = ( raw ) => {
			const [ point, group ] = data.number;
			const t = trim(
				figures( raw )
					.replace( /\u066b/g, point )
					.replace( /\u066c/g, group )
					.replace( /[\u200e\u200f\u061c]/g, '' )
					.replace( /[\u00a0\u202f\u2009]/g, ' ' )
			)
				.replace( /\u2212/g, '-' )
				.replace( /\u2019/g, "'" )
				.replace( /\uff0e/g, '.' )
				.replace( /\uff0c/g, ',' );
			if ( '' === t ) {
				return '';
			}
			const escape = ( c ) => ( '.' === c ? '\\.' : c );
			// Indian grouping, "12,34,567", wherever the comma groups.
			const shape = new RegExp( `^[+-]?(\\d+|\\d{1,3}(${ escape( group ) }| |')\\d{3}(\\2\\d{3})*${ ',' === group ? '|\\d{1,2}(,\\d{2})*,\\d{3}' : '' })(${ escape( point ) }\\d+)?$` );
			if ( ! shape.test( t ) ) {
				return '!' + raw;
			}
			const [ whole, fraction ] = t.replace( /^\+/, '' ).split( point );
			return whole.replace( /(?!^-)\D/g, '' ) + ( fraction ? '.' + fraction : '' );
		};

		// The value of a field as the server would read it.
		// A type with controls of its own brings what is particular to it: { read, write, check, shown }.
		const own = ( { type }, name ) => window.liberondaFormsTypes?.[ type ]?.[ name ];

		const read = ( field ) => {
			const { key, type } = field;
			if ( own( field, 'read' ) ) {
				return own( field, 'read' )( field, api );
			}
			const list = controls( key );
			const sub = ( part ) => list.find( ( el ) => partName( el, key ) === part );
			if ( COMPOSED.test( type ) ) {
				const value = {};
				for ( const el of list ) {
					value[ partName( el, key ) ] = trim( el.value );
				}
				return value;
			}
			if ( 'date' === type && sub( 'time' ) ) {
				return trim( `${ sub( 'date' ).value } ${ sub( 'time' ).value }` );
			}
			if ( 'password' === type ) {
				// Spaces are part of a password.
				return list.find( ( el ) => 'confirm' !== partName( el, key ) )?.value || '';
			}
			const other = trim( sub( 'other' )?.value || '' );
			const picked = [];
			for ( const el of list ) {
				const part = partName( el, key );
				if ( 'other' === part || 'confirm' === part ) {
					continue;
				}
				if ( 'SELECT' === el.tagName && el.multiple ) {
					picked.push( ...[ ...el.selectedOptions ].map( ( option ) => option.value ) );
				} else if ( ( 'checkbox' !== el.type && 'radio' !== el.type ) || el.checked ) {
					picked.push( el.value );
				}
			}
			if ( CONSENT.test( type ) ) {
				return picked.length ? '1' : '0';
			}
			if ( 'checkboxes' === type || 'multiselect' === type ) {
				const chosen = picked.filter( ( v ) => '__other__' !== v );
				return other ? chosen.concat( other ) : picked;
			}
			const value = trim( picked[ 0 ] || '' );
			if ( '__other__' === value || ( '' === value && other ) ) {
				return other || value;
			}
			if ( 'mask' === type ) {
				return figures( value );
			}
			return WRITTEN.test( type ) ? number( value ) : value;
		};

		const write = ( field, value ) => {
			if ( own( field, 'write' ) ) {
				own( field, 'write' )( field, api, value );
				return;
			}
			const wanted = ( Array.isArray( value ) ? value : [ value ] ).map( String );
			const composed = value && 'object' === typeof value && ! Array.isArray( value );
			const moment = 'date' === field.type && String( value ).split( ' ' );
			for ( const el of controls( field.key ) ) {
				const part = partName( el, field.key );
				if ( composed ) {
					el.value = value[ part ] || '';
				} else if ( moment && part ) {
					el.value = moment[ 'time' === part ? 1 : 0 ] || '';
				} else if ( 'checkbox' === el.type || 'radio' === el.type ) {
					el.checked = wanted.includes( el.value );
				} else if ( 'SELECT' === el.tagName ) {
					[ ...el.options ].forEach( ( option ) => ( option.selected = wanted.includes( option.value ) ) );
				} else {
					el.value = wanted[ 0 ];
				}
			}
		};

		const values = () => {
			const out = {};
			// A value put there by a rule is not what the person wrote.
			const written = ( field ) => ( has( typed, field.key ) ? typed[ field.key ] : data.texts.fields[ field.key ] ? read( field ) : '' );
			for ( const field of data.fields ) {
				out[ field.key ] = groups.has( field.key )
					? rowsOf( field.key ).map( ( row ) => {
							const values = Object.fromEntries( row.fields.map( ( one ) => [ one.sub, written( one ) ] ) );
							return isBlank( field.key, row, values ) ? { ...values, _blank: true } : values;
					  } )
					: written( field );
			}
			return out;
		};

		// Puts back on the controls what a rule requires: the page prints conditional fields without it.
		const require = ( field, on ) => {
			const wrap = wrapper( field.key );
			const mark = [ ...( wrap?.querySelectorAll( '.lbf-required:not(.lbf-part-mark)' ) || [] ) ].find( ( one ) => one.closest( '.lbf-field' ) === wrap );
			const label = wrap?.querySelector( 'legend.lbf-label, label.lbf-label, .lbf-consent span' );
			if ( on && ! mark && data.mark && label ) {
				label.append( ' ', make( 'span', { class: 'lbf-required', 'aria-hidden': 'true' }, '*' ) );
			} else if ( ! on && mark ) {
				mark.remove();
			}
			if ( groups.has( field.key ) ) {
				return;
			}
			if ( 'address' === field.type ) {
				// address.js decides part by part; it only needs to know whether the field is required.
				const box = wrap?.querySelector( '[data-lbf-address]' );
				if ( box ) {
					box.dataset.lbfAddress = JSON.stringify( { ...JSON.parse( box.dataset.lbfAddress ), ctx: on } );
				}
			}
			const parts = data.texts.fields[ field.key ].parts || {};
			// A name of which one word is enough carries its mark on the first box.
			const some = 'name' === field.type && field.any;
			wrap?.querySelectorAll( '.lbf-part-mark' ).forEach( ( one ) => {
				const part = one.closest( '[data-lbf-part]' )?.dataset.lbfPart;
				one.hidden = ! on || ( 'address' === field.type ? 'country' !== part && ! ( wrap.querySelector( '[data-lbf-needs]' )?.dataset.lbfNeeds.split( ' ' ) || field.needs || [ 'line1' ] ).includes( part ) : some ? 'first' !== part : 'name' === field.type && ! has( parts, part ) );
			} );
			for ( const el of controls( field.key ) ) {
				const part = partName( el, field.key );
				if ( 'hidden' === el.type || 'other' === part || ( 'checkbox' === el.type && ! CONSENT.test( field.type ) ) ) {
					continue;
				}
				if ( 'address' === field.type ) {
					if ( ! on ) {
						el.required = false;
					} else if ( ! wrap.querySelector( '[data-lbf-needs]' ) ) {
						el.required = 'country' === part || ( field.needs || [ 'line1' ] ).includes( part );
					}
				} else {
					el.required = on && ( ! part || 'value' === part || 'confirm' === part || ( has( parts, part ) && ! some ) || field.needs?.includes( part ) || [ 'number', 'date', 'time' ].includes( part ) );
				}
			}
		};

