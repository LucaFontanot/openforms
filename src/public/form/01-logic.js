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
