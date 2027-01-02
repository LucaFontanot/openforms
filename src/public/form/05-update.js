		/* Conditions, live. */

		// "today" and "+30 days" are counted when the page is used: it may be an old copy.
		const later = data.fields.filter( ( field ) => field.relative );
		const templates = new Map( later.map( ( field ) => [ field, { ...data.texts.fields[ field.key ] } ] ) );
		const today = () => {
			const offset = /^([+-])(\d\d):(\d\d)$/.exec( data.zone );
			if ( offset ) {
				const minutes = ( '-' === offset[ 1 ] ? -1 : 1 ) * ( 60 * offset[ 2 ] + Number( offset[ 3 ] ) );
				return new Date( Date.now() + minutes * 60000 ).toISOString().slice( 0, 10 );
			}
			return new Intl.DateTimeFormat( 'en-CA', { timeZone: data.zone, year: 'numeric', month: '2-digit', day: '2-digit' } ).format( new Date() );
		};
		const resolve = ( rule, day ) => {
			const date = new Date( day + 'T00:00:00Z' );
			const [ , count, unit ] = /^([+-]\d+) (day|week|month|year)/.exec( rule ) || [];
			const n = Number( count );
			if ( 'month' === unit ) {
				date.setUTCMonth( date.getUTCMonth() + n );
			} else if ( 'year' === unit ) {
				date.setUTCFullYear( date.getUTCFullYear() + n );
			} else if ( unit ) {
				date.setUTCDate( date.getUTCDate() + n * ( 'week' === unit ? 7 : 1 ) );
			}
			return date.toISOString().slice( 0, 10 );
		};
		// As the server writes it: the site's date format (PHP's letters) and names.
		const written = ( day ) => {
			const [ format, months, monthsShort, weekdays, weekdaysShort ] = data.date;
			const [ y, m, d ] = day.split( '-' ).map( Number );
			const w = new Date( day + 'T00:00:00Z' ).getUTCDay();
			const two = ( n ) => String( n ).padStart( 2, '0' );
			const suffix = ( d > 10 && d < 14 ) || ! [ 'st', 'nd', 'rd' ][ ( d % 10 ) - 1 ] ? 'th' : [ 'st', 'nd', 'rd' ][ ( d % 10 ) - 1 ];
			const parts = { d: two( d ), j: d, D: weekdaysShort[ w ], l: weekdays[ w ], N: w || 7, w, S: suffix, m: two( m ), n: m, F: months[ m - 1 ], M: monthsShort[ m - 1 ], Y: y, y: two( y % 100 ) };
			return format.replace( /\\(.)|[a-z]/gi, ( letter, literal ) => literal ?? parts[ letter ] ?? letter );
		};
		const limits = () => {
			for ( const field of [ ...later, ...everyCell().filter( ( one ) => one.relative ) ] ) {
				for ( const [ limit, rule ] of Object.entries( field.relative ) ) {
					const day = resolve( rule, today() );
					// One day is left to the server: the clock of this device may be wrong. The
					// message names the day itself.
					const loose = resolve( 'min' === limit ? '-1 day' : '+1 day', day );
					field[ limit ] = loose;
					controls( field.key ).forEach( ( el ) => 'date' === el.type && el.setAttribute( limit, loose ) );
					const template = ( templates.get( field ) || data.texts.fields[ field.sub ] )[ limit ];
					if ( template ) {
						data.texts.fields[ field.key ][ limit ] = template.replace( '{date}', () => written( day ) );
					}
				}
			}
		};

		const update = () => {
			limits();
			const raw = values();
			let next = state( doc, raw );
			// A total may show a field that changes the total: as class-calculations.php goes round.
			for ( let round = 0, before = ''; data.calc && window.liberondaFormsCalc && round < 10; round++ ) {
				const counts = ( one, value ) => ( one && ( ! one.visible || one.disabled ) ? '' : one ? one.value : value );
				const seen = Object.fromEntries(
					data.fields.map( ( { key } ) => {
						const value = counts( next[ key ] );
						const { rows } = next[ key ];
						return [ key, rows && isList( value ) ? value.map( ( row, n ) => Object.fromEntries( Object.entries( row ).map( ( [ sub, one ] ) => [ sub, counts( rows[ n ]?.[ sub ], one ) ] ) ) ) : value ];
					} )
				);
				const totals = window.liberondaFormsCalc.all( data.calc, seen, today() );
				if ( before === JSON.stringify( totals ) ) {
					break;
				}
				before = JSON.stringify( totals );
				for ( const [ key, total ] of Object.entries( totals ) ) {
					// Those in the rows of a group come as a list.
					raw[ key ] = Array.isArray( total ) ? raw[ key ].map( ( row, n ) => ( { ...row, ...total[ n ] } ) ) : total;
				}
				next = state( doc, raw );
			}
			current = { state: next, values: {}, cells: {}, raw };
			const reflect = ( field, s, given ) => {
				const { key, type } = field;
				const input = !! data.texts.fields[ key ];
				if ( 'page' === type ) {
					pageNodes()
						.filter( ( node ) => node.dataset.lbfPage === key )
						.forEach( ( node ) => ( s.visible ? delete node.dataset.lbfOff : ( node.dataset.lbfOff = 1 ) ) );
				} else if ( 'section' === type ) {
					all( `[data-lbf-section="${ key }"]` ).forEach( ( node ) => ( node.hidden = ! s.visible ) );
				} else {
					const wrap = wrapper( key );
					if ( wrap && 'hidden' !== type && ! field.silent ) {
						wrap.hidden = ! s.visible;
						// A field placed alone takes its box with it, so no gap is left.
						if ( wrap.parentElement.classList.contains( 'lbf-piece' ) ) {
							wrap.parentElement.hidden = ! s.visible;
						}
					}
				}
				if ( ! input ) {
					return;
				}
				if ( s.visible && ( data.logic[ field.sub || key ] || [] ).some( ( item ) => 'set' === item.action ) ) {
					if ( ! same( s.value, given ) ) {
						typed[ key ] = given;
						write( field, s.value );
					} else if ( has( typed, key ) ) {
						write( field, typed[ key ] );
						delete typed[ key ];
					}
				}
				for ( const el of controls( key ) ) {
					// Only what this script switched off is switched on again.
					if ( s.disabled && ! el.disabled ) {
						el.disabled = true;
						el.dataset.lbfDisabled = 1;
					} else if ( ! s.disabled && el.dataset.lbfDisabled ) {
						el.disabled = false;
						delete el.dataset.lbfDisabled;
					}
					if ( ! s.options ) {
						continue;
					}
					const choices = 'SELECT' === el.tagName ? [ ...el.options ] : 'checkbox' === el.type || 'radio' === el.type ? [ el ] : [];
					for ( const choice of choices ) {
						const off = !! choice.value && ! /^__(other|none)__$/.test( choice.value ) && ! s.options.includes( choice.value );
						choice.disabled = off || s.disabled;
						( 'OPTION' === choice.tagName ? choice : choice.closest( 'label' ) || choice ).hidden = off;
						if ( off ) {
							if ( 'OPTION' === choice.tagName ) {
								choice.selected = false;
							} else {
								choice.checked = false;
							}
						}
					}
				}
				require( field, s.required );
			};
			for ( const field of data.fields ) {
				const s = next[ field.key ];
				current.values[ field.key ] = s.value;
				reflect( field, s, raw[ field.key ] );
				if ( ! s.rows ) {
					continue;
				}
				// Rules see every row; others are told of the filled ones, without what is hidden.
				const told = [];
				rowsOf( field.key ).forEach( ( row, n ) => {
					const state = s.rows[ n ] || {};
					const values = {};
					for ( const one of row.fields ) {
						next[ one.key ] = state[ one.sub ];
						reflect( one, state[ one.sub ], raw[ field.key ][ n ][ one.sub ] );
						values[ one.sub ] = current.cells[ one.key ] = state[ one.sub ].value;
					}
					if ( ! raw[ field.key ][ n ]._blank ) {
						told.push( values );
					}
				} );
				current.values[ field.key ] = s.visible ? told : '';
				next[ field.key ] = { ...s, value: current.values[ field.key ] };
			}
			if ( line() ) {
				line().hidden = ! group().length;
			}
			for ( const block of all( '[data-lbf-when]' ) ) {
				// One that was opened to show a mistake stays open.
				block.hidden = ! block.dataset.lbfForced && ! test( JSON.parse( block.dataset.lbfWhen ), current.values, numericKeys( data.fields ) );
			}
			answers();
			samePage();
			emit( 'change', { values: current.values } );
		};

		/* The live summary. */

		const shown = ( field ) => {
			if ( own( field, 'shown' ) ) {
				return own( field, 'shown' )( field, api );
			}
			const words = [];
			for ( const el of controls( field.key ) ) {
				if ( 'password' === el.type || 'hidden' === el.type || 'confirm' === partName( el, field.key ) || el.disabled ) {
					continue;
				}
				if ( 'SELECT' === el.tagName ) {
					// A telephone number written in full says its country already.
					if ( 'phone' === field.type && controls( field.key ).some( ( one ) => /^\s*(\+|00)/.test( one.value ) ) ) {
						continue;
					}
					words.push( ...[ ...el.selectedOptions ].filter( ( o ) => o.value && '__other__' !== o.value ).map( ( o ) => o.text ) );
				} else if ( 'checkbox' === el.type || 'radio' === el.type ) {
					if ( el.checked && '__other__' !== el.value ) {
						words.push( CONSENT.test( field.type ) ? el.parentElement.querySelector( '.lbf-switch-on' )?.textContent || ui.yes : ( el.closest( 'label' )?.querySelector( '.lbf-choice-label' ) || el.closest( 'label' ) )?.textContent.trim() || el.value );
					}
				} else if ( el.value.trim() ) {
					words.push( el.value.trim() );
				}
			}
			return words.join( /^(checkboxes|multiselect)$/.test( field.type ) ? ', ' : ' ' );
		};

		const answers = () => {
			for ( const box of all( '[data-lbf-summary]' ) ) {
				const rows = [];
				for ( const field of inputs ) {
					const value = current.state[ field.key ].visible && ! field.silent && ! /^(password|hidden)$/.test( field.type ) ? shown( field ) : '';
					if ( value ) {
						rows.push( make( 'dt', {}, data.texts.fields[ field.key ].label ), make( 'dd', {}, value ) );
					}
				}
				box.firstElementChild.replaceChildren( ...rows );
				box.hidden = ! rows.length;
			}
		};

