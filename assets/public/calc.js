/**
 * Liberonda Forms calculations: totals that change while the visitor fills in the form. The server
 * works them out again and keeps its own number. The rules are those of includes/class-formula.php,
 * held together by tests/vectors/calc.json. Formulas arrive as trees, already read.
 */
( function () {
	'use strict';

	const LARGEST = 1e15;
	const DECIMAL = /^-?[0-9]+(\.[0-9]+)?$/;
	const MOMENT = /^(\d{4}-\d\d-\d\d|\d\d:\d\d)$/;

	const number = ( n ) => ( Number.isFinite( n ) && Math.abs( n ) <= LARGEST ? { n, s: null, v: [ n ], t: false } : null );
	const answer = ( s, v ) => ( { n: v.reduce( ( a, b ) => a + b, 0 ), s, v, t: false } );
	// Fifteen digits: 0.1 + 0.2 is 0.3 again.
	const clean = ( n ) => Number( n.toExponential( 14 ) ) + 0;

	// A number written plainly, the half rounded away from zero as people do.
	const decimal = ( n, decimals, short ) => {
		const [ , minus, first, rest, exponent ] = /^(-?)(\d)\.(\d{14})e([+-]\d+)$/.exec( n.toExponential( 14 ) );
		let digits = first + rest;
		let point = 1 + Number( exponent );
		if ( point <= 0 ) {
			digits = '0'.repeat( 1 - point ) + digits;
			point = 1;
		}
		digits = digits.padEnd( point + decimals + 1, '0' );
		let up = digits[ point + decimals ] >= '5';
		const list = digits.slice( 0, point + decimals ).split( '' );
		for ( let i = list.length - 1; up && i >= 0; i-- ) {
			up = '9' === list[ i ];
			list[ i ] = up ? '0' : String( Number( list[ i ] ) + 1 );
		}
		if ( up ) {
			list.unshift( '1' );
			point++;
		}
		const whole = list.slice( 0, point ).join( '' ).replace( /^0+(?=\d)/, '' );
		let fraction = list.slice( point ).join( '' );
		if ( short ) {
			fraction = fraction.replace( /0+$/, '' );
		}
		const text = fraction ? whole + '.' + fraction : whole;
		return minus && /[1-9]/.test( text ) ? '-' + text : text;
	};

	const truth = ( a ) => ( null === a.s ? 0 !== clean( a.n ) : a.s.some( ( text ) => '' !== text && '0' !== text ) );
	const lower = ( text ) => text.trim().toLowerCase();
	const same = ( text ) => ( DECIMAL.test( text ) ? '#' + decimal( Number( text ), 10 ) : text );
	const ordered = ( sign, order ) => ( '<' === sign ? order < 0 : '<=' === sign ? order <= 0 : '>' === sign ? order > 0 : order >= 0 );

	const compare = ( sign, a, b ) => {
		if ( a.s && b.s ) {
			const one = a.s.length ? a.s.map( lower ) : [ '' ];
			const two = b.s.length ? b.s.map( lower ) : [ '' ];
			if ( '=' === sign || '!=' === sign ) {
				const all = two.map( same );
				return ( '=' === sign ) === one.map( same ).some( ( text ) => all.includes( text ) );
			}
			if ( 1 === one.length && 1 === two.length && MOMENT.test( one[ 0 ] ) && MOMENT.test( two[ 0 ] ) ) {
				return ordered( sign, one[ 0 ] === two[ 0 ] ? 0 : one[ 0 ] < two[ 0 ] ? -1 : 1 );
			}
		}
		const x = clean( a.n );
		const y = clean( b.n );
		return '=' === sign || '!=' === sign ? ( '=' === sign ) === ( x === y ) : ordered( sign, x - y );
	};

	// Year, month, day and days since 1970, or null.
	const day = ( text ) => {
		const m = /^(\d{4})-(\d\d)-(\d\d)(?:[ T].*)?$/.exec( text );
		if ( ! m ) {
			return null;
		}
		const [ y, mo, d ] = m.slice( 1 ).map( Number );
		const date = new Date( 0 );
		date.setUTCFullYear( y, mo - 1, d );
		return y > 0 && date.getUTCMonth() === mo - 1 && date.getUTCDate() === d ? [ y, mo, d, Math.floor( date.getTime() / 86400000 ) ] : null;
	};

	const value = ( tree, look, today ) => {
		const [ kind ] = tree;
		if ( 'num' === kind ) {
			return number( tree[ 1 ] );
		}
		if ( 'text' === kind ) {
			const text = tree[ 1 ].trim();
			const n = DECIMAL.test( text ) ? Number( text ) : 0;
			return { n, s: [ text ], v: [ n ], t: true };
		}
		if ( 'ref' === kind ) {
			return look( tree[ 1 ], tree[ 2 ] );
		}
		if ( 'call' === kind ) {
			return call( tree[ 1 ], tree[ 2 ], look, today );
		}
		const a = value( tree[ 1 ], look, today );
		if ( ! a ) {
			return null;
		}
		if ( 'neg' === kind ) {
			return number( 0 - a.n );
		}
		if ( 'not' === kind ) {
			return number( truth( a ) ? 0 : 1 );
		}
		if ( ( 'and' === kind && ! truth( a ) ) || ( 'or' === kind && truth( a ) ) ) {
			return number( 'or' === kind ? 1 : 0 );
		}
		const b = value( tree[ 2 ], look, today );
		if ( ! b ) {
			return null;
		}
		if ( 'and' === kind || 'or' === kind ) {
			return number( truth( b ) ? 1 : 0 );
		}
		switch ( kind ) {
			case '+':
				return number( a.n + b.n );
			case '-':
				return number( a.n - b.n );
			case '*':
				return number( a.n * b.n );
			case '/':
				return number( 0 === b.n ? 0 : a.n / b.n );
			case '%': {
				if ( 0 === b.n ) {
					return number( 0 );
				}
				return number( a.n - b.n * Math.trunc( clean( a.n / b.n ) ) );
			}
			case '^':
				if ( ( a.n < 0 && ! Number.isInteger( b.n ) ) || ( 0 === a.n && b.n < 0 ) ) {
					return number( 0 );
				}
				return number( Math.pow( a.n, b.n ) );
		}
		return number( compare( kind, a, b ) ? 1 : 0 );
	};

	const call = ( name, args, look, today ) => {
		if ( 'if' === name ) {
			const when = value( args[ 0 ], look, today );
			if ( ! when ) {
				return null;
			}
			return truth( when ) ? value( args[ 1 ], look, today ) : args[ 2 ] ? value( args[ 2 ], look, today ) : number( 0 );
		}
		if ( 'today' === name ) {
			return answer( [ today ], [ 0 ] );
		}
		const values = args.map( ( arg ) => value( arg, look, today ) );
		if ( values.includes( null ) ) {
			return null;
		}
		const [ first, second ] = values;
		const text = first.s?.[ 0 ] || '';
		const other = second?.s?.[ 0 ] || '';
		switch ( name ) {
			case 'sum':
				return number( values.reduce( ( sum, item ) => sum + item.n, 0 ) );
			case 'min':
			case 'max':
			case 'avg':
			case 'count': {
				const all = values.flatMap( ( item ) => item.v );
				if ( 'count' === name ) {
					// A group of rows says how many they are.
					return number( values.reduce( ( sum, item ) => sum + ( item.c ?? item.v.length ), 0 ) );
				}
				if ( ! all.length ) {
					return number( 0 );
				}
				return number( 'avg' === name ? all.reduce( ( a, b ) => a + b, 0 ) / all.length : Math[ name ]( ...all ) );
			}
			case 'round':
				return number( Number( decimal( first.n, second ? Math.trunc( Math.max( 0, Math.min( 10, second.n ) ) ) : 0 ) ) );
			case 'floor':
				return number( Math.floor( clean( first.n ) ) );
			case 'ceil':
				return number( Math.ceil( clean( first.n ) ) );
			case 'abs':
				return number( Math.abs( first.n ) );
			case 'len':
				return number( [ ...( first.s ? first.s.join( ', ' ) : decimal( first.n, 10, true ) ) ].length );
			case 'days_between': {
				const from = day( text );
				const to = day( other );
				return number( from && to ? to[ 3 ] - from[ 3 ] : 0 );
			}
			case 'age': {
				const from = day( text );
				const to = day( second ? other : today );
				return number( from && to ? Math.max( 0, to[ 0 ] - from[ 0 ] - ( to[ 1 ] * 100 + to[ 2 ] < from[ 1 ] * 100 + from[ 2 ] ? 1 : 0 ) ) : 0 );
			}
		}
		const found = day( text );
		if ( ! found ) {
			return number( 0 );
		}
		return number( 'weekday' === name ? ( ( ( found[ 3 ] + 3 ) % 7 ) + 7 ) % 7 + 1 : found[ { year: 0, month: 1, day: 2 }[ name ] ] );
	};

	const result = ( tree, look, today, decimals ) => {
		const found = value( tree, look, today );
		return ! found ? '' : found.t ? found.s[ 0 ] : decimal( found.n, decimals );
	};

	// What an answer is in a formula. shape: { type, amounts, price } as the server tells it.
	const operand = ( shape, given, part ) => {
		const own = shape || {};
		if ( 'repeater' === own.type ) {
			// Rows nobody filled in are marked and do not count.
			const rows = ( given && 'object' === typeof given ? Object.values( given ) : [] ).filter( ( row ) => row && 'object' === typeof row && ! row._blank );
			if ( ! part ) {
				return { ...answer( rows.length ? [ String( rows.length ) ] : [], rows.length ? [ rows.length ] : [] ), c: rows.length };
			}
			const all = own.fields && Object.prototype.hasOwnProperty.call( own.fields, part ) ? rows.map( ( row ) => operand( own.fields[ part ], row[ part ] ?? '', '' ) ) : [];
			return answer( all.flatMap( ( one ) => one.s ), all.flatMap( ( one ) => one.v ) );
		}
		if ( 'product' === own.type ) {
			const count = DECIMAL.test( String( given ?? '' ) ) ? Number( given ) : 0;
			const price = Number( own.price || 0 );
			const n = 'price' === part ? price : 'quantity' === part ? count : count * price;
			return answer( count || 'price' === part ? [ String( 'price' === part ? own.price : given ) ] : [], count || 'price' === part ? [ n ] : [] );
		}
		let one = given;
		if ( part ) {
			one = one && 'object' === typeof one ? one[ part ] : '';
		}
		const items = ( one && 'object' === typeof one ? Object.values( one ).flat() : [ one ] )
			.filter( ( item ) => 'string' === typeof item || 'number' === typeof item )
			.map( String )
			.filter( ( item ) => '' !== item );
		return answer(
			items,
			items.map( ( item ) => ( own.amounts && Object.prototype.hasOwnProperty.call( own.amounts, item ) ? Number( own.amounts[ item ] ) : DECIMAL.test( item ) ? Number( item ) : 0 ) )
		);
	};

	// Every calculation, in the order the server found: each may use those before it.
	const all = ( calc, values, today ) => {
		const seen = { ...values };
		const out = {};
		const work = ( item, row ) => ( item.tree ? result( item.tree, ( key, part ) => operand( calc.fields[ key ], row && key in row ? row[ key ] : seen[ key ], part ), today, item.decimals ) : '' );
		for ( const item of calc.list ) {
			if ( item.row ) {
				// One for each row of a group: { group: [ { key: result } ] }.
				const rows = Array.isArray( seen[ item.row ] ) ? seen[ item.row ] : [];
				const found = rows.map( ( row ) => ( { [ item.key ]: work( item, row || {} ) } ) );
				out[ item.row ] = found.map( ( one, n ) => ( { ...out[ item.row ]?.[ n ], ...one } ) );
				seen[ item.row ] = Array.isArray( seen[ item.row ] ) ? rows.map( ( row, n ) => ( { ...row, ...found[ n ] } ) ) : seen[ item.row ];
				continue;
			}
			out[ item.key ] = work( item );
			seen[ item.key ] = out[ item.key ];
		}
		return out;
	};

	// With the signs of the language: 1234.5 as 1.234,50.
	const written = ( text, [ point, group ], pattern ) => {
		if ( ! DECIMAL.test( text ) ) {
			return text;
		}
		const [ whole, fraction ] = text.replace( '-', '' ).split( '.' );
		const shown = whole.replace( /\B(?=(\d{3})+$)/g, group ) + ( fraction ? point + fraction : '' );
		return ( '-' === text[ 0 ] ? '-' : '' ) + ( pattern || '%s' ).replace( '%s', () => shown );
	};

	window.liberondaFormsCalc = { all, result, operand, written, decimal };

	( window.liberondaFormsTypes = window.liberondaFormsTypes || {} ).calculation = {
		read: () => '',
		check: () => null,
		shown: ( { key, sub }, api ) => {
			const item = api.config.calc?.list.find( ( one ) => one.key === ( sub || key ) );
			return item && ! item.silent ? written( api.get( key ) || '', api.config.number, item.pattern ) : '';
		},
	};

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).calc = ( form, api ) => {
		const calc = api.config.calc;
		if ( ! calc ) {
			return;
		}
		const spots = calc.list
			.map( ( item ) => ( { item, box: api.field( item.key )?.querySelector( '[data-lbf-total]' ) } ) )
			.filter( ( spot ) => spot.box )
			.map( ( spot ) => ( { ...spot, shown: spot.box.querySelector( '.lbf-total-value' ), said: spot.box.querySelector( '[aria-live]' ), timer: 0 } ) );
		const show = ( quiet ) => {
			for ( const spot of spots ) {
				const text = api.get( spot.item.key ) || '';
				const next = text ? written( text, api.config.number, spot.item.pattern ) : '\u2013';
				if ( spot.shown.textContent === next ) {
					continue;
				}
				spot.shown.textContent = next;
				clearTimeout( spot.timer );
				// Read aloud after a pause, not at every key.
				if ( ! quiet ) {
					spot.timer = setTimeout( () => ( spot.said.textContent = next ), 900 );
				}
			}
		};
		for ( const { box } of spots ) {
			box.querySelector( '.lbf-total-later' )?.remove();
			box.querySelector( '.lbf-total-value' ).hidden = false;
		}
		show( true );
		api.on( 'change', () => show( false ) );
	};
}() );
