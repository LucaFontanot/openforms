		/*
		 * Rows of repeating groups (inside start). A field in a row has the key "people][3][name", so
		 * that the names of its controls and its wrapper are found like those of any other field;
		 * outside this script it is called "people.3.name". repeater.js makes and moves the rows.
		 */

		const groups = new Map( data.fields.filter( ( field ) => 'repeater' === field.type ).map( ( field ) => [ field.key, field ] ) );
		const cells = {};
		const dotted = ( key ) => key.replace( /\]\[/g, '.' );
		const inner = ( key ) => key.replace( /\./g, '][' );
		const idOf = ( key ) => dom + '-' + key.replace( /\]\[/g, '-' );
		const rowTitle = ( field, n ) => field.title.replace( '{n}', () => n );

		// The rows of a group as they stand in the page, each with its fields.
		const rowsOf = ( key ) => {
			const field = groups.get( key );
			return [ ...( ( field && wrapper( key )?.querySelectorAll( '[data-lbf-row]' ) ) || [] ) ].map( ( node, n ) => {
				const id = node.dataset.lbfRow;
				const title = rowTitle( field, n + 1 );
				const fields = ( field.fields || [] ).map( ( one ) => {
					const name = `${ key }][${ id }][${ one.key }`;
					const says = data.texts.fields[ one.key ];
					cells[ name ] = cells[ name ] || { ...one, key: name, sub: one.key, group: key };
					if ( says ) {
						data.texts.fields[ name ] = Object.assign( data.texts.fields[ name ] || { ...says }, { label: `${ title }, ${ says.label }` } );
					}
					return cells[ name ];
				} );
				return { node, id, title, fields };
			} );
		};
		const everyCell = () => [ ...groups.keys() ].flatMap( ( key ) => rowsOf( key ).flatMap( ( row ) => row.fields ) );
		const fieldOf = ( key ) => cells[ key ] || data.fields.find( ( field ) => field.key === key );

		// What the controls of a new row hold, to tell a row nobody touched: name and value => state.
		const fresh = new Map();
		const hold = ( el ) => ( /^(checkbox|radio)$/.test( el.type ) ? el.checked : 'SELECT' === el.tagName ? [ ...el.options ].filter( ( option ) => option.selected ).map( ( option ) => option.value ).join() : el.value );
		const spot = ( el, from ) => el.name.slice( from ) + ( /^(checkbox|radio)$/.test( el.type ) ? '=' + el.value : '' );
		const starting = ( key ) => {
			if ( ! fresh.has( key ) ) {
				const start = `liberonda_forms[${ key }][__liberonda_forms_row__]`.length;
				const source = wrapper( key )?.querySelector( 'template[data-lbf-row-template]' )?.content;
				fresh.set( key, new Map( [ ...( source?.querySelectorAll( 'input, select, textarea' ) || [] ) ].filter( ( el ) => el.name ).map( ( el ) => [ spot( el, start ), hold( el ) ] ) ) );
			}
			return fresh.get( key );
		};

		// Whether nobody filled in a row, by the rule of Repeater\Rows::is_blank().
		const isBlank = ( key, row, values ) => {
			let empty = true;
			let missing = false;
			for ( const field of row.fields ) {
				if ( ! data.texts.fields[ field.key ] || field.silent || 'hidden' === field.type ) {
					continue;
				}
				const value = values[ field.sub ];
				const nothing = isList( value )
					? Object.entries( value ).every( ( [ part, one ] ) => ! one || ( 'address' === field.type && 'country' === part ) )
					: '' === value || ( CONSENT.test( field.type ) && '1' !== value ) || ( /^(quantity|product)$/.test( field.type ) && 0 === Number( value ) );
				if ( nothing || 'calculation' === field.type ) {
					missing = missing || ( nothing && field.required );
					continue;
				}
				const start = `liberonda_forms[${ key }][${ row.id }]`.length;
				if ( ! controls( field.key ).every( ( el ) => 'country' === partName( el, field.key ) || starting( key ).get( spot( el, start ) ) === hold( el ) ) ) {
					return false;
				}
				empty = false;
			}
			return empty || missing;
		};

		// Fewest and most rows, by the rule of Repeater\Rows::bounds().
		const bounds = ( field, s ) => {
			const least = s?.required ? 1 : 0;
			if ( ! field.from ) {
				return [ Math.min( field.most, Math.max( least, field.least || 0 ) ), field.most ];
			}
			const from = current.state?.[ field.from ];
			const asked = from?.visible && ! from.disabled ? Number( from.value ) : 0;
			const wanted = Math.max( least, Math.min( field.most, Math.max( 0, Math.floor( asked || 0 ) ) ) );
			return [ wanted, wanted ];
		};

		// The errors of a group: "people.3.name", or "people" when there are too few or too many.
		const checkRows = ( field, clear ) => {
			const s = current.state[ field.key ];
			const errors = {};
			if ( clear ) {
				clearError( field.key );
			}
			if ( ! s.visible || s.disabled ) {
				return errors;
			}
			const [ least, most ] = bounds( field, s );
			const rows = rowsOf( field.key );
			const values = current.raw[ field.key ] || [];
			const count = filledRows( values ).length;
			let spare = least - count;
			let lacks = false;
			rows.forEach( ( row, n ) => {
				const blank = !! values[ n ]?._blank;
				row.fields.forEach( ( one ) => clear && clearError( one.key ) );
				// An empty row that is not needed is not sent.
				if ( blank && spare-- <= 0 ) {
					return;
				}
				for ( const one of row.fields ) {
					const error = data.texts.fields[ one.key ] && check( one );
					if ( error ) {
						errors[ dotted( one.key ) ] = error;
						lacks = lacks || blank;
					}
				}
			} );
			const says = data.texts.fields[ field.key ];
			const few = count < least && ( count || least > 1 ? ( says.min_rows || says.required ).replace( '{n}', least ) : says.required );
			const wrong = few || ( count > most && says.max_rows.replace( '{n}', most ) );
			return wrong && ! lacks ? { [ field.key ]: { message: wrong }, ...errors } : errors;
		};

		// What is sent: the filled rows, numbered from 0. The answer of the server names them so.
		let posted = {};
		const withoutBlanks = ( body ) => {
			posted = {};
			for ( const key of groups.keys() ) {
				const values = current.raw[ key ] || [];
				const rows = rowsOf( key ).filter( ( row, n ) => ! values[ n ]?._blank );
				const all = [ ...body.entries() ].filter( ( [ name ] ) => name.startsWith( `liberonda_forms[${ key }][` ) );
				all.forEach( ( [ name ] ) => body.delete( name ) );
				posted[ key ] = rows.map( ( row ) => row.id );
				rows.forEach( ( row, n ) => {
					const start = `liberonda_forms[${ key }][${ row.id }]`;
					all.filter( ( [ name ] ) => name.startsWith( start ) ).forEach( ( [ name, value ] ) => body.append( `liberonda_forms[${ key }][${ n }]${ name.slice( start.length ) }`, value ) );
				} );
			}
			return body;
		};
		const fromServer = ( errors ) =>
			Object.fromEntries(
				Object.entries( errors || {} ).map( ( [ name, error ] ) => {
					const [ key, n, sub ] = name.split( '.' );
					return [ sub && posted[ key ]?.[ n ] ? `${ key }.${ posted[ key ][ n ] }.${ sub }` : name, error ];
				} )
			);

