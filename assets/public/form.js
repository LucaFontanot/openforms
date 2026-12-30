/**
 * OpenForms. Everything here is a help: without it, or if it breaks, the form posts
 * to the page and the server does the same checks.
 *
 * Events, fired on the <form> element and bubbling: opf:ready, opf:change { values },
 * opf:page { page, key }, opf:submit (cancel it to stop the sending), opf:success { answer },
 * opf:error { answer | errors }.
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
	const numericKeys = ( fields ) => new Set( fields.filter( ( field ) => 'number' === field.type || 'currency' === field.type ).map( ( field ) => field.key ) );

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
		let items = ( list ? Object.values( actual ) : [ actual ] ).map( text );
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

	const test = ( group, values = {}, numeric = new Set() ) => {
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

	function state( doc, values ) {
		const fields = doc.fields || [];
		const parents = parentsOf( fields );
		const numeric = numericKeys( fields );
		const sent = ( key ) => ( has( values, key ) && null !== values[ key ] ? values[ key ] : '' );
		const out = {};
		const current = {};
		for ( const { key } of fields ) {
			current[ key ] = sent( key );
			out[ key ] = { visible: true, required: false, disabled: false, value: current[ key ], options: null };
		}
		for ( let round = 0, changed = true; round < 10 && changed; round++ ) {
			changed = false;
			fields.forEach( ( field, i ) => {
				const input = ! [ 'page', 'section', 'html' ].includes( field.type );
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

	/* Piece 2: what every form on the page starts with, the message box and the copy button. */

	window.opfLogic = { state, test };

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
		policy = policy || window.trustedTypes.createPolicy( 'openforms', { createHTML: ( text ) => text, createScriptURL: ( text ) => text } );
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
	const CONSENT = /^(privacy|terms)$/;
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
		const all = ( selector ) => [ ...document.querySelectorAll( `[data-opf-form="${ dom }"]${ selector }` ) ];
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
		const emit = ( name, detail ) => ( form || document.body ).dispatchEvent( new CustomEvent( 'opf:' + name, { bubbles: true, cancelable: true, detail } ) );

		const messageBox = () => {
			let box = all( '.opf-messages' )[ 0 ];
			if ( ! box ) {
				box = make( 'div', { class: 'opf-messages', 'data-opf-form': dom } );
				const before = all( '.opf-actions' )[ 0 ] || form;
				before.parentNode.insertBefore( box, before );
			}
			return box;
		};

		const wireCopy = () => {
			for ( const button of all( '.opf-messages [data-opf-copy]' ) ) {
				button.hidden = false;
				button.onclick = () => {
					if ( button.getAttribute( 'aria-disabled' ) ) {
						return;
					}
					button.setAttribute( 'aria-disabled', 'true' );
					const body = new FormData();
					body.append( 'copy', button.dataset.opfCopy );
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
			all( '.opf-messages .opf-confirmation' )[ 0 ]?.focus();
			return;
		}
		if ( ! form ) {
			return;
		}

		const options = data.options || {};
		const doc = {
			fields: data.fields.map( ( field ) => ( {
				...field,
				logic: data.logic[ field.key ] || [],
				options: ( options[ field.key ] || [] ).map( ( [ value, when ] ) => ( { value, when } ) ),
			} ) ),
		};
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

		/* Pages. */

		const pageNodes = () => all( '.opf-page[data-opf-page]' );
		const pageShown = ( node ) => ! node.dataset.opfOff;

		const showPage = ( wanted, focus ) => {
			const nodes = pageNodes();
			const list = nodes.filter( pageShown );
			const paged = nodes.length > 1 && list.length > 0;
			index = Math.max( 0, Math.min( wanted, list.length - 1 ) );
			nodes.forEach( ( node ) => ( node.hidden = ! pageShown( node ) || ( paged && node !== list[ index ] ) ) );
			const last = ! paged || index === list.length - 1;
			all( '.opf-actions [data-opf-back]' ).forEach( ( el ) => ( el.hidden = ! paged || 0 === index ) );
			all( '.opf-actions [data-opf-next]' ).forEach( ( el ) => ( el.hidden = last ) );
			all( '.opf-actions .opf-submit, .opf-actions .opf-copy-ask' ).forEach( ( el ) => ( el.hidden = ! last ) );
			// Boxes of other plugins go with the button.
			all( '.opf-extras' ).forEach( ( el ) => ( el.hidden = ! last && ! el.closest( '.opf-page' ) ) );
			for ( const box of all( '[data-opf-progress]' ) ) {
				box.hidden = ! paged;
				if ( ! paged ) {
					continue;
				}
				const title = data.pages.find( ( page ) => page.key === list[ index ].dataset.opfPage )?.title || '';
				const fill = box.querySelector( '.opf-progress-fill' );
				if ( fill ) {
					const label = ( title ? ui.step : ui.stepOf ).replace( '%1$s', index + 1 ).replace( '%2$s', list.length ).replace( '%3$s', () => title );
					fill.style.inlineSize = ( ( index + 1 ) / list.length ) * 100 + '%';
					box.querySelector( '[data-opf-progress-text]' ).textContent = label;
					const bar = box.querySelector( '[role="progressbar"]' );
					bar.setAttribute( 'aria-valuenow', index + 1 );
					bar.setAttribute( 'aria-valuemax', list.length );
					bar.setAttribute( 'aria-valuetext', label );
				}
				box.querySelectorAll( '.opf-steps li' ).forEach( ( li, n ) => {
					const at = list.findIndex( ( node ) => node.dataset.opfPage === data.pages[ n ]?.key );
					li.hidden = at < 0;
					li.classList.toggle( 'opf-done', at >= 0 && at < index );
					if ( at === index ) {
						li.setAttribute( 'aria-current', 'step' );
					} else {
						li.removeAttribute( 'aria-current' );
					}
				} );
			}
			if ( focus && paged ) {
				list[ index ].querySelector( '.opf-page-title' )?.focus();
				emit( 'page', { page: index + 1, key: list[ index ].dataset.opfPage } );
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
			for ( const field of later ) {
				for ( const [ limit, rule ] of Object.entries( field.relative ) ) {
					const day = resolve( rule, today() );
					// One day is left to the server: the clock of this device may be wrong. The
					// message names the day itself.
					const loose = resolve( 'min' === limit ? '-1 day' : '+1 day', day );
					field[ limit ] = loose;
					controls( field.key ).forEach( ( el ) => 'date' === el.type && el.setAttribute( limit, loose ) );
					const template = templates.get( field )[ limit ];
					if ( template ) {
						data.texts.fields[ field.key ][ limit ] = template.replace( '{date}', () => written( day ) );
					}
				}
			}
		};

		const update = () => {
			limits();
			// A value put there by a rule is not what the person wrote.
			const raw = { ...values(), ...typed };
			const next = state( doc, raw );
			current = { state: next, values: {} };
			for ( const field of data.fields ) {
				const { key, type } = field;
				const s = next[ key ];
				const input = !! data.texts.fields[ key ];
				current.values[ key ] = s.value;
				if ( 'page' === type ) {
					pageNodes()
						.filter( ( node ) => node.dataset.opfPage === key )
						.forEach( ( node ) => ( s.visible ? delete node.dataset.opfOff : ( node.dataset.opfOff = 1 ) ) );
				} else if ( 'section' === type ) {
					all( `[data-opf-section="${ key }"]` ).forEach( ( node ) => ( node.hidden = ! s.visible ) );
				} else {
					const wrap = wrapper( key );
					if ( wrap && 'hidden' !== type ) {
						wrap.hidden = ! s.visible;
						// A field placed alone takes its box with it, so no gap is left.
						if ( wrap.parentElement.classList.contains( 'opf-piece' ) ) {
							wrap.parentElement.hidden = ! s.visible;
						}
					}
				}
				if ( ! input ) {
					continue;
				}
				if ( s.visible && ( data.logic[ key ] || [] ).some( ( item ) => 'set' === item.action ) ) {
					if ( ! same( s.value, raw[ key ] ) ) {
						typed[ key ] = raw[ key ];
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
						el.dataset.opfDisabled = 1;
					} else if ( ! s.disabled && el.dataset.opfDisabled ) {
						el.disabled = false;
						delete el.dataset.opfDisabled;
					}
					if ( ! s.options ) {
						continue;
					}
					const choices = 'SELECT' === el.tagName ? [ ...el.options ] : 'checkbox' === el.type || 'radio' === el.type ? [ el ] : [];
					for ( const choice of choices ) {
						const off = !! choice.value && '__other__' !== choice.value && ! s.options.includes( choice.value );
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
			}
			for ( const block of all( '[data-opf-when]' ) ) {
				// One that was opened to show a mistake stays open.
				block.hidden = ! block.dataset.opfForced && ! test( JSON.parse( block.dataset.opfWhen ), current.values, numericKeys( data.fields ) );
			}
			answers();
			showPage( index );
			emit( 'change', { values: current.values } );
		};

		/* The live summary. */

		const shown = ( field ) => {
			const words = [];
			for ( const el of controls( field.key ) ) {
				if ( 'password' === el.type || 'hidden' === el.type || 'confirm' === partName( el, field.key ) || el.disabled ) {
					continue;
				}
				if ( 'SELECT' === el.tagName ) {
					words.push( ...[ ...el.selectedOptions ].filter( ( o ) => o.value && '__other__' !== o.value ).map( ( o ) => o.text ) );
				} else if ( 'checkbox' === el.type || 'radio' === el.type ) {
					if ( el.checked && '__other__' !== el.value ) {
						words.push( CONSENT.test( field.type ) ? ui.yes : el.closest( 'label' )?.textContent.trim() || el.value );
					}
				} else if ( el.value.trim() ) {
					words.push( el.value.trim() );
				}
			}
			return words.join( /^(checkboxes|multiselect)$/.test( field.type ) ? ', ' : ' ' );
		};

		const answers = () => {
			for ( const box of all( '[data-opf-summary]' ) ) {
				const rows = [];
				for ( const field of inputs ) {
					const value = current.state[ field.key ].visible && ! /^(password|hidden)$/.test( field.type ) ? shown( field ) : '';
					if ( value ) {
						rows.push( make( 'dt', {}, data.texts.fields[ field.key ].label ), make( 'dd', {}, value ) );
					}
				}
				box.firstElementChild.replaceChildren( ...rows );
				box.hidden = ! rows.length;
			}
		};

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

		/* Sending. */

		// Without an answer in five seconds the message goes without a token.
		const fetchToken = () =>
			request( 'token/' + data.id, { cache: 'no-store' }, 5000 )
				.then( ( answer ) => ( token = answer?.token ? { value: answer.token, at: Date.now() } : null ) )
				.catch( () => ( token = null ) );

		const solve = async ( salt, bits ) => {
			if ( ! window.opfChallenge ) {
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
			return window.opfChallenge( salt, bits );
		};

		const setBusy = ( on ) => {
			busy = on;
			form.setAttribute( 'aria-busy', on );
			for ( const button of all( '.opf-actions .opf-submit' ) ) {
				if ( on ) {
					button.dataset.label = button.textContent;
					button.textContent = ui.sending;
					button.setAttribute( 'aria-disabled', 'true' );
				} else if ( button.dataset.label ) {
					button.textContent = button.dataset.label;
					button.removeAttribute( 'aria-disabled' );
				}
			}
		};

		const finish = ( answer ) => {
			const confirmation = make( 'div', { class: 'opf-confirmation', role: 'status', tabindex: '-1' } );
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
				confirmation.append( make( 'p', {}, make( 'button', { type: 'button', class: 'opf-send-copy wp-element-button wp-block-button__link', 'data-opf-copy': answer.copy }, ui.copy ) ) );
			}
			const box = messageBox();
			box.replaceChildren( confirmation );
			box.closest( '.opf-piece' )?.removeAttribute( 'hidden' );
			for ( const node of [ ...form.children, ...all( ':not(form):not(.opf-when)' ) ] ) {
				if ( ! node.contains( box ) && ! box.contains( node ) ) {
					node.hidden = true;
				}
			}
			wireCopy();
			confirmation.focus();
		};

		const send = async () => {
			if ( null === pending && ( ! token || Date.now() - token.at > 86400000 ) ) {
				await fetchToken();
			}
			const sent = pending ?? ( token?.value || '' );
			const body = new FormData( form );
			last = body;
			body.set( 'opf_token', sent );
			// The id of this form: other plugins build the ids of their errors from it. The input of
			// the page keeps its own, which finds this copy again without the script.
			body.set( 'opf_instance', form.id );
			attempt = attempt || Array.from( crypto.getRandomValues( new Uint8Array( 16 ) ), ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
			body.set( 'opf_try', attempt );
			body.set( 'opf_signals', JSON.stringify( { webdriver: !! navigator.webdriver, ...signals, ms: Date.now() - opened } ) );
			try {
				let answer = await post( 'submit/' + data.id, body );
				for ( let tries = 0; 'challenge' === answer?.status && tries < 3; tries++ ) {
					body.set( 'opf_salt', answer.salt );
					body.set( 'opf_proof', await solve( answer.salt, answer.bits ) );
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
			for ( const name of [ 'opf_token', 'opf_try', 'opf_signals' ] ) {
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
					all( '.opf-messages .opf-confirmation' )[ 0 ].append( make( 'p', { class: 'opf-preview-note' }, ui.preview ) );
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
			// Other answers are another message, also those in the boxes of other plugins: what a
			// failed sending used is not used for them, or the server would think it a replay.
			attempt = '';
			if ( null !== pending ) {
				pending = token = null;
			}
			const key = /^opf\[([a-z0-9_]+)\]/.exec( el.name )?.[ 1 ];
			if ( key ) {
				delete typed[ key ];
			}
			update();
			// An error goes away as soon as it is put right, and no new one appears while typing,
			// except too many characters: nothing cuts the text, so it is said at once.
			const field = key && data.fields.find( ( item ) => item.key === key );
			const over = field?.maxlength && 'password' !== field.type && [ ...String( read( field ) ) ].length > field.maxlength;
			if ( field && ( over || document.getElementById( `${ dom }-${ key }-error` ) ) ) {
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
			const button = event.target.closest?.( '[data-opf-back], [data-opf-next]' );
			if ( button && button.closest( `[data-opf-form="${ dom }"]` ) ) {
				move( button.hasAttribute( 'data-opf-next' ) ? 1 : -1 );
			}
		} );
		// Coming back, the browser fills the fields again: show what those answers ask for.
		window.addEventListener( 'pageshow', ( event ) => {
			if ( event.persisted ) {
				setBusy( false );
			}
			update();
		} );

		const api = {
			config: data,
			get: ( key ) => current.values?.[ key ],
			set: ( key, value ) => {
				const field = inputs.find( ( item ) => item.key === key );
				if ( field ) {
					delete typed[ key ];
					write( field, value );
					update();
				}
			},
			field: wrapper,
			on: ( name, fn ) => form.addEventListener( 'opf:' + name.replace( /^opf:/, '' ), fn ),
			request: ( path ) => fetch( data.rest + path ).then( ( response ) => response.json() ),
		};

		form.classList.add( 'opf-js' );
		update();
		for ( const module of Object.values( window.opfModules || {} ) ) {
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
		const page = invalid?.closest( '.opf-page' );
		if ( page ) {
			showPage( pageNodes().filter( pageShown ).indexOf( page ) );
		}
		all( '.opf-messages .opf-summary-errors' )[ 0 ]?.focus();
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
		const form = make( 'form', { id: dom, class: 'opf-form', method: 'post', action: `#${ dom }-opf-messages`, 'data-opf-form': dom } );
		if ( wrap.classList.contains( 'opf-piece' ) ) {
			// Parts: an element of its own, outside whatever surrounds them.
			document.body.append( form );
			return;
		}
		form.append( ...[ ...wrap.childNodes ].filter( ( node ) => node !== script ) );
		wrap.prepend( form );
	};

	const boot = () => {
		for ( const script of document.querySelectorAll( 'script[data-opf-data]' ) ) {
			const dom = script.dataset.opfData;
			if ( started.has( dom ) ) {
				continue;
			}
			started.add( dom );
			try {
				adopt( script, dom );
				start( JSON.parse( script.textContent ), dom );
			} catch ( error ) {
				// Nothing may stay hidden in a form the script could not take over.
				document.querySelectorAll( `[data-opf-form="${ dom }"]` ).forEach( ( root ) => {
					root.querySelectorAll( '.opf-page, .opf-field:not(.opf-t-hidden), .opf-section, .opf-submit' ).forEach( ( el ) => ( el.hidden = false ) );
				} );
				window.console?.error( error );
			}
		}
	};

	// Deferred scripts that add modules run before DOMContentLoaded. A script added after it
	// finds only "load" still to come; each form starts once.
	if ( 'complete' === document.readyState ) {
		boot();
	} else {
		document.addEventListener( 'DOMContentLoaded', boot );
		window.addEventListener( 'load', boot );
	}
}() );
