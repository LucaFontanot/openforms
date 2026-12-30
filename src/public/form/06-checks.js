		/* Checks before sending. The server repeats them all. */

		const check = ( field ) => {
			const { key, type } = field;
			const s = current.state[ key ];
			if ( ! s.visible || s.disabled || 'hidden' === type ) {
				return null;
			}
			const says = data.texts.fields[ key ];
			const value = read( field );
			const list = controls( key );
			const fail = ( code, part ) => ( { message: part && 'required' === code && COMPOSED.test( type ) ? says.parts?.[ part ] || ui.fill : says[ code ] || says.invalid || says.required || ui.check, part } );
			const bad = list.find( ( el ) => el.validity.badInput );
			if ( bad ) {
				return fail( 'invalid', partName( bad, key ) );
			}
			const empty = isList( value )
				? Object.entries( value ).every( ( [ part, v ] ) => ! v || ( 'address' === type && 'country' === part ) )
				: '' === value || ( CONSENT.test( type ) && '1' !== value );
			if ( empty && ! s.required ) {
				return null;
			}
			if ( COMPOSED.test( type ) ) {
				// The parts the server asks for, in its order: those of the country for an address.
				let needed = 'daterange' === type ? [ 'from', 'to' ] : [];
				if ( 'name' === type ) {
					needed = s.required && says.parts ? [ 'first', 'last' ] : [];
				} else if ( 'address' === type ) {
					const box = wrapper( key )?.querySelector( '[data-opf-address]' );
					needed = value.country ? box?.dataset.opfNeeds?.split( ' ' ) || field.needs || [ 'line1' ] : [ 'country' ];
				}
				const missing = needed.filter( ( part ) => list.some( ( el ) => part === partName( el, key ) && ! el.disabled && ! trim( el.value ) ) );
				if ( missing.length ) {
					const parts = Object.fromEntries( missing.map( ( part ) => [ part, fail( 'required', part ).message ] ) );
					return { message: parts[ missing[ 0 ] ], parts };
				}
				// A name asked for as a whole: a title or a middle name alone is none.
				if ( 'name' === type && s.required && ! says.parts && ! trim( value.first || '' ) && ! trim( value.last || '' ) ) {
					return fail( 'required' );
				}
				for ( const el of list ) {
					if ( 'date' === el.type && el.value && ( ( el.min && el.value < el.min ) || ( el.max && el.value > el.max ) ) ) {
						return fail( el.min && el.value < el.min ? 'min' : 'max', partName( el, key ) );
					}
				}
				return 'daterange' === type && value.from && value.to && value.from > value.to ? fail( 'order', 'to' ) : null;
			}
			if ( empty || ( Array.isArray( value ) && ! value.length ) ) {
				return fail( 'required', 'phone' === type ? 'number' : undefined );
			}
			if ( Array.isArray( value ) ) {
				if ( field.min_choices && value.length < field.min_choices ) {
					return fail( 'min_choices' );
				}
				return field.max_choices && value.length > field.max_choices ? fail( 'max_choices' ) : null;
			}
			const main = list.find( ( el ) => 'other' !== partName( el, key ) );
			if ( field.confirm ) {
				const again = list.find( ( el ) => 'confirm' === partName( el, key ) )?.value || '';
				// Two ways of writing one domain cannot be told apart here.
				const differ = 'email' === type ? ! /xn--|[^\x00-\x7f]/i.test( again + value ) && trim( again ).toLowerCase() !== value.toLowerCase() : again !== main.value;
				if ( differ ) {
					return fail( 'confirm', 'confirm' );
				}
			}
			// Counted as the server keeps it: runs of spaces in one line are one, tags are not text.
			let kept = value;
			if ( 'richtext' === type ) {
				kept = value.replace( /<[^>]*>|&#?\w+;/g, ( m ) => ( '&' === m[ 0 ] ? '.' : '' ) );
			} else if ( 'password' !== type && 'textarea' !== type ) {
				kept = value.replace( /[\r\n\t ]+/g, ' ' );
			}
			const length = [ ...kept ].length;
			if ( field.minlength && length < field.minlength ) {
				return fail( 'minlength' );
			}
			if ( field.maxlength && 'password' !== type && length > field.maxlength ) {
				return fail( 'maxlength' );
			}
			const signs = { 9: '[0-9]', a: '\\p{L}', '*': '[\\p{L}0-9]' };
			if (
				( 'email' === type && ! EMAIL.test( value ) ) ||
				( 'url' === type && ! URL_SHAPE.test( /^https?:/i.test( value ) ? value : 'https://' + value ) ) ||
				( 'username' === type && ! /^[\p{L}\p{M}\p{N} _.\-@]{3,60}$/u.test( value ) ) ||
				( field.mask && ! new RegExp( '^' + [ ...field.mask ].map( ( c ) => signs[ c ] || c.replace( /[.*+?^${}()|[\]\\/]/g, '\\$&' ) ).join( '' ) + '$', 'u' ).test( value ) )
			) {
				return fail( 'invalid' );
			}
			if ( 'number' === type || 'currency' === type ) {
				if ( ! /^-?\d+(\.\d+)?$/.test( value ) ) {
					return fail( 'invalid' );
				}
				if ( ( value.split( '.' )[ 1 ] || '' ).replace( /0+$/, '' ).length > ( field.decimals || 0 ) ) {
					return fail( 'decimals' );
				}
				if ( field.min && Number( value ) < Number( field.min ) ) {
					return fail( 'min' );
				}
				return field.max && Number( value ) > Number( field.max ) ? fail( 'max' ) : null;
			}
			if ( 'date' === type || 'time' === type ) {
				const min = field.min || main.min;
				const max = field.max || main.max;
				return min && value < min ? fail( 'min' ) : max && value > max ? fail( 'max' ) : null;
			}
			return s.options && ! s.options.includes( value ) ? fail( 'option' ) : null;
		};

