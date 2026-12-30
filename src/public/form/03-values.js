		/* Piece 3 (inside start): reading and writing the controls of a field. */

		const controls = ( key ) => {
			const name = `opf[${ key }]`;
			return [ ...form.elements ].filter( ( el ) => el.name === name || el.name.startsWith( name + '[' ) );
		};
		const wrapper = ( key ) => all( `.opf-field[data-opf-field="${ key }"]` )[ 0 ];
		// "opf[key][city]" has the part "city"; "opf[key]" and "opf[key][]" have none.
		const partName = ( el, key ) => el.name.slice( key.length + 5 ).replace( /^\[|\]$/g, '' );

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
		const read = ( { key, type } ) => {
			const list = controls( key );
			const sub = ( part ) => list.find( ( el ) => partName( el, key ) === part );
			if ( COMPOSED.test( type ) ) {
				const value = {};
				for ( const el of list ) {
					value[ partName( el, key ) ] = trim( el.value );
				}
				return value;
			}
			if ( 'phone' === type ) {
				const digits = figures( sub( 'number' )?.value || '' ).replace( /[\s().\-/]/g, '' ).replace( /^00/, '+' );
				const code = sub( 'country' )?.selectedOptions[ 0 ]?.dataset.code;
				return digits && '+' !== digits[ 0 ] && code ? '+' + code + digits.replace( /^0/, '' ) : digits;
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
			return 'number' === type || 'currency' === type ? number( value ) : value;
		};

		const write = ( field, value ) => {
			const wanted = ( Array.isArray( value ) ? value : [ value ] ).map( String );
			for ( const el of controls( field.key ) ) {
				if ( 'checkbox' === el.type || 'radio' === el.type ) {
					el.checked = wanted.includes( el.value );
				} else if ( 'SELECT' === el.tagName ) {
					[ ...el.options ].forEach( ( option ) => ( option.selected = wanted.includes( option.value ) ) );
				} else if ( value && 'object' === typeof value && ! Array.isArray( value ) ) {
					el.value = value[ partName( el, field.key ) ] || '';
				} else {
					el.value = wanted[ 0 ];
				}
			}
		};

		const values = () => {
			const out = {};
			for ( const field of data.fields ) {
				out[ field.key ] = data.texts.fields[ field.key ] ? read( field ) : '';
			}
			return out;
		};

		// Puts back on the controls what a rule requires: the page prints conditional fields without it.
		const require = ( field, on ) => {
			const wrap = wrapper( field.key );
			const mark = wrap?.querySelector( '.opf-required' );
			const label = wrap?.querySelector( 'legend.opf-label, label.opf-label, .opf-consent span' );
			if ( on && ! mark && data.mark && label ) {
				label.append( ' ', make( 'span', { class: 'opf-required', 'aria-hidden': 'true' }, '*' ) );
			} else if ( ! on && mark ) {
				mark.remove();
			}
			if ( 'address' === field.type ) {
				// address.js decides part by part; it only needs to know whether the field is required.
				const box = wrap?.querySelector( '[data-opf-address]' );
				if ( box ) {
					box.dataset.opfAddress = JSON.stringify( { ...JSON.parse( box.dataset.opfAddress ), ctx: on } );
				}
			}
			const parts = data.texts.fields[ field.key ].parts || {};
			for ( const el of controls( field.key ) ) {
				const part = partName( el, field.key );
				if ( 'hidden' === el.type || 'other' === part || ( 'checkbox' === el.type && ! CONSENT.test( field.type ) ) ) {
					continue;
				}
				if ( 'address' === field.type ) {
					if ( ! on ) {
						el.required = false;
					} else if ( 'country' === part || 'line1' === part ) {
						el.required = true;
					}
				} else {
					el.required = on && ( ! part || 'value' === part || 'confirm' === part || has( parts, part ) || 'number' === part );
				}
			}
		};

