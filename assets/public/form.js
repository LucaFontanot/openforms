/**
 * Liberonda Forms. Everything here is a help: without it, or if it breaks, the form posts
 * to the page and the server does the same checks.
 *
 * Events, fired on the <form> element and bubbling: liberonda_forms:ready, liberonda_forms:change { values },
 * liberonda_forms:page { page, key }, liberonda_forms:submit (cancel it to stop the sending), liberonda_forms:success { answer },
 * liberonda_forms:error { answer | errors }.
 *
 * assets/public/form.js is the files of src/public/form joined in the order of their names by
 * `node tools/build.mjs`: they are one function, so a piece uses names an earlier one declares.
 */
( function () {
	'use strict';

	/* Logic: the same rules as includes/class-logic.php, held together by tests/vectors/logic.json. */

	const isList = ( value ) => null !== value && 'object' === typeof value;
	const has = ( object, key ) => Object.prototype.hasOwnProperty.call( object, key );

	const text = ( value ) => {
		if ( true === value || false === value ) {
			return value ? '1' : '0';
		}
		return 'string' === typeof value || 'number' === typeof value ? String( value ).trim().toLowerCase() : '';
	};

	const SHAPES = [ /^\d{4}-\d{2}-\d{2}$/, /^\d{2}:\d{2}(:\d{2})?$/, /^\d{4}-\d{2}-\d{2}[t ]\d{2}:\d{2}(:\d{2})?$/ ];

	// Types whose stored answer is a plain number, padded to the decimals of the field.
	const NUMERIC = /^(number|currency|slider|rating|scale|quantity|product|calculation)$/;
	// Types that hold no answer: NO_ANSWER of class-logic.php.
	const NO_ANSWER = /^(page|section|html|heading|paragraph|alert|image|video|map|divider|spacer|button)$/;
	// A repeating group is compared by the number of its rows: { key: 'rows' }, the others true.
	const numericKeys = ( fields ) => new Map( fields.filter( ( field ) => NUMERIC.test( field.type ) || 'repeater' === field.type ).map( ( field ) => [ field.key, 'repeater' === field.type ? 'rows' : true ] ) );
	// A row nobody filled in is marked "_blank" and does not count.
	const filledRows = ( rows ) => ( Array.isArray( rows ) ? rows.filter( ( row ) => isList( row ) && ! row._blank ) : [] );

	const DECIMAL = /^-?[0-9]+(\.[0-9]+)?$/;

	// Sign, power of ten of the first digit and significant digits, read digit by digit: floats
	// lose 9007199254740993. "1e3" is a number too.
	const number = ( value ) => {
		const match = /^([+-]?)([0-9]+)(?:\.([0-9]+))?(?:e([+-]?[0-9]{1,4}))?$/.exec( value );
		if ( ! match ) {
			return null;
		}
		const [ , sign, whole, fraction = '', exponent = 0 ] = match;
		const digits = ( whole + fraction ).replace( /^0+/, '' );
		if ( ! digits ) {
			return [ 0, 0, '' ];
		}
		return [ '-' === sign ? -1 : 1, digits.length - fraction.length + Number( exponent ), digits.replace( /0+$/, '' ) ];
	};

	// The same for every writing of a number; other text stays as it is.
	const byValue = ( value ) => {
		const read = number( value );
		return read ? read.join( ':' ) : value;
	};

	// A decimal without the zeros that change nothing: the server pads it, the page does not.
	const plain = ( value ) => {
		if ( ! DECIMAL.test( value ) ) {
			return value;
		}
		const short = ( value.includes( '.' ) ? value.replace( /0+$/, '' ).replace( /\.$/, '' ) : value ).replace( /^(-?)0+(?=[0-9])/, '$1' );
		return '-0' === short ? '0' : short;
	};

	const order = ( a, b, numeric ) => {
		if ( numeric || ( DECIMAL.test( a ) && DECIMAL.test( b ) ) ) {
			const x = number( a );
			const y = number( b );
			if ( ! x || ! y ) {
				return null;
			}
			if ( x[ 0 ] !== y[ 0 ] || 0 === x[ 0 ] ) {
				return Math.sign( x[ 0 ] - y[ 0 ] );
			}
			const digits = x[ 2 ] === y[ 2 ] ? 0 : x[ 2 ] < y[ 2 ] ? -1 : 1;
			return x[ 0 ] * ( Math.sign( x[ 1 ] - y[ 1 ] ) || digits );
		}
		if ( SHAPES.some( ( shape ) => shape.test( a ) && shape.test( b ) ) ) {
			const x = a.replace( ' ', 't' );
			const y = b.replace( ' ', 't' );
			return x === y ? 0 : x < y ? -1 : 1;
		}
		return null;
	};

	const compare = ( op, actual, wanted, numeric ) => {
		const list = isList( actual );
		// A row of a table may hold several answers.
		let items = ( list ? Object.values( actual ).flatMap( ( item ) => ( isList( item ) ? Object.values( item ) : [ item ] ) ) : [ actual ] ).map( text );
		if ( numeric ) {
			items = items.map( plain );
		}
		// What equality looks at.
		const same = numeric ? byValue : ( value ) => value;
		if ( 'empty' === op || 'filled' === op ) {
			return ( 'empty' === op ) === items.every( ( item ) => '' === item );
		}
		if ( 'in' === op || 'not_in' === op ) {
			const all = ( isList( wanted ) ? Object.values( wanted ) : [ wanted ] ).map( text );
			const keys = all.map( same );
			return ( 'in' === op ) === items.some( ( item ) => keys.includes( same( item ) ) );
		}
		const one = text( isList( wanted ) ? Object.values( wanted )[ 0 ] : wanted );
		if ( 'is' === op || 'not' === op ) {
			return ( 'is' === op ) === items.map( same ).includes( same( one ) );
		}
		if ( 'contains' === op || 'not_contains' === op ) {
			return ( 'contains' === op ) === ( list ? items.includes( one ) : items[ 0 ].includes( one ) );
		}
		if ( 'starts' === op || 'ends' === op ) {
			return items.some( ( item ) => ( 'starts' === op ? item.startsWith( one ) : item.endsWith( one ) ) );
		}
		const found = list ? null : order( items[ 0 ], one, numeric );
		if ( null === found ) {
			return false;
		}
		return 'gt' === op ? found > 0 : 'gte' === op ? found >= 0 : 'lt' === op ? found < 0 : 'lte' === op && found <= 0;
	};

	const test = ( group, values = {}, numeric = new Map() ) => {
		if ( ! group || ! group.rules || ! group.rules.length ) {
			return true;
		}
		const results = group.rules.map( ( rule ) => {
			if ( rule.rules || rule.match ) {
				return test( rule, values, numeric );
			}
			const key = String( rule.field || '' );
			const exists = has( values, key );
			let actual = exists ? values[ key ] : '';
			if ( ! rule.part && 'rows' === numeric.get?.( key ) && isList( actual ) ) {
				const count = filledRows( actual ).length;
				// No rows is an empty answer, and the number 0.
				actual = ! count && /^(empty|filled)$/.test( rule.op ) ? '' : String( count );
			}
			if ( rule.part ) {
				actual = isList( actual ) && has( actual, rule.part ) ? actual[ rule.part ] : '';
			}
			return exists && compare( rule.op || 'is', actual, undefined === rule.value || null === rule.value ? '' : rule.value, ! rule.part && numeric.has( key ) );
		} );
		return 'any' === group.match ? results.includes( true ) : ! results.includes( false );
	};

	// The page and the section that hold each field.
	const parentsOf = ( fields ) => {
		let page = null;
		let section = null;
		return fields.map( ( field ) => {
			if ( 'page' === field.type ) {
				page = field.key;
				section = null;
				return [];
			}
			if ( 'section' === field.type ) {
				section = null;
			}
			const parents = [ page, section ].filter( ( key ) => null !== key );
			if ( 'section' === field.type ) {
				section = field.key;
			}
			return parents;
		} );
	};

	const same = ( a, b ) => a === b || JSON.stringify( a ) === JSON.stringify( b );

	// Settles fields against each other. outer: other values that rules see; above: the states of
	// what is around the fields and settled already.
	function settle( fields, parents, values, outer, above, numeric ) {
		const sent = ( key ) => ( has( values, key ) && null !== values[ key ] ? values[ key ] : '' );
		const out = { ...above };
		const current = { ...outer };
		for ( const { key } of fields ) {
			current[ key ] = sent( key );
			out[ key ] = { visible: true, required: false, disabled: false, value: current[ key ], options: null };
		}
		for ( let round = 0, changed = true; round < 10 && changed; round++ ) {
			changed = false;
			fields.forEach( ( field, i ) => {
				const input = ! NO_ANSWER.test( field.type );
				let visible = parents[ i ].every( ( key ) => out[ key ].visible );
				let disabled = parents[ i ].some( ( key ) => out[ key ].disabled );
				let required = !! field.required;
				let value = sent( field.key );
				// A field's own rules read what was written in it, not what they are about to make of it.
				const seen = { ...current, [ field.key ]: value };
				for ( const item of field.logic || [] ) {
					const result = test( item.when, seen, numeric );
					if ( 'show' === item.action ) {
						visible = visible && result;
					} else if ( 'hide' === item.action ) {
						visible = visible && ! result;
					} else if ( 'require' === item.action ) {
						required = required || result;
					} else if ( 'disable' === item.action ) {
						disabled = disabled || result;
					} else if ( 'set' === item.action && result ) {
						value = undefined === item.value ? '' : item.value;
					}
				}
				const list = field.options || [];
				const ruled = list.some( ( option ) => option.when && Object.keys( option.when ).length );
				const next = {
					visible,
					required: input && visible && ! disabled && required,
					disabled,
					value: visible && input ? value : '',
					options: ruled ? list.filter( ( option ) => test( option.when, seen, numeric ) ).map( ( option ) => String( option.value ) ) : null,
				};
				changed = changed || Object.keys( next ).some( ( name ) => ! same( next[ name ], out[ field.key ][ name ] ) );
				out[ field.key ] = next;
				current[ field.key ] = next.value;
			} );
		}
		return out;
	}

	function state( doc, values ) {
		const fields = doc.fields || [];
		const numeric = numericKeys( fields );
		const out = settle( fields, parentsOf( fields ), values, {}, {}, numeric );
		for ( const { key, type, fields: inside } of fields ) {
			if ( 'repeater' !== type || ! inside?.length ) {
				continue;
			}
			// The fields of a row see the answers of the form and those of their own row.
			const seen = Object.fromEntries( fields.map( ( field ) => [ field.key, out[ field.key ].value ] ) );
			const numbers = new Map( [ ...numeric, ...numericKeys( inside ) ] );
			out[ key ].rows = ( isList( values[ key ] ) ? Object.values( values[ key ] ) : [] ).map( ( row ) => {
				const { _group, ...own } = settle( inside, inside.map( () => [ '_group' ] ), row || {}, seen, { _group: out[ key ] }, numbers );
				return own;
			} );
		}
		return out;
	}
	/* Piece 2: what every form on the page starts with, the message box and the copy button. */

	window.liberondaFormsLogic = { state, test };

	/* One form on the page. */

	const started = new Set();
	// The answers of the plugin; anything else comes from something in between.
	const KNOWN = /^(ok|invalid|challenge|error)$/;

	// Where the site asks for Trusted Types, HTML and script addresses go in through a policy of
	// this name, when the site allows it; the values are the server's own.
	let policy;
	const trusted = ( kind, value ) => {
		if ( ! window.trustedTypes ) {
			return value;
		}
		policy = policy || window.trustedTypes.createPolicy( 'liberonda-forms', { createHTML: ( text ) => text, createScriptURL: ( text ) => text } );
		return policy[ kind ]( value );
	};

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};

	// These checks are never stricter than the server's. A domain in other letters is left to it.
	const EMAIL = /^[A-Za-z0-9!#$%&'*+/=?^_`{|}~.-]+@([A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+|(?=[^@]*[^\x00-\x7f])[^\s@]+)$/;
	const URL_SHAPE = /^https?:\/\/([^\s/?#@]+@)?[^\s/?#@:.]+(\.[^\s/?#@:.]+)+\.?(:\d+)?([/?#][^\s<>"]*)?$/i;
	const CONSENT = /^(privacy|terms|toggle)$/;
	// Written as a number of the language.
	const WRITTEN = /^(number|currency|quantity|product)$/;
	const COMPOSED = /^(name|address|daterange)$/;
	// As the server cleans: control characters go, and only PHP's spaces are trimmed, so that a
	// no-break space stays part of what was written.
	const trim = ( text ) => text.replace( /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/g, '' ).replace( /^[ \t\n\r]+|[ \t\n\r]+$/g, '' );
	// Digits of every script become 0-9, as on the server: they come in runs of ten.
	const figures = ( text ) =>
		text.replace( /(?![0-9])\p{Nd}/gu, ( c ) => {
			const point = c.codePointAt( 0 );
			let zero = point;
			while ( /\p{Nd}/u.test( String.fromCodePoint( zero - 1 ) ) ) {
				zero--;
			}
			return ( point - zero ) % 10;
		} );

	function start( data, dom ) {
		const form = document.getElementById( dom );
		const all = ( selector ) => [ ...document.querySelectorAll( `[data-lbf-form="${ dom }"]${ selector }` ) ];
		const ui = data.texts.ui;
		// A request may not hang for ever. It fails only when no answer arrives: an answer that
		// is not JSON, a firewall page say, is null.
		const request = ( path, options, ms ) => {
			const stop = new AbortController();
			const timer = setTimeout( () => stop.abort(), ms );
			return fetch( data.rest + path, { ...options, signal: stop.signal } )
				.then( ( response ) =>
					response.json().catch( ( error ) => {
						if ( stop.signal.aborted ) {
							throw error;
						}
						return null;
					} )
				)
				.catch( ( error ) => {
					throw Object.assign( error, { network: true, late: stop.signal.aborted } );
				} )
				.finally( () => clearTimeout( timer ) );
		};
		const post = ( path, body ) => request( path, { method: 'POST', body, headers: { Accept: 'application/json' } }, 30000 );
		const emit = ( name, detail ) => ( form || document.body ).dispatchEvent( new CustomEvent( 'liberonda_forms:' + name, { bubbles: true, cancelable: true, detail } ) );

		const messageBox = () => {
			let box = all( '.lbf-messages' )[ 0 ];
			if ( ! box ) {
				box = make( 'div', { class: 'lbf-messages', 'data-lbf-form': dom } );
				const before = all( '.lbf-actions' )[ 0 ] || form;
				before.parentNode.insertBefore( box, before );
			}
			return box;
		};

		const wireCopy = () => {
			for ( const button of all( '.lbf-messages [data-lbf-copy]' ) ) {
				button.hidden = false;
				button.onclick = () => {
					if ( button.getAttribute( 'aria-disabled' ) ) {
						return;
					}
					button.setAttribute( 'aria-disabled', 'true' );
					const body = new FormData();
					body.append( 'copy', button.dataset.lbfCopy );
					post( 'copy', body ).then(
						( answer ) => {
							// An error page of WordPress is not for the visitor: the button stays.
							if ( ! KNOWN.test( answer?.status ) ) {
								button.removeAttribute( 'aria-disabled' );
								return;
							}
							const said = make( 'span', { role: 'status', tabindex: '-1' }, answer.message || '' );
							button.replaceWith( said );
							said.focus();
						},
						() => button.removeAttribute( 'aria-disabled' )
					);
				};
			}
		};

		if ( data.done ) {
			wireCopy();
			all( '.lbf-messages .lbf-confirmation' )[ 0 ]?.focus();
			return;
		}
		if ( ! form ) {
			return;
		}

		const options = data.options || {};
		const ruled = ( field ) => ( {
			...field,
			logic: data.logic[ field.key ] || [],
			options: ( options[ field.key ] || [] ).map( ( [ value, when ] ) => ( { value, when } ) ),
			...( field.fields ? { fields: field.fields.map( ruled ) } : {} ),
		} );
		const doc = { fields: data.fields.map( ruled ) };
		const inputs = data.fields.filter( ( field ) => data.texts.fields[ field.key ] );
		const opened = Date.now();
		const signals = { keys: 0, pointer: 0, paste: 0 };
		const typed = {};
		let current = {};
		let token = null;
		// The token of a sending whose answer never came: it goes again, so it is stored once.
		let pending = null;
		// What was last posted, and whether the server said it has the message.
		let last;
		let stored = false;
		// A name for this filled form, the same on every retry, so that it is stored once even
		// without a token. Empty until it is sent; a change of the answers or a success ends it.
		let attempt = '';
		let busy = false;
		let index = 0;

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

		/* Pages. */

		const pageNodes = () => all( '.lbf-page[data-lbf-page]' );
		const pageShown = ( node ) => ! node.dataset.lbfOff;

		// The page that is open: when a rule hides one before it, its place changes and it stays.
		let open = '';
		// When a rule hides the open page itself, the nearest one before it.
		const samePage = () => {
			const nodes = pageNodes();
			const at = nodes.findIndex( ( node ) => node.dataset.lbfPage === open );
			showPage( nodes.slice( 0, at + 1 ).filter( pageShown ).length - 1 );
		};

		const showPage = ( wanted, focus ) => {
			const nodes = pageNodes();
			const list = nodes.filter( pageShown );
			const paged = nodes.length > 1 && list.length > 0;
			index = Math.max( 0, Math.min( wanted, list.length - 1 ) );
			open = list[ index ]?.dataset.lbfPage || open;
			nodes.forEach( ( node ) => ( node.hidden = ! pageShown( node ) || ( paged && node !== list[ index ] ) ) );
			const last = ! paged || index === list.length - 1;
			all( '.lbf-actions [data-lbf-back]' ).forEach( ( el ) => ( el.hidden = ! paged || 0 === index ) );
			all( '.lbf-actions [data-lbf-next]' ).forEach( ( el ) => ( el.hidden = last ) );
			all( '.lbf-actions .lbf-submit, .lbf-actions .lbf-copy-ask' ).forEach( ( el ) => ( el.hidden = ! last ) );
			// Boxes of other plugins go with the button.
			all( '.lbf-extras' ).forEach( ( el ) => ( el.hidden = ! last && ! el.closest( '.lbf-page' ) ) );
			for ( const box of all( '[data-lbf-progress]' ) ) {
				box.hidden = ! paged;
				if ( ! paged ) {
					continue;
				}
				const title = data.pages.find( ( page ) => page.key === list[ index ].dataset.lbfPage )?.title || '';
				const fill = box.querySelector( '.lbf-progress-fill' );
				if ( fill ) {
					const label = ( title ? ui.step : ui.stepOf ).replace( '%1$s', index + 1 ).replace( '%2$s', list.length ).replace( '%3$s', () => title );
					fill.style.inlineSize = ( ( index + 1 ) / list.length ) * 100 + '%';
					box.querySelector( '[data-lbf-progress-text]' ).textContent = label;
					const bar = box.querySelector( '[role="progressbar"]' );
					bar.setAttribute( 'aria-valuenow', index + 1 );
					bar.setAttribute( 'aria-valuemax', list.length );
					bar.setAttribute( 'aria-valuetext', label );
				}
				box.querySelectorAll( '.lbf-steps li' ).forEach( ( li, n ) => {
					const at = list.findIndex( ( node ) => node.dataset.lbfPage === data.pages[ n ]?.key );
					li.hidden = at < 0;
					li.classList.toggle( 'lbf-done', at >= 0 && at < index );
					if ( at === index ) {
						li.setAttribute( 'aria-current', 'step' );
					} else {
						li.removeAttribute( 'aria-current' );
					}
				} );
			}
			if ( focus && paged ) {
				list[ index ].querySelector( '.lbf-page-title' )?.focus();
				emit( 'page', { page: index + 1, key: list[ index ].dataset.lbfPage } );
			}
		};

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
					const box = wrapper( key )?.querySelector( '[data-lbf-address]' );
					needed = value.country || ! has( value, 'country' ) ? box?.dataset.lbfNeeds?.split( ' ' ) || field.needs || [ 'line1' ] : [ 'country' ];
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

		/* Sending. */

		// Without an answer in five seconds the message goes without a token. Who asks while one is
		// on its way waits for that one.
		let asking = null;
		const fetchToken = () => {
			asking = asking || request( 'token/' + data.id, { cache: 'no-store' }, 5000 )
				.then( ( answer ) => ( token = answer?.token ? { value: answer.token, at: Date.now() } : null ) )
				.catch( () => ( token = null ) )
				.finally( () => ( asking = null ) );
			return asking;
		};

		const solve = async ( salt, bits ) => {
			if ( ! window.liberondaFormsChallenge ) {
				await new Promise( ( done, fail ) => {
					const script = make( 'script' );
					script.src = trusted( 'createScriptURL', data.challenge );
					script.onload = done;
					script.onerror = () => {
						script.remove();
						fail( new TypeError( 'challenge' ) );
					};
					document.head.append( script );
				} );
			}
			return window.liberondaFormsChallenge( salt, bits );
		};

		const setBusy = ( on ) => {
			busy = on;
			form.setAttribute( 'aria-busy', on );
			for ( const button of all( '.lbf-actions .lbf-submit' ) ) {
				if ( on ) {
					// Beside an icon only the text changes.
					const text = button.querySelector( '.lbf-button-text' ) || button;
					button.dataset.label = text.textContent;
					text.textContent = ui.sending;
					button.setAttribute( 'aria-disabled', 'true' );
				} else if ( button.dataset.label ) {
					( button.querySelector( '.lbf-button-text' ) || button ).textContent = button.dataset.label;
					button.removeAttribute( 'aria-disabled' );
				}
			}
		};

		const restart = () => {
			setBusy( false );
			// What a reset of the browser does not empty.
			for ( const field of data.fields ) {
				if ( 'file' === field.type || 'signature' === field.type ) {
					window.liberondaFormsTypes?.[ field.type ]?.write?.( field, api, '' );
				}
			}
			form.reset();
			for ( const key of Object.keys( typed ) ) {
				delete typed[ key ];
			}
			attempt = '';
			pending = token = null;
			update();
			showPage( 0 );
			if ( ! data.preview ) {
				fetchToken();
			}
		};

		const finish = ( answer ) => {
			const confirmation = make( 'div', { class: 'lbf-confirmation', role: 'status', tabindex: '-1' } );
			try {
				// Written by the owner and cleaned by the server.
				confirmation.innerHTML = trusted( 'createHTML', answer.confirmation?.html || '' );
			} catch ( error ) {
				window.console?.error( error );
			}
			// The message is stored: whatever happens here, the visitor is thanked.
			if ( ! confirmation.hasChildNodes() ) {
				confirmation.textContent = ui.thanks;
			}
			if ( answer.copy ) {
				confirmation.append( make( 'p', {}, make( 'button', { type: 'button', class: 'lbf-send-copy wp-element-button wp-block-button__link', 'data-lbf-copy': answer.copy }, ui.copy ) ) );
			}
			const box = messageBox();
			box.replaceChildren( confirmation );
			box.closest( '.lbf-piece' )?.removeAttribute( 'hidden' );
			// The owner may leave the form under the message, empty and ready for another answer.
			if ( confirmation.querySelector( '[data-lbf-keep]' ) ) {
				restart();
			} else {
				for ( const node of [ ...form.children, ...all( ':not(form):not(.lbf-when)' ) ] ) {
					if ( ! node.contains( box ) && ! box.contains( node ) ) {
						node.hidden = true;
					}
				}
			}
			wireCopy();
			confirmation.focus( { preventScroll: !! confirmation.querySelector( '[data-lbf-still]' ) } );
			emit( 'thanks', { answer } );
		};

		// Modules that need a moment before the message leaves, such as a captcha.
		const befores = [];

		const send = async () => {
			for ( const before of befores ) {
				try {
					await before();
				} catch ( error ) {
					window.console?.error( error );
				}
			}
			if ( null === pending && ( ! token || Date.now() - token.at > 86400000 ) ) {
				await fetchToken();
			}
			const sent = pending ?? ( token?.value || '' );
			const body = withoutBlanks( new FormData( form ) );
			last = body;
			body.set( 'liberonda_forms_token', sent );
			// The id of this form: other plugins build the ids of their errors from it. The input of
			// the page keeps its own, which finds this copy again without the script.
			body.set( 'liberonda_forms_instance', form.id );
			attempt = attempt || Array.from( crypto.getRandomValues( new Uint8Array( 16 ) ), ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
			body.set( 'liberonda_forms_try', attempt );
			body.set( 'liberonda_forms_signals', JSON.stringify( { webdriver: !! navigator.webdriver, ...signals, ms: Date.now() - opened } ) );
			try {
				let answer = await post( 'submit/' + data.id, body );
				for ( let tries = 0; 'challenge' === answer?.status && tries < 3; tries++ ) {
					body.set( 'liberonda_forms_salt', answer.salt );
					body.set( 'liberonda_forms_proof', await solve( answer.salt, answer.bits ) );
					answer = await post( 'submit/' + data.id, body );
				}
				pending = null;
				return { answer, body };
			} catch ( error ) {
				// The server may have it already, however early the connection dropped.
				pending = sent;
				throw error;
			}
		};

		// The road without JavaScript, with the same token and name so that nothing is stored twice.
		// Never after "ok".
		const natively = ( body = last ) => {
			for ( const name of [ 'liberonda_forms_token', 'liberonda_forms_try', 'liberonda_forms_signals' ] ) {
				if ( body?.get( name ) ) {
					form.append( make( 'input', { type: 'hidden', name, value: body.get( name ) } ) );
				}
			}
			HTMLFormElement.prototype.submit.call( form );
		};

		const handle = ( { answer, body } ) => {
			if ( ! KNOWN.test( answer?.status ) ) {
				natively( body );
				return;
			}
			if ( 'ok' === answer.status ) {
				stored = true;
				attempt = '';
				// Good for one message: who comes back with the Back button sends with another.
				token = null;
				emit( 'success', { answer } );
				if ( 'redirect' === answer.confirmation?.type ) {
					window.location.assign( answer.confirmation.url );
				} else {
					finish( answer );
				}
				// Mail that waits goes now; nobody waits for it, and it outlives the page.
				if ( answer.queue ) {
					fetch( data.rest + 'queue', { method: 'POST', keepalive: true } ).catch( () => {} );
				}
				return;
			}
			setBusy( false );
			if ( answer.errors ) {
				answer.errors = fromServer( answer.errors );
			}
			report( answer.message || ui.network, answer.errors );
			emit( 'error', { answer } );
		};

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
