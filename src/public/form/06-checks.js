		/* Checks before sending. The server repeats them all. */

		// Whether a day (Y-m-d) cannot be chosen, by the rule of class-date.php.
		const dayOff = ( field, day, week = true ) =>
			( week && !! field.offDays?.includes( new Date( day + 'T00:00:00Z' ).getUTCDay() ) ) ||
			!! field.offDates?.some( ( [ from, to ] ) => {
				const d = 5 === from.length ? day.slice( 5 ) : day;
				return from <= to ? d >= from && d <= to : d >= from || d <= to;
			} );

		const lengthError = ( field, from, to, fail ) => {
			const at = new Date( from + 'T00:00:00Z' );
			const days = 1 + Math.round( ( new Date( to + 'T00:00:00Z' ) - at ) / 864e5 );
			if ( field.min_days && days < field.min_days ) {
				return fail( 'min_days', 'to' );
			}
			if ( field.max_days && days > field.max_days ) {
				return fail( 'max_days', 'to' );
			}
			for ( let n = 0; field.offDates && n < Math.min( days, 3660 ); n++ ) {
				if ( dayOff( field, at.toISOString().slice( 0, 10 ), false ) ) {
					return fail( 'blocked', 'to' );
				}
				at.setUTCDate( at.getUTCDate() + 1 );
			}
			return null;
		};

		// Counted as class-textarea.php does.
		const wordCount = ( text ) => {
			const eastern = '\\p{Script=Han}\\p{Script=Hiragana}\\p{Script=Katakana}';
			const word = `(?:(?![${ eastern }])[\\p{L}\\p{M}\\p{N}])+`;
			return ( text.match( new RegExp( `[${ eastern }]|${ word }(?:['’.,\\-]${ word })*`, 'gu' ) ) || [] ).length;
		};

		const check = ( field ) => {
			const { key, type } = field;
			if ( groups.has( key ) ) {
				// The first thing that is wrong in it.
				return Object.values( checkRows( field ) )[ 0 ] || null;
			}
			const s = current.state[ key ];
			if ( ! s.visible || s.disabled || 'hidden' === type || field.silent ) {
				return null;
			}
			const says = data.texts.fields[ key ];
			const value = read( field );
			const list = controls( key );
			const fail = ( code, part ) => ( { message: part && 'required' === code && COMPOSED.test( type ) ? says.parts?.[ part ] || ui.fill : says[ code ] || says.invalid || says.required || ui.check, part } );
			if ( own( field, 'check' ) ) {
				const found = own( field, 'check' )( field, api, s );
				return Array.isArray( found ) ? fail( ...found ) : found;
			}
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
					// With one of the two names enough, the first is asked for when both are missing.
					needed = s.required && ! ( field.any && ( trim( value.first || '' ) || trim( value.last || '' ) ) ) ? Object.keys( says.parts || {} ) : [];
				} else if ( 'address' === type ) {
					const box = wrapper( key )?.querySelector( '[data-opf-address]' );
					needed = value.country || ! has( value, 'country' ) ? box?.dataset.opfNeeds?.split( ' ' ) || field.needs || [ 'line1' ] : [ 'country' ];
				}
				const missing = needed.filter( ( part ) => list.some( ( el ) => part === partName( el, key ) && ! el.disabled && ! trim( el.value ) ) );
				if ( missing.length ) {
					const parts = Object.fromEntries( missing.map( ( part ) => [ part, fail( 'required', part ).message ] ) );
					return { message: parts[ missing[ 0 ] ], parts };
				}
				for ( const el of list ) {
					if ( 'date' === el.type && el.value && ( ( el.min && el.value < el.min ) || ( el.max && el.value > el.max ) ) ) {
						return fail( el.min && el.value < el.min ? 'min' : 'max', partName( el, key ) );
					}
				}
				if ( 'daterange' !== type || ! value.from || ! value.to ) {
					return null;
				}
				const off = [ 'from', 'to' ].find( ( part ) => dayOff( field, value[ part ] ) );
				return value.from > value.to ? fail( 'order', 'to' ) : off ? fail( 'blocked', off ) : lengthError( field, value.from, value.to, fail );
			}
			if ( empty || ( Array.isArray( value ) && ! value.length ) ) {
				return fail( 'required', 'phone' === type ? 'number' : undefined );
			}
			if ( Array.isArray( value ) ) {
				if ( value.includes( '__none__' ) ) {
					return null;
				}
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
			const words = ( field.min_words || field.max_words ) && wordCount( kept );
			if ( field.min_words && words < field.min_words ) {
				return fail( 'min_words' );
			}
			if ( field.max_words && words > field.max_words ) {
				return fail( 'max_words' );
			}
			for ( const [ code, source ] of field.patterns || [] ) {
				if ( ! new RegExp( source, 'u' ).test( 'text' === type ? figures( kept ) : value ) ) {
					return fail( code );
				}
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
				const [ day, time ] = value.split( ' ' );
				if ( field.timed && ! day.includes( '-' ) ) {
					return fail( 'time', 'date' );
				}
				if ( min && day < min ) {
					return fail( 'min' );
				}
				if ( max && day > max ) {
					return fail( 'max' );
				}
				if ( field.timed && ! time ) {
					return fail( 'time', 'time' );
				}
				return 'date' === type && dayOff( field, day ) ? fail( 'blocked' ) : null;
			}
			return s.options && ! s.options.includes( value ) ? fail( 'option' ) : null;
		};

